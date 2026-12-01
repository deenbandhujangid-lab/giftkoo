<?php

namespace App\Http\Controllers;

use App\Exceptions\AppError;
use App\Models\Brand;
use App\Models\Company;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Mailer;
use App\Services\VoucherService;
use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * /api/admin/...  everything only the super admin can do.
 * (Send voucher, voucher list and templates are in SharedController.)
 */
class AdminController extends Controller
{
    /** SQL condition: a brand code that can still be given out. */
    const IN_STOCK = "c.status = 'available' AND (c.expires_at IS NULL OR c.expires_at >= CURDATE())";

    // ---------------------------------------------------------------- dashboard

    public function dashboard()
    {
        $sent = DB::selectOne("SELECT COUNT(*) AS qty, COALESCE(SUM(amount), 0) AS total FROM vouchers WHERE status <> 'cancelled'");
        return [
            'stats' => [
                'companies' => DB::scalar("SELECT COUNT(*) FROM companies WHERE status = 'active'"),
                'walletBalance' => DB::scalar('SELECT COALESCE(SUM(wallet_balance), 0) FROM companies'),
                'recharged' => DB::scalar("SELECT COALESCE(SUM(amount), 0) FROM wallet_transactions WHERE type = 'credit' AND comment NOT LIKE 'Refund:%'"),
                'vouchersSent' => $sent->qty,
                'vouchersValue' => $sent->total,
                'redeemed' => DB::scalar('SELECT COALESCE(SUM(amount), 0) FROM redemptions'),
                'notRedeemed' => DB::scalar("SELECT COALESCE(SUM(balance), 0) FROM vouchers WHERE status = 'active'"),
                'brandStock' => DB::scalar('SELECT COALESCE(SUM(c.amount), 0) FROM brand_codes c WHERE ' . self::IN_STOCK),
                'employees' => DB::scalar("SELECT COUNT(*) FROM users WHERE role = 'employee'"),
            ],
            'emailProblems' => DB::scalar("SELECT COUNT(*) FROM email_logs WHERE status <> 'sent' AND created_at >= NOW() - INTERVAL 7 DAY"),
            'smtpReady' => Mailer::ready(),
            'companies' => DB::select("SELECT c.id, c.name, c.email, c.wallet_balance, c.status, (SELECT COUNT(*) FROM vouchers v WHERE v.company_id = c.id AND v.status <> 'cancelled') AS vouchers FROM companies c ORDER BY c.wallet_balance DESC LIMIT 8"),
            'vouchers' => DB::select('SELECT v.id, v.recipient_email, v.amount, v.status, v.created_at, c.name AS company_name FROM vouchers v LEFT JOIN companies c ON c.id = v.company_id ORDER BY v.id DESC LIMIT 8'),
            'redemptions' => DB::select('SELECT r.id, r.amount, r.created_at, b.name AS brand_name, u.email FROM redemptions r JOIN brands b ON b.id = r.brand_id JOIN users u ON u.id = r.user_id ORDER BY r.id DESC LIMIT 8'),
        ];
    }

    // ---------------------------------------------------------------- companies

    public function companies(Request $request)
    {
        $search = '%' . Fmt::str($request->query('q'), 100) . '%';
        return ['companies' => DB::select(
            "SELECT c.*, (SELECT COUNT(*) FROM vouchers v WHERE v.company_id = c.id AND v.status <> 'cancelled') AS vouchers
               FROM companies c WHERE c.name LIKE ? OR c.email LIKE ? ORDER BY c.id DESC",
            [$search, $search]
        )];
    }

    /** The browser sends the logo as a "data:image/png;base64,..." text. Save it as a file, return its web path. */
    private function saveLogo(mixed $dataUrl): string
    {
        if (! $dataUrl) {
            return '';
        }
        $ok = is_string($dataUrl) && preg_match('#^data:image/(png|jpeg|webp);base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $match);
        $bytes = $ok ? base64_decode($match[2], true) : false;
        // Check the real file signature too, not only what the browser claims.
        $signatures = ['png' => '89504e47', 'jpeg' => 'ffd8ff', 'webp' => '52494646'];
        if (! $bytes || strlen($bytes) > 1024 * 1024 || ! str_starts_with(bin2hex(substr($bytes, 0, 4)), $signatures[$match[1]])) {
            throw new AppError('Logo must be a PNG, JPG or WEBP image up to 1 MB.');
        }
        $file = 'uploads/logos/' . bin2hex(random_bytes(12)) . '.' . ($match[1] === 'jpeg' ? 'jpg' : $match[1]);
        if (! is_dir(public_path('uploads/logos'))) {
            mkdir(public_path('uploads/logos'), 0755, true);
        }
        file_put_contents(public_path($file), $bytes);
        return '/' . $file;
    }

    /** Read and check the company form. $loginId = the company's existing login when editing. */
    private function readCompanyForm(Request $request, int $loginId = 0): array
    {
        $form = [
            'name' => Fmt::str($request->input('name'), 150),
            'email' => strtolower(Fmt::str($request->input('email'), 190)),
            'phone' => Fmt::str($request->input('phone'), 30),
            'gst' => strtoupper(Fmt::str($request->input('gst'), 30)),
            'status' => $request->input('status') === 'inactive' ? 'inactive' : 'active',
        ];
        $password = Fmt::str($request->input('password'), 200);

        if ($form['name'] === '') {
            throw new AppError('Company name is required.');
        }
        if (! Fmt::validEmail($form['email'])) {
            throw new AppError('Please enter a valid company email.');
        }
        if ($form['phone'] === '') {
            throw new AppError('Contact number is required.');
        }
        if ($password !== '' && strlen($password) < 8) {
            throw new AppError('Password must be at least 8 characters.');
        }
        if (User::where('email', $form['email'])->where('id', '<>', $loginId)->exists()) {
            throw new AppError('This email is already used by another login.');
        }
        $logo = $this->saveLogo($request->input('logo'));
        if ($logo !== '') {
            $form['logo'] = $logo;
        }
        return [$form, $password];
    }

    /** Create a company + its login. No password typed = a random one is created. */
    public function createCompany(Request $request)
    {
        [$form, $password] = $this->readCompanyForm($request);
        $password = $password !== '' ? $password : rtrim(strtr(base64_encode(random_bytes(9)), '+/', 'xy'), '=');

        $company = DB::transaction(function () use ($form, $password) {
            $company = Company::create($form);
            User::create([
                'role' => 'company', 'company_id' => $company->id, 'name' => $form['name'], 'email' => $form['email'],
                'mobile' => $form['phone'], 'password_hash' => Hash::make($password),
            ]);
            return $company;
        });

        $mailStatus = Mailer::send(
            $form['email'],
            'Your Giftkoo company account is ready',
            Mailer::layout(
                '<p>Hello ' . e($form['name']) . ',</p><p>Your company account on Giftkoo has been created. You can now send gift vouchers to your employees.</p>'
                . Mailer::box(['Login email' => $form['email'], 'Password' => $password])
                . '<p>Please change this password after your first login (Profile page).</p>'
                . Mailer::button('Login to Giftkoo', '/login')
            ),
            'company_welcome',
            $company->id
        );
        return ['message' => "Company created. Login: {$form['email']} / password: $password"
            . ($mailStatus === 'sent' ? ' (also emailed to the company).' : ' — email was NOT sent, please share these details with the company yourself.')];
    }

    public function updateCompany(Request $request, int $id)
    {
        $login = User::where('company_id', $id)->where('role', 'company')->first();
        if (! $login) {
            throw new AppError('Company not found.', 404);
        }
        [$form, $password] = $this->readCompanyForm($request, $login->id);

        Company::where('id', $id)->update($form);
        $login->update(['name' => $form['name'], 'email' => $form['email']] + ($password !== '' ? ['password_hash' => Hash::make($password)] : []));
        return ['message' => 'Company updated.' . ($password !== '' ? ' Login password was changed.' : '')];
    }

    // ---------------------------------------------------------------- wallet recharge

    public function recharge(Request $request)
    {
        $amount = round((float) str_replace(',', '', Fmt::str($request->input('amount'), 20)), 2);
        VoucherService::rechargeCompany(Fmt::int($request->input('company_id')), $amount, Fmt::str($request->input('comment'), 255), $request->user()->id);
        return ['message' => Fmt::money($amount) . ' added to the wallet. A recharge email was created for the company.'];
    }

    public function wallet(Request $request)
    {
        $companyId = Fmt::int($request->query('company'));
        return [
            'companies' => DB::select('SELECT id, name, wallet_balance, status FROM companies ORDER BY name'),
            'transactions' => DB::select(
                'SELECT t.*, c.name AS company_name, u.name AS by_name
                   FROM wallet_transactions t JOIN companies c ON c.id = t.company_id LEFT JOIN users u ON u.id = t.created_by
                  WHERE (? = 0 OR t.company_id = ?) ORDER BY t.id DESC LIMIT 300',
                [$companyId, $companyId]
            ),
        ];
    }

    // ---------------------------------------------------------------- voucher actions (admin only)

    public function cancelVoucher(Request $request, int $id)
    {
        $refund = VoucherService::cancelVoucher($id, $request->user()->id);
        return ['message' => 'Voucher cancelled.' . ($refund > 0 ? ' ' . Fmt::money($refund) . ' refunded to the company wallet.' : '')];
    }

    public function unlockVoucher(int $id)
    {
        if (! Voucher::where('id', $id)->update(['failed_attempts' => 0]) && ! Voucher::where('id', $id)->exists()) {
            throw new AppError('Voucher not found.', 404);
        }
        return ['message' => 'Voucher unlocked. The employee can try the PIN again.'];
    }

    // ---------------------------------------------------------------- brands + stock

    public function brands()
    {
        return ['brands' => DB::select(
            'SELECT b.*,
                    (SELECT COUNT(*) FROM brand_codes c WHERE c.brand_id = b.id AND ' . self::IN_STOCK . ') AS available,
                    (SELECT COALESCE(SUM(c.amount), 0) FROM brand_codes c WHERE c.brand_id = b.id AND ' . self::IN_STOCK . ") AS available_value,
                    (SELECT COUNT(*) FROM brand_codes c WHERE c.brand_id = b.id AND c.status = 'issued') AS issued
               FROM brands b ORDER BY b.name"
        )];
    }

    private function readBrandForm(Request $request): array
    {
        $color = Fmt::str($request->input('color'), 7);
        $form = [
            'name' => Fmt::str($request->input('name'), 120),
            'category' => Fmt::str($request->input('category'), 120),
            'country' => Fmt::str($request->input('country'), 60) ?: 'India',
            'color' => preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : '#7256df',
            'terms' => Fmt::str($request->input('terms'), 2000),
            'status' => $request->input('status') === 'inactive' ? 'inactive' : 'active',
        ];
        if ($form['name'] === '') {
            throw new AppError('Brand name is required.');
        }
        return $form;
    }

    public function createBrand(Request $request)
    {
        Brand::create($this->readBrandForm($request));
        return ['message' => 'Brand added. Now add voucher codes with “Manage stock”.'];
    }

    public function updateBrand(Request $request, int $id)
    {
        Brand::where('id', $id)->update($this->readBrandForm($request));
        return ['message' => 'Brand saved.'];
    }

    public function brandStock(int $id)
    {
        $brand = Brand::find($id);
        if (! $brand) {
            throw new AppError('Brand not found.', 404);
        }
        $codes = DB::select(
            "SELECT id, amount, code_enc, expires_at, status, (status = 'available' AND expires_at < CURDATE()) AS expired
               FROM brand_codes WHERE brand_id = ? ORDER BY status, id DESC LIMIT 300",
            [$id]
        );
        foreach ($codes as $code) {
            // Only the last 4 characters of a code are shown in the panel.
            $code->code_end = substr(Crypt::decryptString($code->code_enc), -4);
            unset($code->code_enc);
        }
        return [
            'brand' => $brand,
            'summary' => DB::select(
                'SELECT c.amount, SUM(' . self::IN_STOCK . ") AS available, SUM(c.status = 'available' AND c.expires_at < CURDATE()) AS expired, SUM(c.status = 'issued') AS issued
                   FROM brand_codes c WHERE c.brand_id = ? GROUP BY c.amount ORDER BY c.amount",
                [$id]
            ),
            'codes' => $codes,
        ];
    }

    public function addCodes(Request $request, int $id)
    {
        if (! Brand::where('id', $id)->exists()) {
            throw new AppError('Brand not found.', 404);
        }
        [$added, $problems] = VoucherService::addBrandCodes($id, Fmt::str($request->input('text'), 2000000));
        if (! $added && ! $problems) {
            throw new AppError('Nothing to add. Paste codes or choose a CSV file.');
        }
        return ['added' => $added, 'problems' => $problems, 'message' => "$added voucher code(s) added to stock."];
    }

    /** Only unused codes can be removed; issued codes are history. */
    public function deleteCode(int $id)
    {
        if (! DB::delete("DELETE FROM brand_codes WHERE id = ? AND status = 'available'", [$id])) {
            throw new AppError('This code cannot be removed.');
        }
        return ['message' => 'Code removed from stock.'];
    }

    // ---------------------------------------------------------------- redemptions

    /**
     * Redemption history: which Giftkoo voucher was used by which user, for which brand.
     * A voucher is not tied to an account, so "sent to" (recipient) and "redeemed by" (user) can differ.
     */
    public function redemptions(Request $request)
    {
        $search = '%' . Fmt::str($request->query('q'), 100) . '%';
        return ['redemptions' => DB::select(
            'SELECT r.id, r.amount, r.created_at, r.email_status, b.name AS brand_name,
                    u.name AS user_name, u.email AS user_email, u.mobile AS user_mobile,
                    v.code AS voucher_code, v.recipient_email AS sent_to, v.amount AS voucher_amount, v.balance AS voucher_balance,
                    c.name AS company_name
               FROM redemptions r
               JOIN brands b ON b.id = r.brand_id
               JOIN users u ON u.id = r.user_id
               JOIN vouchers v ON v.id = r.voucher_id
               LEFT JOIN companies c ON c.id = v.company_id
              WHERE u.email LIKE ? OR b.name LIKE ? OR v.code LIKE ? OR c.name LIKE ?
              ORDER BY r.id DESC LIMIT ' . ($request->query('all') ? 20000 : 300),
            [$search, $search, $search, $search]
        )];
    }

    public function resendRedemption(int $id)
    {
        $status = VoucherService::sendRedemptionEmail([$id]);
        return ['message' => 'Brand voucher email: ' . str_replace('_', ' ', $status) . '.'];
    }

    // ---------------------------------------------------------------- employees

    public function employees(Request $request)
    {
        $search = '%' . Fmt::str($request->query('q'), 100) . '%';
        return ['employees' => DB::select(
            "SELECT u.id, u.name, u.email, u.mobile, u.status, u.created_at,
                    (SELECT COUNT(*) FROM redemptions r WHERE r.user_id = u.id) AS vouchers,
                    (SELECT COALESCE(SUM(r.amount), 0) FROM redemptions r WHERE r.user_id = u.id) AS redeemed
               FROM users u WHERE u.role = 'employee' AND (u.name LIKE ? OR u.email LIKE ? OR u.mobile LIKE ?)
              ORDER BY u.id DESC LIMIT 300",
            [$search, $search, $search]
        )];
    }

    private function findEmployee(int $id): User
    {
        $employee = User::where('id', $id)->where('role', 'employee')->first();
        if (! $employee) {
            throw new AppError('Employee not found.', 404);
        }
        return $employee;
    }

    public function toggleEmployee(int $id)
    {
        $employee = $this->findEmployee($id);
        $employee->update(['status' => $employee->status === 'active' ? 'inactive' : 'active']);
        return ['message' => "{$employee->email} is now " . ($employee->status === 'active' ? 'active' : 'inactive (cannot login)') . '.'];
    }

    public function employeePassword(Request $request, int $id)
    {
        $employee = $this->findEmployee($id);
        $password = Fmt::str($request->input('password'), 200);
        if (strlen($password) < 8) {
            throw new AppError('New password must be at least 8 characters.');
        }
        $employee->update(['password_hash' => Hash::make($password)]);
        return ['message' => "Password changed for {$employee->email}. Please share it with the employee."];
    }

    // ---------------------------------------------------------------- email log

    public function emails(Request $request)
    {
        $search = '%' . Fmt::str($request->query('q'), 100) . '%';
        $status = $request->query('status');
        $where = '(to_email LIKE ? OR subject LIKE ?)';
        $params = [$search, $search];
        if ($status === 'problem') {
            $where .= " AND status <> 'sent'";
        } elseif (in_array($status, ['sent', 'failed', 'not_sent'], true)) {
            $where .= ' AND status = ?';
            $params[] = $status;
        }
        return [
            'smtpReady' => Mailer::ready(),
            'emails' => DB::select("SELECT id, to_email, subject, type, status, error, created_at, body IS NOT NULL AS has_body FROM email_logs WHERE $where ORDER BY id DESC LIMIT 300", $params),
        ];
    }

    public function email(int $id)
    {
        $email = DB::selectOne('SELECT * FROM email_logs WHERE id = ?', [$id]);
        if (! $email) {
            throw new AppError('Email not found.', 404);
        }
        return ['email' => $email];
    }
}
