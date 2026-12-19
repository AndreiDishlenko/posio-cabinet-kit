<?php

namespace Posio\CabinetKit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Posio\CabinetKit\Support\RegistrationMode;

// При закрытой регистрации её формы и всё, что может завести учётку (вход через
// провайдеров, ссылка одобрения), отвечают 404. Маршруты остаются зарегистрированными,
// чтобы страницы по-прежнему могли строить их адреса.
class RequireRegistrationNotClosed
{
    public function handle(Request $request, Closure $next)
    {
        if (RegistrationMode::allowsSignUp()) {
            return $next($request);
        }

        // Регистрация закрыта на время, а не насовсем: посетитель с кнопки «Зареєструватися»
        // получает объяснение на экране входа вместо пустой страницы 404.
        if (config('cabinet-kit.registration_closed_redirect', false)) {
            return redirect()->route('login')->with('status', 'registration-closed');
        }

        abort(404);
    }
}
