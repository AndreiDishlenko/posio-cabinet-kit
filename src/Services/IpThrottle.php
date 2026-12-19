<?php

namespace Posio\CabinetKit\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

// Ограничение частоты гостевых действий с одного IP (регистрация, сброс пароля):
// у гостя нет учётки, по которой можно считать, поэтому считаем по адресу.
// Действие задаётся либо числом за окно (max_per_ip за decay_minutes), либо
// интервалом (не чаще раза в interval_minutes).
class IpThrottle
{
    public const REGISTRATION = 'registration';

    public const PASSWORD_RESET = 'password_reset';

    // Значения на случай, если хост не задал своих.
    protected const DEFAULTS = [
        self::REGISTRATION => ['max_per_ip' => 2, 'decay_minutes' => 60],
        self::PASSWORD_RESET => ['interval_minutes' => 5],
    ];

    public function tooMany(Request $request, string $action): bool
    {
        $max = $this->maxPerIp($action);

        return $max > 0 && RateLimiter::tooManyAttempts($this->key($request, $action), $max);
    }

    public function ensureAllowed(Request $request, string $action): void
    {
        if (! $this->tooMany($request, $action)) {
            return;
        }

        throw ValidationException::withMessages([
            'error' => __("cabinet-kit::auth.{$action}_throttle", [
                'minutes' => $this->minutesLeft($request, $action),
                'interval' => $this->decayMinutes($action),
            ]),
        ]);
    }

    public function hit(Request $request, string $action): void
    {
        if ($this->maxPerIp($action) <= 0) {
            return;
        }

        RateLimiter::hit($this->key($request, $action), $this->decayMinutes($action) * 60);
    }

    public function minutesLeft(Request $request, string $action): int
    {
        return max(1, (int) ceil(RateLimiter::availableIn($this->key($request, $action)) / 60));
    }

    protected function key(Request $request, string $action): string
    {
        return "cabinet-kit-{$action}:".$request->ip();
    }

    protected function maxPerIp(string $action): int
    {
        $interval = $this->setting($action, 'interval_minutes');

        if ($interval !== null) {
            return (int) $interval > 0 ? 1 : 0;
        }

        return (int) $this->setting($action, 'max_per_ip', 0);
    }

    protected function decayMinutes(string $action): int
    {
        return max(1, (int) ($this->setting($action, 'interval_minutes') ?? $this->setting($action, 'decay_minutes', 60)));
    }

    // Настройка хоста целиком заменяет набор по умолчанию: иначе интервал из
    // умолчаний смешался бы с окном, заданным хостом.
    protected function setting(string $action, string $key, $default = null)
    {
        $settings = config("cabinet-kit.ip_limits.{$action}");

        if (! is_array($settings)) {
            $settings = self::DEFAULTS[$action] ?? [];
        }

        return $settings[$key] ?? $default;
    }
}
