<?php

namespace App\Http\Controllers;

use App\Exceptions\AppError;
use App\Services\VoucherService;
use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * /api/employee/...  what a logged-in employee can do: redeem brand vouchers with a Giftkoo code + PIN.
 * Giftkoo vouchers are not saved in the account — code + PIN are entered every time.
 */
class EmployeeController extends Controller
{
    /** Check a Giftkoo code + PIN and show its balance before redeeming. */
    public function checkVoucher(Request $request)
    {
        $v = VoucherService::checkVoucher(Fmt::str($request->input('code'), 40), Fmt::str($request->input('pin'), 10));
        return ['voucher' => ['code' => $v->code, 'balance' => (float) $v->balance, 'expires_at' => $v->expires_at]];
    }

    /**
     * Pay for brand vouchers with a Giftkoo code + PIN: one brand, one value, quantity 1-10.
     * The brand codes go to the registered email only; the website just gets a summary for the success message.
     */
    public function redeem(Request $request)
    {
        return VoucherService::redeemVoucher(
            Fmt::str($request->input('code'), 40),
            Fmt::str($request->input('pin'), 10),
            $request->user()->id,
            Fmt::int($request->input('brand_id')),
            (float) Fmt::str($request->input('amount'), 12),
            Fmt::int($request->input('qty') ?? 1)
        );
    }

    /** History of brand vouchers this employee redeemed — without the codes (those are in the email). */
    public function redemptions(Request $request)
    {
        return ['redemptions' => DB::select(
            'SELECT r.id, r.amount, r.created_at, r.email_status, b.name AS brand_name
               FROM redemptions r JOIN brands b ON b.id = r.brand_id
              WHERE r.user_id = ? ORDER BY r.id DESC',
            [$request->user()->id]
        )];
    }

    public function resendRedemption(Request $request, int $id)
    {
        // Only the owner's own redemption can be emailed again.
        if (! DB::table('redemptions')->where('id', $id)->where('user_id', $request->user()->id)->exists()) {
            throw new AppError('Voucher not found.', 404);
        }
        VoucherService::sendRedemptionEmail([$id]);
        return ['message' => "Voucher details emailed again to {$request->user()->email}."];
    }
}
