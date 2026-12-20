<?php

namespace Posio\CabinetKit\Http\Controllers\Auth;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Posio\CabinetKit\Services\LoginThrottle;
use Posio\CabinetKit\Services\RegistrationApprovalService;
use Posio\CabinetKit\Support\CabinetRedirects;
use Posio\CabinetKit\Support\LoginMode;

class LoginController extends Controller
{
    public function showLogin()
    {
        // Outcome of whatever sent the visitor back here — a verification link,
        // a finished password reset, an abandoned social sign-in.
        return Inertia::render('pages/Auth/Login', [
            // При закрытом входе посетитель узнаёт об этом до того, как введёт пароль.
            'status' => session('status') ?? (LoginMode::isClosed() ? 'login-closed' : null),
            // Почта, под которой предлагают войти (например после смены аккаунта при подтверждении).
            'email' => session('email'),
        ]);
    }

    public function login(Request $request, RegistrationApprovalService $approvals, LoginThrottle $throttle)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $remember = (bool) $request->boolean('remember');

        $throttle->ensureNotPaused($request, $credentials['email']);

        if (! Auth::attempt($credentials, $remember)) {
            $throttle->recordFailure($request, $credentials['email']);

            // Неудача, начавшая паузу, сразу говорит, сколько ждать.
            $paused = $throttle->pausedFor($request, $credentials['email']);

            throw $paused > 0 ? $throttle->pausedException($paused) : ValidationException::withMessages([
                'email' => __('These credentials do not match our records.'),
            ]);
        }

        $throttle->recordSuccess($request, $credentials['email']);

        if (! LoginMode::admits(Auth::user())) {
            Auth::guard('web')->logout();
            $request->session()->regenerate();

            throw ValidationException::withMessages([
                'email' => __('cabinet-kit::auth.login_closed'),
            ]);
        }

        // Неподтверждённого пускаем — ему нужен экран подтверждения почты; подтверждённому
        // без одобрения администратора входить некуда.
        if (Auth::user()->hasVerifiedEmail() && $approvals->isPending(Auth::user())) {
            Auth::guard('web')->logout();
            $request->session()->regenerate();

            throw \Illuminate\Validation\ValidationException::withMessages([
                'email' => __('cabinet-kit::auth.pending_approval'),
            ]);
        }

        $request->session()->regenerate();

        // Адрес, с которого отправили на вход (ссылка одобрения из письма), важнее стартовой страницы.
        return redirect(CabinetRedirects::intended('after_login'));
    }

    public function logout(Request $request)
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // Адрес после выхода может лежать вне приложения кабинета (вход публичного сайта):
        // обычный редирект Inertia открыл бы его внутри оболочки кабинета.
        if (config('cabinet-kit.logout.full_reload', false)) {
            return Inertia::location(CabinetRedirects::url('after_logout'));
        }

        return redirect(CabinetRedirects::url('after_logout'));
    }
}
