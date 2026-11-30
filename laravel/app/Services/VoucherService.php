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
 *   recharge wallet -> issue Giftkoo vouchers -> unlock with code + PIN -> redeem for a brand voucher.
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
            . '<p>Login or sign up on Giftkoo, enter this code and PIN, and choose the brand voucher you like.</p>'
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

    // ---------------------------------------------------------------- employee: unlock + redeem

    /**
     * Employee enters Giftkoo code + PIN. On success the voucher is linked to that employee
     * (claimed_by) so it appears in "My vouchers" and nobody else can use it. Returns the voucher id.
     */
    public static function unlockVoucher(string $code, string $pin, int $userId): int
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
        if ($v->status === 'cancelled') {
            throw new AppError('This voucher has been cancelled.');
        }
        if ($v->claimed_by && (int) $v->claimed_by !== $userId) {
            throw new AppError('This voucher is already linked to another Giftkoo account.');
        }
        DB::update('UPDATE vouchers SET failed_attempts = 0, claimed_by = ? WHERE id = ?', [$userId, $v->id]);
        return $v->id;
    }

    /** Active brands, each with the voucher values that are in stock right now. */
    public static function brandsWithStock(): array
    {
        $stock = DB::select(
            "SELECT brand_id, amount FROM brand_codes
              WHERE status = 'available' AND (expires_at IS NULL OR expires_at >= CURDATE())
              GROUP BY brand_id, amount ORDER BY amount"
        );
        $brands = DB::select("SELECT id, name, category, color, terms FROM brands WHERE status = 'active' ORDER BY name");
        foreach ($brands as $brand) {
            $brand->amounts = [];
            foreach ($stock as $s) {
                if ($s->brand_id === $brand->id) {
                    $brand->amounts[] = (float) $s->amount;
                }
            }
        }
        return $brands;
    }

    /**
     * Convert part (or all) of a Giftkoo voucher into one brand voucher from stock.
     * One transaction: take a brand code, reduce the voucher balance, save the redemption.
     * The brand code + PIN are then emailed to the employee. Returns the redemption id.
     */
    public static function redeemVoucher(int $voucherId, int $userId, int $brandId, float $amount): int
    {
        $redemptionId = DB::transaction(function () use ($voucherId, $userId, $brandId, $amount) {
            $v = DB::selectOne('SELECT * FROM vouchers WHERE id = ? FOR UPDATE', [$voucherId]);
            if (! $v || (int) $v->claimed_by !== $userId) {
                throw new AppError('Voucher not found in your account.');
            }
            if ($v->status !== 'active') {
                throw new AppError("This voucher is already {$v->status}.");
            }
            if ($v->expires_at < date('Y-m-d')) {
                throw new AppError('This voucher expired on ' . Fmt::date($v->expires_at) . '.');
            }
            if ($amount <= 0 || $amount > $v->balance) {
                throw new AppError('Selected value is more than your voucher balance of ' . Fmt::money($v->balance) . '.');
            }
            if (! DB::table('brands')->where('id', $brandId)->where('status', 'active')->exists()) {
                throw new AppError('This brand is not available right now.');
            }

            // Lock one free brand code so two people can never receive the same code.
            $code = DB::selectOne(
                "SELECT id FROM brand_codes
                  WHERE brand_id = ? AND amount = ? AND status = 'available' AND (expires_at IS NULL OR expires_at >= CURDATE())
                  ORDER BY id LIMIT 1 FOR UPDATE",
                [$brandId, $amount]
            );
            if (! $code) {
                throw new AppError('Sorry, this brand voucher just went out of stock. Your balance is safe — please choose another one.');
            }

            DB::update("UPDATE brand_codes SET status = 'issued' WHERE id = ?", [$code->id]);
            $redemptionId = DB::table('redemptions')->insertGetId([
                'voucher_id' => $voucherId, 'user_id' => $userId, 'brand_id' => $brandId, 'brand_code_id' => $code->id, 'amount' => $amount,
            ]);
            $newBalance = round($v->balance - $amount, 2);
            DB::update('UPDATE vouchers SET balance = ?, status = ? WHERE id = ?', [$newBalance, $newBalance <= 0 ? 'redeemed' : 'active', $voucherId]);
            return $redemptionId;
        });

        self::sendRedemptionEmail($redemptionId);
        return $redemptionId;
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

    /** Email the brand voucher details to the employee's registered email (also used for resend). */
    public static function sendRedemptionEmail(int $redemptionId): string
    {
        $r = self::getRedemptions('r.id = ?', [$redemptionId])[0] ?? null;
        if (! $r) {
            throw new AppError('Redemption not found.');
        }
        $box = ['Brand' => $r->brand_name, 'Value' => Fmt::money($r->amount), 'Voucher code' => $r->brand_code];
        if ($r->brand_pin !== '') {
            $box['PIN'] = $r->brand_pin;
        }
        if ($r->brand_expires_at) {
            $box['Valid till'] = Fmt::date($r->brand_expires_at);
        }
        $html = Mailer::layout(
            '<p>Hi ' . e($r->user_name) . ',</p><p>Your ' . e($r->brand_name) . ' voucher is ready. Use the details below on the ' . e($r->brand_name) . ' website / app / store.</p>'
            . Mailer::box($box)
            . ($r->terms ? '<p style="color:#6f6e80;font-size:13px;"><b>How to use:</b><br>' . nl2br(e($r->terms)) . '</p>' : '')
            . Mailer::button('View in my account', '/account')
        );
        $status = Mailer::send($r->user_email, "Your {$r->brand_name} voucher worth " . Fmt::money($r->amount), $html, 'redemption', $redemptionId);
        DB::update('UPDATE redemptions SET email_status = ? WHERE id = ?', [$status, $redemptionId]);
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
