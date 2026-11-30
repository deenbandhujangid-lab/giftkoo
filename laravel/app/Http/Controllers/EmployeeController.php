<?php

namespace App\Http\Controllers;

use App\Exceptions\AppError;
use App\Services\VoucherService;
use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /api/employee/...  what a logged-in employee can do: add a voucher with code + PIN and redeem it.
 */
class EmployeeController extends Controller
{
    const VOUCHER_SQL = "SELECT v.id, v.code, v.amount, v.balance, v.occasion, v.status, v.expires_at,
            (v.status = 'active' AND v.expires_at < CURDATE()) AS expired, COALESCE(c.name, 'Giftkoo') AS from_name
       FROM vouchers v LEFT JOIN companies c ON c.id = v.company_id";

    /** Step 1: enter Giftkoo code + PIN. The voucher is then linked to this employee. */
    public function unlock(Request $request)
    {
        return ['voucherId' => VoucherService::unlockVoucher(Fmt::str($request->input('code'), 40), Fmt::str($request->input('pin'), 10), $request->user()->id)];
    }

    /** Vouchers this employee has added. */
    public function vouchers(Request $request)
    {
        return ['vouchers' => DB::select(self::VOUCHER_SQL . ' WHERE v.claimed_by = ? ORDER BY v.id DESC', [$request->user()->id])];
    }

    public function voucher(Request $request, int $id)
    {
        $voucher = DB::selectOne(self::VOUCHER_SQL . ' WHERE v.id = ? AND v.claimed_by = ?', [$id, $request->user()->id]);
        if (! $voucher) {
            throw new AppError('Voucher not found in your account.', 404);
        }
        return ['voucher' => $voucher];
    }

    /** Step 2: exchange voucher value for a brand voucher. Returns the brand code + PIN. */
    public function redeem(Request $request)
    {
        $redemptionId = VoucherService::redeemVoucher(
            Fmt::int($request->input('voucher_id')),
            $request->user()->id,
            Fmt::int($request->input('brand_id')),
            (float) Fmt::str($request->input('amount'), 12)
        );
        return ['redemption' => VoucherService::getRedemptions('r.id = ?', [$redemptionId])[0]];
    }

    /** Brand vouchers this employee has received. */
    public function redemptions(Request $request)
    {
        return ['redemptions' => VoucherService::getRedemptions('r.user_id = ?', [$request->user()->id])];
    }

    public function resendRedemption(Request $request, int $id)
    {
        // Only the owner's own redemption can be emailed again.
        if (! DB::table('redemptions')->where('id', $id)->where('user_id', $request->user()->id)->exists()) {
            throw new AppError('Voucher not found.', 404);
        }
        VoucherService::sendRedemptionEmail($id);
        return ['message' => "Voucher details emailed again to {$request->user()->email}."];
    }
}
