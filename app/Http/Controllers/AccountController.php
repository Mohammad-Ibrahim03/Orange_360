<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class AccountController extends Controller
{
    public function login(Request $request)
    {
        $data = $request->validate(['email' => 'required|email|max:255', 'password' => 'required|string|max:255']);
        $data['email'] = Str::lower($data['email']);

        if (! Auth::attempt($data + ['status' => 'active'], $request->boolean('remember'))) {
            throw ValidationException::withMessages(['email' => 'تحقق من البريد وكلمة المرور وتفعيل الحساب.']);
        }

        $request->session()->regenerate();

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public function sendLink(Request $request)
    {
        $email = Str::lower($request->validate(['email' => 'required|email|max:255'])['email']);
        try {
            Password::sendResetLink(['email' => $email, fn ($query) => $query->whereIn('status', ['invited', 'active'])]);
        } catch (\Throwable $error) {
            report($error);
        }

        return back()->with('notice', 'إذا كان الحساب مسجّلًا، سيصلك رابط لتفعيل الحساب أو تغيير كلمة المرور.');
    }

    public function reset(Request $request)
    {
        $data = $request->validate([
            'token' => 'required|string', 'email' => 'required|email|max:255',
            'password' => ['required', 'string', 'max:72', 'confirmed', PasswordRule::min(10)],
        ]);
        $data['email'] = Str::lower($data['email']);
        $result = Password::reset($data + [fn ($query) => $query->whereIn('status', ['invited', 'active'])], function (User $user, string $password) {
            $user->forceFill([
                'password' => $password, 'remember_token' => Str::random(60),
                'status' => 'active', 'account_activated_at' => $user->account_activated_at ?? now(),
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();
            event(new PasswordReset($user));
        });
        if ($result !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'الرابط غير صالح أو انتهت صلاحيته. اطلب رابطًا جديدًا.']);
        }

        return redirect()->route('login')->with('notice', 'تم حفظ كلمة المرور. يمكنك تسجيل الدخول.');
    }
}

