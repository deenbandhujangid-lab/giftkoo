<?php

namespace App\Services;

use App\Exceptions\AppError;
use App\Models\BrandCode;
use App\Support\Fmt;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * All money / voucher rules live in this one file:
 *   recharge wallet -> issue Giftkoo vouchers -> redeem for brand vouchers with code + PIN.
 * Controllers only collect input and call these functions.
 */
class VoucherService
{
    const DEFAULT_TEMPLATE = [
        'subject' => 'You have received a Giftkoo voucher worth {{amount}}',
        'body' => "Hi {{employee_name}},\n\n{{company_name}} has sent you a Giftkoo voucher worth {{amount}}.\n\n{{message}}",
    ];

    /** Words that can be used in voucher email templates. */
    const PLACEHOLDERS = [
        'employee_name' => 'Recipient name',
        'company_name' => 'Company name',
        'amount' => 'Voucher value',
        'occasion' => 'Occasion',
        'message' => 'Personal message',
        'expiry' => 'Valid till date',
    ];

    // ---------------------------------------------------------------- wallet

    /** Add or remove money in a wallet and write the history row. Must be called inside a transaction. */
    private static function moveWallet(object $company, string $type, float $amount, string $comment, int $userId): int
    {
        $newBalance = round($company->wallet_balance + ($type === 'credit' ? $amount : -$amount), 2);
        DB::update('UPDATE companies SET wallet_balance = ? WHERE id = ?', [$newBalance, $company->id]);
        return DB::table('wallet_transactions')->insertGetId([
            'company_id' => $company->id, 'type' => $type, 'amount' => $amount,
            'balance_after' => $newBalance, 'comment' => $comment, 'created_by' => $userId,
        ]);
    }

    /** Add money to a company wallet (super admin) and email the company. */
    public static function rechargeCompany(int $companyId, float $amount, string $comment, int $adminId): void
    {
        if (! ($amount >= 1) || $amount > 10000000) {
            throw new AppError('Amount must be between ₹1 and ₹1,00,00,000.');
        }
        [$company, $txnId] = DB::transaction(function () use ($companyId, $amount, $comment, $adminId) {
            // FOR UPDATE locks the wallet row until this transaction finishes.
            $company = DB::selectOne('SELECT * FROM companies WHERE id = ? FOR UPDATE', [$companyId]);
            if (! $company) {
                throw new AppError('Company not found.');
            }
            return [$company, self::moveWallet($company, 'credit', $amount, $comment, $adminId)];
        });

        $html = Mailer::layout(
            '<p>Hello ' . e($company->name) . ',</p><p>Your Giftkoo wallet has been recharged.</p>'
            . Mailer::box([
                'Amount added' => Fmt::money($amount),
                'New wallet balance' => Fmt::money($company->wallet_balance + $amount),
                'Comment' => $comment !== '' ? $comment : '-',
                'Date' => date('d M Y, h:i A'),
            ])
            . Mailer::button('Open company panel', '/login')
        );
        Mailer::send($company->email, 'Giftkoo wallet recharged with ' . Fmt::money($amount), $html, 'recharge', $txnId);
    }

    // ---------------------------------------------------------------- templates

    /** Templates a company may use: Giftkoo templates for everyone + the ones for/by this company. */
    public static function templatesForCompany(?int $companyId): array
    {
        return DB::select(
            "SELECT * FROM email_templates WHERE status = 'active' AND (company_id IS NULL OR company_id = ?) ORDER BY name",
            [$companyId ?? 0]
        );
    }

    // ---------------------------------------------------------------- issue Giftkoo vouchers

    /** Random voucher code like GK-7KQ2-M9XA-4TRP (no confusing letters such as O/0, I/1). */
    private static function newVoucherCode(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $chars = '';
        for ($i = 0; $i < 12; $i++) {
            $chars .= $alphabet[random_int(0, 31)];
        }
        return 'GK-' . implode('-', str_split($chars, 4));
    }

    /**
     * Check a list of recipients (from the manual form or a CSV file).
     * $list = [['name' =>, 'email' =>, 'amount' =>], ...]; an empty amount uses $defaultAmount.
     * Returns [validRecipients, problems].
     */
    public static function checkRecipients(array $list, string $defaultAmount): array
    {
        $recipients = [];
        $problems = [];
        $seen = [];
        foreach (array_slice(array_values($list), 0, 1000) as $index => $item) {
            $line = $index + 1;
            $item = is_array($item) ? $item : [];
            $name = Fmt::str($item['name'] ?? '', 150);
            $email = strtolower(Fmt::str($item['email'] ?? '', 190));
            $amountText = str_replace(',', '', Fmt::str($item['amount'] ?? '', 12));
            $amountText = $amountText === '' ? $defaultAmount : $amountText;

            $reason = '';
            if (! Fmt::validEmail($email)) {
                $reason = 'Email address is not valid.';
            } elseif (! ctype_digit($amountText) || (int) $amountText < 1 || (int) $amountText > 100000) {
                $reason = 'Amount must be a whole number between 1 and 1,00,000.';
            } elseif (isset($seen[$email])) {
                $reason = "Same email is already in this list (row {$seen[$email]}).";
            }

            if ($reason !== '') {
                $problems[] = ['line' => $line, 'text' => trim("$name $email"), 'reason' => $reason];
            } else {
                $seen[$email] = $line;
                $recipients[] = ['name' => $name, 'email' => $email, 'amount' => (int) $amountText];
            }
        }
        if (count($list) > 1000) {
            $problems[] = ['line' => 1001, 'text' => '', 'reason' => 'Maximum 1000 rows at a time — remaining rows were ignored.'];
        }
        return [$recipients, $problems];
    }

    /**
     * Create one Giftkoo voucher per recipient and email each one.
     * $companyId = company whose wallet pays. null = sent directly by Giftkoo (super admin only, no wallet).
     * $requestId = id made by the browser for this send; if the same request arrives twice
     *              (double click, retry) the second one is rejected instead of sending again.
     * Everything is one database transaction: either all vouchers are created and the wallet
     * is debited once, or nothing happens.
     */
    public static function issueVouchers(?int $companyId, array $recipients, string $occasion, string $message, ?int $templateId, int $userId, string $requestId): array
    {
        if (! $recipients) {
            throw new AppError('No recipients to send to.');
        }
        $total = array_sum(array_column($recipients, 'amount'));
        $expiresAt = date('Y-m-d', strtotime('+' . config('giftkoo.voucher_valid_days') . ' days'));

        $ids = DB::transaction(function () use ($companyId, $recipients, $occasion, $message, $templateId, $userId, $requestId, $total, $expiresAt) {
            $company = null;
            if ($companyId !== null) {
                // FOR UPDATE locks the wallet so two sends at the same moment cannot overspend it.
                $company = DB::selectOne('SELECT * FROM companies WHERE id = ? FOR UPDATE', [$companyId]);
                if (! $company || $company->status !== 'active') {
                    throw new AppError('Company is not active.');
                }
                if ($company->wallet_balance < $total) {
                    throw new AppError('Insufficient wallet balance. Required ' . Fmt::money($total) . ', available ' . Fmt::money($company->wallet_balance) . '.');
                }
            }
            if (DB::table('vouchers')->where('batch_ref', $requestId)->exists()) {
                throw new AppError('These vouchers were already sent. Check the voucher list.');
            }

            $ids = [];
            foreach ($recipients as $r) {
                $ids[] = DB::table('vouchers')->insertGetId([
                    'code' => self::newVoucherCode(),
                    'pin_enc' => Crypt::encryptString(str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT)),
                    'company_id' => $companyId, 'batch_ref' => $requestId,
                    'recipient_name' => $r['name'], 'recipient_email' => $r['email'],
                    'amount' => $r['amount'], 'balance' => $r['amount'],
                    'occasion' => $occasion, 'message' => $message, 'template_id' => $templateId,
                    'expires_at' => $expiresAt, 'created_by' => $userId,
                ]);
            }

            if ($company) {
                $comment = count($recipients) === 1 ? 'Voucher sent to ' . $recipients[0]['email'] : count($recipients) . ' vouchers sent in bulk';
                self::moveWallet($company, 'debit', $total, $comment, $userId);
            }
            return $ids;
        });

        // Emails are sent after the money part is safely saved. A failed email can be resent later
        // from the voucher list — that never creates a new voucher or a second debit.
        $notSent = 0;
        foreach ($ids as $id) {
            if (self::sendVoucherEmail($id) !== 'sent') {
                $notSent++;
            }
        }
        return ['count' => count($ids), 'total' => $total, 'notSent' => $notSent];
    }

    /**
     * Build the voucher email. Also used for the preview before sending,
     * where code and PIN are shown as XXXX.  $v is an array of voucher fields.
     */
    public static function buildVoucherEmail(array $v): array
    {
        $saved = ! empty($v['template_id']) ? DB::selectOne('SELECT subject, body FROM email_templates WHERE id = ?', [$v['template_id']]) : null;
        $template = $saved ? (array) $saved : self::DEFAULT_TEMPLATE;

        $values = [
            'employee_name' => ($v['recipient_name'] ?? '') !== '' ? $v['recipient_name'] : 'there',
            'company_name' => $v['company_name'] ?? 'Giftkoo',
            'amount' => Fmt::money($v['amount']),
            'occasion' => $v['occasion'] ?? '',
            'message' => $v['message'] ?? '',
            'expiry' => Fmt::date($v['expires_at']),
        ];
        $box = ['Voucher value' => Fmt::money($v['amount'])];
        if ($values['occasion'] !== '') {
            $box['Occasion'] = $values['occasion'];
        }
        $box += ['Giftkoo code' => $v['code'], 'PIN' => $v['pin'], 'Valid till' => Fmt::date($v['expires_at'])];

        $html = Mailer::layout(
            '<p>' . Mailer::fillTemplate($template['body'], $values) . '</p>'
            . Mailer::box($box)
            . '<p>Login or sign up on Giftkoo, choose the brand voucher you like, and pay with this code and PIN.</p>'
            . Mailer::button('Redeem on Giftkoo', '/redeem')
        );
        return ['subject' => Mailer::fillSubject($template['subject'], $values), 'html' => $html];
    }

    /** Send (or resend) the email of an existing voucher. Never creates a voucher or touches the wallet. */
    public static function sendVoucherEmail(int $voucherId): string
    {
        $v = DB::selectOne('SELECT v.*, c.name AS company_name FROM vouchers v LEFT JOIN companies c ON c.id = v.company_id WHERE v.id = ?', [$voucherId]);
        if (! $v) {
            throw new AppError('Voucher not found.');
        }
        $email = self::buildVoucherEmail(['pin' => Crypt::decryptString($v->pin_enc)] + (array) $v);
        $status = Mailer::send($v->recipient_email, $email['subject'], $email['html'], 'voucher', $voucherId);
        DB::update('UPDATE vouchers SET email_status = ? WHERE id = ?', [$status, $voucherId]);
        return $status;
    }

    /** Cancel an unused/partly used voucher. Remaining value goes back to the company wallet. Returns the refund. */
    public static function cancelVoucher(int $voucherId, int $adminId): float
    {
        return DB::transaction(function () use ($voucherId, $adminId) {
            $v = DB::selectOne('SELECT * FROM vouchers WHERE id = ? FOR UPDATE', [$voucherId]);
            if (! $v || $v->status !== 'active') {
                throw new AppError('Only an active voucher can be cancelled.');
            }
            DB::update("UPDATE vouchers SET status = 'cancelled', balance = 0 WHERE id = ?", [$voucherId]);
            if (! $v->company_id || $v->balance <= 0) {
                return 0.0;
            }
            $company = DB::selectOne('SELECT * FROM companies WHERE id = ? FOR UPDATE', [$v->company_id]);
            self::moveWallet($company, 'credit', (float) $v->balance, "Refund: voucher {$v->code} cancelled", $adminId);
            return (float) $v->balance;
        });
    }

    // ---------------------------------------------------------------- employee: check code + PIN, redeem

    /**
     * Employee enters Giftkoo code + PIN while redeeming. Nothing is saved in the account:
     * whoever has the code + PIN can use the voucher, like a gift card.
     * Returns the voucher when code + PIN are correct and it can still be used.
     * 5 wrong PINs lock the voucher (super admin can unlock it).
     */
    public static function checkVoucher(string $code, string $pin): object
    {
        $wrong = 'Voucher code or PIN is not correct.';
        $v = DB::selectOne('SELECT * FROM vouchers WHERE code = ?', [strtoupper(preg_replace('/\s+/', '', $code))]);
        if (! $v) {
            throw new AppError($wrong);
        }
        if ($v->failed_attempts >= config('giftkoo.max_pin_attempts')) {
            throw new AppError('This voucher is locked because of too many wrong PIN attempts. Please contact Giftkoo support.');
        }
        if (! hash_equals(Crypt::decryptString($v->pin_enc), $pin)) {
            DB::update('UPDATE vouchers SET failed_attempts = failed_attempts + 1 WHERE id = ?', [$v->id]);
            throw new AppError($wrong);
        }
        DB::update('UPDATE vouchers SET failed_attempts = 0 WHERE id = ?', [$v->id]);
        self::mustBeUsable($v);
        return $v;
    }

    /** Stop if the Giftkoo voucher is used up or expired. */
    private static function mustBeUsable(object $v): void
    {
        if ($v->status !== 'active') {
            throw new AppError($v->status === 'redeemed' ? 'This Giftkoo voucher is fully used — no balance left.' : "This Giftkoo voucher is {$v->status}.");
        }
        if ($v->expires_at < date('Y-m-d')) {
            throw new AppError('This Giftkoo voucher expired on ' . Fmt::date($v->expires_at) . '.');
        }
    }

    /** An employee can take at most this many brand vouchers in one go. */
    const MAX_QTY = 10;

    /** The website loads this many brands at a time (more are loaded while scrolling). */
    const BRANDS_PER_PAGE = 12;

    /**
     * One page of active brands for the website, with search by brand name and by country.
     * Each brand has the voucher values in stock right now:
     *   options = [['amount' => 500, 'max_qty' => 5], ...]   (max_qty = how many can be taken at once)
     * Returns ['brands' => [...], 'has_more' => true/false, 'countries' => ['India', 'UAE', ...]].
     */
    public static function brandsWithStock(string $search = '', string $country = '', int $page = 1): array
    {
        $where = "status = 'active' AND name LIKE ?";
        $params = ['%' . addcslashes($search, '%_\\') . '%'];
        if ($country !== '') {
            $where .= ' AND country = ?';
            $params[] = $country;
        }
        // One extra row is read only to know whether another page exists.
        $limit = self::BRANDS_PER_PAGE + 1;
        $offset = (max($page, 1) - 1) * self::BRANDS_PER_PAGE;
        $brands = DB::select("SELECT id, name, category, country, color, terms FROM brands WHERE $where ORDER BY name, id LIMIT $limit OFFSET $offset", $params);
        $hasMore = count($brands) > self::BRANDS_PER_PAGE;
        $brands = array_slice($brands, 0, self::BRANDS_PER_PAGE);

        $ids = implode(',', array_map(fn ($b) => (int) $b->id, $brands)) ?: '0';
        $stock = DB::select(
            "SELECT brand_id, amount, COUNT(*) AS qty FROM brand_codes
              WHERE brand_id IN ($ids) AND status = 'available' AND (expires_at IS NULL OR expires_at >= CURDATE())
              GROUP BY brand_id, amount ORDER BY amount"
        );
        foreach ($brands as $brand) {
            $brand->options = [];
            foreach ($stock as $s) {
                if ($s->brand_id === $brand->id) {
                    $brand->options[] = ['amount' => (float) $s->amount, 'max_qty' => min((int) $s->qty, self::MAX_QTY)];
                }
            }
        }
        return [
            'brands' => $brands,
            'has_more' => $hasMore,
            'countries' => DB::table('brands')->where('status', 'active')->distinct()->orderBy('country')->pluck('country'),
        ];
    }

    /**
     * Pay for brand vouchers with a Giftkoo voucher: $qty vouchers of one brand and one value.
     * One transaction: take $qty brand codes from stock, reduce the Giftkoo voucher balance by
     * value x quantity, save one redemption per code. Either everything happens or nothing.
     * All codes are then emailed to the employee in one email.
     * Returns a short summary: count, total, balance_left (in the Giftkoo voucher), email_status.
     */
    public static function redeemVoucher(string $code, string $pin, int $userId, int $brandId, float $amount, int $qty = 1): array
    {
        if ($qty < 1 || $qty > self::MAX_QTY) {
            throw new AppError('Quantity must be between 1 and ' . self::MAX_QTY . '.');
        }
        $total = round($amount * $qty, 2);
        // Code + PIN are checked before the transaction, so a wrong PIN attempt stays counted.
        $voucherId = self::checkVoucher($code, $pin)->id;

        [$ids, $balanceLeft] = DB::transaction(function () use ($voucherId, $userId, $brandId, $amount, $qty, $total) {
            // FOR UPDATE: the balance is read again and locked, so it cannot be spent twice at the same moment.
            $v = DB::selectOne('SELECT * FROM vouchers WHERE id = ? FOR UPDATE', [$voucherId]);
            self::mustBeUsable($v);
            if ($amount <= 0 || $total > $v->balance) {
                throw new AppError('Total ' . Fmt::money($total) . ' is more than the Giftkoo voucher balance of ' . Fmt::money($v->balance) . '.');
            }
            if (! DB::table('brands')->where('id', $brandId)->where('status', 'active')->exists()) {
                throw new AppError('This brand is not available right now.');
            }

            // Lock the brand codes we are about to give, so two people can never receive the same code.
            $codes = DB::select(
                "SELECT id FROM brand_codes
                  WHERE brand_id = ? AND amount = ? AND status = 'available' AND (expires_at IS NULL OR expires_at >= CURDATE())
                  ORDER BY id LIMIT $qty FOR UPDATE",
                [$brandId, $amount]
            );
            if (count($codes) < $qty) {
                throw new AppError(count($codes) === 0
                    ? 'Sorry, this brand voucher just went out of stock. Your balance is safe — please choose another one.'
                    : 'Sorry, only ' . count($codes) . ' of these are left in stock. Your balance is safe — please reduce the quantity.');
            }

            $ids = [];
            foreach ($codes as $code) {
                DB::update("UPDATE brand_codes SET status = 'issued' WHERE id = ?", [$code->id]);
                $ids[] = DB::table('redemptions')->insertGetId([
                    'voucher_id' => $voucherId, 'user_id' => $userId, 'brand_id' => $brandId, 'brand_code_id' => $code->id, 'amount' => $amount,
                ]);
            }
            $newBalance = round($v->balance - $total, 2);
            DB::update('UPDATE vouchers SET balance = ?, status = ? WHERE id = ?', [$newBalance, $newBalance <= 0 ? 'redeemed' : 'active', $voucherId]);
            return [$ids, $newBalance];
        });

        // The brand codes are never shown on the website — they only go to the registered email.
        $emailStatus = self::sendRedemptionEmail($ids);
        return ['count' => $qty, 'total' => $total, 'balance_left' => $balanceLeft, 'email_status' => $emailStatus];
    }

    /** Redemptions with brand name and the decrypted brand code + PIN. $where is our own SQL, never user input. */
    public static function getRedemptions(string $where, array $params): array
    {
        $list = DB::select(
            "SELECT r.id, r.amount, r.created_at, r.email_status, b.name AS brand_name, b.terms,
                    bc.code_enc, bc.pin_enc, bc.expires_at AS brand_expires_at, u.name AS user_name, u.email AS user_email
               FROM redemptions r
               JOIN brands b ON b.id = r.brand_id
               JOIN brand_codes bc ON bc.id = r.brand_code_id
               JOIN users u ON u.id = r.user_id
              WHERE $where ORDER BY r.id DESC",
            $params
        );
        foreach ($list as $r) {
            $r->brand_code = Crypt::decryptString($r->code_enc);
            $r->brand_pin = $r->pin_enc ? Crypt::decryptString($r->pin_enc) : '';
            unset($r->code_enc, $r->pin_enc);
        }
        return $list;
    }

    /** Redemptions by id, newest first (ids are whole numbers we created ourselves). */
    public static function getRedemptionsById(array $ids): array
    {
        $ids = array_map('intval', $ids);
        return $ids ? self::getRedemptions('r.id IN (' . implode(',', $ids) . ')', []) : [];
    }

    /**
     * Email brand voucher details to the employee's registered email — one email, even when
     * several vouchers were taken together. Also used for "email me again" (one id).
     */
    public static function sendRedemptionEmail(array $redemptionIds): string
    {
        $list = self::getRedemptionsById($redemptionIds);
        if (! $list) {
            throw new AppError('Redemption not found.');
        }
        $first = $list[0];
        $count = count($list);
        $total = array_sum(array_column($list, 'amount'));

        $boxes = '';
        foreach ($list as $r) {
            $box = ['Brand' => $r->brand_name, 'Value' => Fmt::money($r->amount), 'Voucher code' => $r->brand_code];
            if ($r->brand_pin !== '') {
                $box['PIN'] = $r->brand_pin;
            }
            if ($r->brand_expires_at) {
                $box['Valid till'] = Fmt::date($r->brand_expires_at);
            }
            $boxes .= Mailer::box($box);
        }

        $brand = e($first->brand_name);
        $html = Mailer::layout(
            '<p>Hi ' . e($first->user_name) . ',</p>'
            . '<p>' . ($count === 1 ? "Your $brand voucher is ready." : "Your $count $brand vouchers are ready.") . " Use the details below on the $brand website / app / store.</p>"
            . $boxes
            . ($first->terms ? '<p style="color:#6f6e80;font-size:13px;"><b>How to use:</b><br>' . nl2br(e($first->terms)) . '</p>' : '')
            . Mailer::button('View in my account', '/account')
        );
        $subject = $count === 1
            ? "Your {$first->brand_name} voucher worth " . Fmt::money($total)
            : "Your $count {$first->brand_name} vouchers worth " . Fmt::money($total);

        $ids = array_column($list, 'id');
        $status = Mailer::send($first->user_email, $subject, $html, 'redemption', $ids[0]);
        DB::table('redemptions')->whereIn('id', $ids)->update(['email_status' => $status]);
        return $status;
    }

    // ---------------------------------------------------------------- brand voucher stock (super admin)

    /**
     * Add brand voucher codes to stock. One code per line:  amount,code,pin,expiry
     * (pin and expiry are optional, expiry as YYYY-MM-DD). Returns [addedCount, problems].
     */
    public static function addBrandCodes(int $brandId, string $text): array
    {
        $added = 0;
        $problems = [];
        foreach (preg_split('/\r?\n/', preg_replace('/^\xEF\xBB\xBF/', '', $text)) as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            [$amount, $code, $pin, $expiry] = array_pad(array_map('trim', str_getcsv($line)), 4, '');
            if ($index === 0 && strtolower($amount) === 'amount') {
                continue; // header row
            }
            $lineNo = $index + 1;

            if (! is_numeric($amount) || $amount <= 0) {
                $problems[] = "Line $lineNo: amount is not valid.";
            } elseif ($code === '' || strlen($code) > 200) {
                $problems[] = "Line $lineNo: code is missing.";
            } elseif ($expiry !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $expiry)) {
                $problems[] = "Line $lineNo: expiry date must be YYYY-MM-DD.";
            } else {
                try {
                    BrandCode::create([
                        'brand_id' => $brandId, 'amount' => $amount,
                        'code_enc' => Crypt::encryptString($code),
                        'pin_enc' => $pin !== '' ? Crypt::encryptString($pin) : null,
                        'code_hash' => hash('sha256', "$brandId|$code"),
                        'expires_at' => $expiry !== '' ? $expiry : null,
                    ]);
                    $added++;
                } catch (UniqueConstraintViolationException) {
                    $problems[] = "Line $lineNo: this code is already in stock (skipped).";
                }
            }
        }
        return [$added, $problems];
    }
}
