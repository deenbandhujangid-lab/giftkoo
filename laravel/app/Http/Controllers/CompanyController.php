<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /api/company/...  pages only a company sees.
 * Every query is limited to the company of the logged-in user.
 * (Send voucher, voucher list and templates are in SharedController.)
 */
class CompanyController extends Controller
{
    public function dashboard(Request $request)
    {
        $id = $request->user()->company_id;
        return [
            'company' => DB::selectOne('SELECT id, name, wallet_balance FROM companies WHERE id = ?', [$id]),
            'sent' => DB::selectOne("SELECT COUNT(*) AS qty, COALESCE(SUM(amount), 0) AS total, COALESCE(SUM(amount - balance), 0) AS used FROM vouchers WHERE company_id = ? AND status <> 'cancelled'", [$id]),
            'emailProblems' => DB::scalar("SELECT COUNT(*) FROM vouchers WHERE company_id = ? AND status = 'active' AND email_status <> 'sent'", [$id]),
            'vouchers' => DB::select('SELECT id, recipient_name, recipient_email, amount, status, created_at FROM vouchers WHERE company_id = ? ORDER BY id DESC LIMIT 8', [$id]),
            'transactions' => DB::select('SELECT * FROM wallet_transactions WHERE company_id = ? ORDER BY id DESC LIMIT 8', [$id]),
        ];
    }

    public function wallet(Request $request)
    {
        $id = $request->user()->company_id;
        return [
            'balance' => DB::scalar('SELECT wallet_balance FROM companies WHERE id = ?', [$id]),
            'transactions' => DB::select('SELECT * FROM wallet_transactions WHERE company_id = ? ORDER BY id DESC LIMIT 1000', [$id]),
        ];
    }

    public function profile(Request $request)
    {
        return ['company' => DB::selectOne('SELECT name, email, phone, gst, logo FROM companies WHERE id = ?', [$request->user()->company_id])];
    }
}
