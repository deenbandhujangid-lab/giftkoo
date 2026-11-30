<?php

namespace App\Http\Controllers;

use App\Exceptions\AppError;
use App\Models\User;
use App\Services\Mailer;
use App\Support\Fmt;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * /api/auth/...  login, sign up, logout, change password — same for all three roles.
 */
class AuthController extends Controller
{
    public function me(Request $request)
    {
        $user = $request->user();
        if ($user && ! $user->canLogin()) {
            Auth::logout();
            $user = null;
        }
        return ['user' => $user?->publicData()];
    }

    public function login(Request $request)
    {
        $email = strtolower(Fmt::str($request->input('email'), 190));
        $password = Fmt::str($request->input('password'), 200);

        // Slow down password guessing: max 10 wrong passwords per email in 15 minutes.
        $limitKey = 'login:' . $email;
        if (RateLimiter::tooManyAttempts($limitKey, 10)) {
            throw new AppError('Too many wrong attempts. Please try again after 15 minutes.', 429);
        }

        $user = User::where('email', $email)->first();
        if (! $user || ! Hash::check($password, $user->password_hash)) {
            RateLimiter::hit($limitKey, 15 * 60);
            throw new AppError('Email or password is not correct.');
        }
        if (! $user->canLogin()) {
            throw new AppError('This account is inactive. Please contact Giftkoo support.');
        }

        RateLimiter::clear($limitKey);
        Auth::login($user);
        $request->session()->regenerate();
        return ['user' => $user->publicData()];
    }

    /** Employee sign up. (Company and admin logins are created by the super admin, not here.) */
    public function register(Request $request)
    {
        $name = Fmt::str($request->input('name'), 150);
        $email = strtolower(Fmt::str($request->input('email'), 190));
        $mobile = Fmt::str($request->input('mobile'), 30);
        $password = Fmt::str($request->input('password'), 200);

        if ($name === '') {
            throw new AppError('Please enter your name.');
        }
        if (! Fmt::validEmail($email)) {
            throw new AppError('Please enter a valid email address.');
        }
        if (! Fmt::validMobile($mobile)) {
            throw new AppError('Please enter a valid mobile number.');
        }
        if (strlen($password) < 8) {
            throw new AppError('Password must be at least 8 characters.');
        }
        if (User::where('email', $email)->exists()) {
            throw new AppError('An account with this email already exists. Please login.');
        }

        $user = User::create(['role' => 'employee', 'name' => $name, 'email' => $email, 'mobile' => $mobile, 'password_hash' => Hash::make($password)]);
        Mailer::send(
            $email,
            'Welcome to Giftkoo',
            Mailer::layout('<p>Hi ' . e($name) . ',</p><p>Your Giftkoo account is ready. Brand vouchers you redeem will be sent to this email address.</p>' . Mailer::button('Redeem a voucher', '/redeem')),
            'welcome',
            $user->id
        );

        Auth::login($user);
        $request->session()->regenerate();
        return ['user' => $user->publicData()];
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        return ['ok' => true];
    }

    public function password(Request $request)
    {
        $user = $request->user();
        if (! $user) {
            throw new AppError('Please login to continue.', 401);
        }
        $new = Fmt::str($request->input('new'), 200);
        if (! Hash::check(Fmt::str($request->input('current'), 200), $user->password_hash)) {
            throw new AppError('Current password is not correct.');
        }
        if (strlen($new) < 8) {
            throw new AppError('New password must be at least 8 characters.');
        }
        $user->update(['password_hash' => Hash::make($new)]);
        return ['message' => 'Password changed.'];
    }

    /** Employee profile (company details are managed by the super admin). */
    public function profile(Request $request)
    {
        $name = Fmt::str($request->input('name'), 150);
        $mobile = Fmt::str($request->input('mobile'), 30);
        if ($name === '' || ! Fmt::validMobile($mobile)) {
            throw new AppError('Please enter your name and a valid mobile number.');
        }
        $request->user()->update(['name' => $name, 'mobile' => $mobile]);
        return ['message' => 'Profile updated.', 'user' => $request->user()->publicData()];
    }
}
