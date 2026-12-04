<?php

use App\Exceptions\AppError;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\SharedController;
use App\Http\Middleware\ApiRules;
use App\Services\VoucherService;
use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

// All addresses of the site.
//
//   /api/auth/...      login, sign up, logout                 AuthController
//   /api/brands        public list of brands
//   /api/employee/...  redeem vouchers                        EmployeeController
//   /api/company/...   company panel                          CompanyController + SharedController
//   /api/admin/...     super admin panel                      AdminController   + SharedController
//   everything else    the React website (public/index.html)

Route::pattern('id', '[0-9]+');

Route::prefix('api')->middleware(ApiRules::class)->group(function () {

    // ---- login (everyone)
    Route::get('auth/me', [AuthController::class, 'me']);
    Route::post('auth/login', [AuthController::class, 'login']);
    Route::post('auth/register', [AuthController::class, 'register']);
    Route::post('auth/logout', [AuthController::class, 'logout']);
    Route::put('auth/password', [AuthController::class, 'password']);
    Route::put('auth/profile', [AuthController::class, 'profile'])->middleware('role:employee');

    // Brand list for the website: /api/brands?q=amazon&country=India&page=2
    Route::get('brands', fn (Request $request) => VoucherService::brandsWithStock(
        Fmt::str($request->query('q'), 60), Fmt::str($request->query('country'), 60), Fmt::int($request->query('page') ?? 1)
    ));

    // ---- employee
    Route::prefix('employee')->middleware('role:employee')->group(function () {
        Route::post('check-voucher', [EmployeeController::class, 'checkVoucher']);
        Route::post('redeem', [EmployeeController::class, 'redeem']);
        Route::get('redemptions', [EmployeeController::class, 'redemptions']);
        Route::post('redemptions/{id}/resend', [EmployeeController::class, 'resendRedemption']);
    });

    // ---- pages that both panels have (same code, different data scope)
    foreach (['admin' => 'super_admin', 'company' => 'company'] as $panel => $role) {
        Route::prefix($panel)->middleware("role:$role")->group(function () {
            Route::get('send/options', [SharedController::class, 'sendOptions']);
            Route::post('send/preview', [SharedController::class, 'sendPreview']);
            Route::post('send', [SharedController::class, 'send']);
            Route::get('vouchers', [SharedController::class, 'vouchers']);
            Route::post('vouchers/{id}/resend', [SharedController::class, 'resendVoucher']);
            Route::get('templates', [SharedController::class, 'templates']);
            Route::post('templates', [SharedController::class, 'createTemplate']);
            Route::put('templates/{id}', [SharedController::class, 'updateTemplate']);
            Route::post('templates/{id}/toggle', [SharedController::class, 'toggleTemplate']);
        });
    }

    // ---- company only
    Route::prefix('company')->middleware('role:company')->group(function () {
        Route::get('dashboard', [CompanyController::class, 'dashboard']);
        Route::get('wallet', [CompanyController::class, 'wallet']);
        Route::get('profile', [CompanyController::class, 'profile']);
    });

    // ---- super admin only
    Route::prefix('admin')->middleware('role:super_admin')->group(function () {
        Route::get('dashboard', [AdminController::class, 'dashboard']);

        Route::get('companies', [AdminController::class, 'companies']);
        Route::post('companies', [AdminController::class, 'createCompany']);
        Route::put('companies/{id}', [AdminController::class, 'updateCompany']);

        Route::post('recharge', [AdminController::class, 'recharge']);
        Route::get('wallet', [AdminController::class, 'wallet']);

        Route::post('vouchers/{id}/cancel', [AdminController::class, 'cancelVoucher']);
        Route::post('vouchers/{id}/unlock', [AdminController::class, 'unlockVoucher']);

        Route::get('brands', [AdminController::class, 'brands']);
        Route::post('brands', [AdminController::class, 'createBrand']);
        Route::put('brands/{id}', [AdminController::class, 'updateBrand']);
        Route::get('brands/{id}/stock', [AdminController::class, 'brandStock']);
        Route::post('brands/{id}/codes', [AdminController::class, 'addCodes']);
        Route::delete('codes/{id}', [AdminController::class, 'deleteCode']);

        Route::get('redemptions', [AdminController::class, 'redemptions']);
        Route::post('redemptions/{id}/resend', [AdminController::class, 'resendRedemption']);

        Route::get('employees', [AdminController::class, 'employees']);
        Route::post('employees/{id}/toggle', [AdminController::class, 'toggleEmployee']);
        Route::post('employees/{id}/password', [AdminController::class, 'employeePassword']);

        Route::get('emails', [AdminController::class, 'emails']);
        Route::get('emails/{id}', [AdminController::class, 'email']);
    });

    // Any other /api address does not exist.
    Route::any('{any}', fn () => throw new AppError('Not found.', 404))->where('any', '.*');
});

// Called by GitHub after each deploy (.github/workflows/deploy.yml) to update the live database,
// because shared hosting has no terminal. Runs only NEW migration files; never deletes data, never seeds.
// Works only with the secret GIFTKOO_DEPLOY_TOKEN from .env; without a token set, the address does not exist.
Route::post('deploy/migrate', function (Request $request) {
    $token = (string) config('giftkoo.deploy_token');
    abort_unless($token !== '' && hash_equals($token, (string) $request->header('X-Deploy-Token')), 404);

    Artisan::call('migrate', ['--force' => true]);
    $result = Artisan::output();
    Artisan::call('optimize:clear');

    return response($result, 200, ['Content-Type' => 'text/plain']);
})->middleware('throttle:5,1');

// Every other address shows the React website; React itself decides which page to show.
// (public/index.html is created by "npm run build" in the frontend folder.)
Route::fallback(function () {
    $page = public_path('index.html');
    abort_unless(is_file($page), 503, 'The website is not built yet. Run "npm run build" in the frontend folder.');
    return response()->file($page, ['Cache-Control' => 'no-cache']);
});
