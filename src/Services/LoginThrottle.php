<?php

namespace Posio\CabinetKit\Services;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Posio\CabinetKit\Events\LoginPaused;

// Защита входа от подбора пароля: серия неудач ставит вход на паузу, а не блокирует.
// Каждая следующая серия подряд даёт паузу длиннее; после спокойного часа отсчёт
// начинается заново. Решение о блокировке адреса - за сторожем хоста по событиям пауз.
//
// Три независимых счётчика:
//   email_ip - почта с одного адреса: человек забыл пароль;
//   ip       - адрес по всем почтам: перебор списка учёток, смена почты счётчик не обнуляет;
//   email    - почта со всех адресов: распределённый подбор одной учётки. Адреса, с которых
//              в эту учётку уже входили, такой паузой не закрываются - владелец не страдает
//              от чужой атаки.
class LoginThrottle
{
    public const SCOPE_EMAIL_IP = 'email_ip';

    public const SCOPE_IP = 'ip';

    public const SCOPE_EMAIL = 'email';

    // Значения на случай, если хост не задал своих.
    protected const DEFAULT_SCOPES = [
        self::SCOPE_EMAIL_IP => ['max_attempts' => 5, 'window_minutes' => 15, 'pauses' => [1, 5, 15]],
        self::SCOPE_IP => ['max_attempts' => 20, 'window_minutes' => 5, 'pauses' => [5, 15, 30]],
        self::SCOPE_EMAIL => ['max_attempts' => 15, 'window_minutes' => 15, 'pauses' => [15, 30, 60]],
    ];

    // Секунд до конца самой долгой из действующих пауз; 0 - вход открыт.
    public function pausedFor(Request $request, string $email): int
    {
        $now = now()->getTimestamp();
        $left = 0;

        foreach ($this->keys($request, $email) as $scope => $key) {
            if (! $this->isActive($scope) || $this->spares($scope, $request, $email)) {
                continue;
            }

            $left = max($left, (int) Cache::get("{$key}:pause", 0) - $now);
        }

        return max(0, $left);
    }

    // Попытка во время паузы отбивается до проверки пароля: подбор не продвигается, а
    // сервер не тратит время на хеширование.
    public function ensureNotPaused(Request $request, string $email): void
    {
        $seconds = $this->pausedFor($request, $email);

        if ($seconds <= 0) {
            return;
        }

        event(new Lockout($request));

        throw $this->pausedException($seconds);
    }

    public function pausedException(int $seconds): ValidationException
    {
        return ValidationException::withMessages([
            'email' => __('cabinet-kit::auth.throttle', [
                'seconds' => $seconds,
                'minutes' => max(1, (int) ceil($seconds / 60)),
            ]),
        ]);
    }

    public function recordFailure(Request $request, string $email): void
    {
        foreach ($this->keys($request, $email) as $scope => $key) {
            if (! $this->isActive($scope)) {
                continue;
            }

            $settings = $this->scope($scope);

            if ($this->countFailure($key, $settings['window_minutes'] * 60) < $settings['max_attempts']) {
                continue;
            }

            // После паузы серия считается заново: человек получает новые попытки.
            Cache::forget("{$key}:failures");

            [$strike, $minutes] = $this->startPause($key, $settings['pauses']);

            event(new LoginPaused($request, $email, $scope, $strike, $minutes));
        }
    }

    // Верный пароль снимает серию только для этой почты с этого адреса: счётчик адреса
    // не сбрасывается, иначе вход в собственную учётку между попытками обнулял бы перебор.
    public function recordSuccess(Request $request, string $email): void
    {
        $key = $this->keys($request, $email)[self::SCOPE_EMAIL_IP];

        Cache::forget("{$key}:failures");
        Cache::forget("{$key}:pause");
        Cache::forget("{$key}:strikes");

        Cache::put($this->knownIpKey($request, $email), true, now()->addDays($this->knownIpDays()));
    }

    // Окно считается от первой неудачи серии. Всё состояние входа лежит в основном хранилище
    // кэша, а не в хранилище лимитов: счётчик, пауза и память о сериях не расходятся по разным
    // хранилищам, если у хоста они настроены по-разному.
    protected function countFailure(string $key, int $window_seconds): int
    {
        Cache::add("{$key}:failures", 0, $window_seconds);

        return (int) Cache::increment("{$key}:failures");
    }

    /**
     * @return array{0: int, 1: int} номер серии подряд и длительность паузы в минутах
     */
    protected function startPause(string $key, array $pauses): array
    {
        $strike = (int) Cache::get("{$key}:strikes", 0) + 1;
        $minutes = max(1, (int) ($pauses[min($strike, count($pauses)) - 1] ?? 1));

        Cache::put("{$key}:pause", now()->addMinutes($minutes)->getTimestamp(), $minutes * 60);

        // Память о сериях переживает саму паузу: рост сбрасывает только спокойный период после неё.
        Cache::put("{$key}:strikes", $strike, ($minutes + $this->escalationResetMinutes()) * 60);

        return [$strike, $minutes];
    }

    protected function spares(string $scope, Request $request, string $email): bool
    {
        return $scope === self::SCOPE_EMAIL && Cache::has($this->knownIpKey($request, $email));
    }

    /**
     * @return array<string, string>
     */
    protected function keys(Request $request, string $email): array
    {
        $email = $this->normalizeEmail($email);
        $ip = (string) $request->ip();

        return [
            self::SCOPE_EMAIL_IP => 'cabinet-kit-login:email_ip:'.sha1($email.'|'.$ip),
            self::SCOPE_IP => 'cabinet-kit-login:ip:'.$ip,
            self::SCOPE_EMAIL => 'cabinet-kit-login:email:'.sha1($email),
        ];
    }

    protected function knownIpKey(Request $request, string $email): string
    {
        return 'cabinet-kit-login:known:'.sha1($this->normalizeEmail($email).'|'.$request->ip());
    }

    protected function normalizeEmail(string $email): string
    {
        return Str::transliterate(Str::lower(trim($email)));
    }

    protected function isActive(string $scope): bool
    {
        return $this->scope($scope)['max_attempts'] > 0;
    }

    /**
     * @return array{max_attempts: int, window_minutes: int, pauses: int[]}
     */
    protected function scope(string $scope): array
    {
        $configured = config("cabinet-kit.login.scopes.{$scope}");
        $settings = (is_array($configured) ? $configured : []) + self::DEFAULT_SCOPES[$scope];

        // Конфиг хоста из версий с одним счётчиком: ноль там снимал защиту целиком.
        if (config('cabinet-kit.login.max_attempts') !== null && (int) config('cabinet-kit.login.max_attempts') === 0) {
            $settings['max_attempts'] = 0;
        }

        return [
            'max_attempts' => max(0, (int) $settings['max_attempts']),
            'window_minutes' => max(1, (int) $settings['window_minutes']),
            'pauses' => array_values(array_filter(array_map('intval', (array) $settings['pauses']))) ?: [1],
        ];
    }

    protected function escalationResetMinutes(): int
    {
        return max(1, (int) config('cabinet-kit.login.escalation_reset_minutes', 60));
    }

    protected function knownIpDays(): int
    {
        return max(1, (int) config('cabinet-kit.login.known_ip_days', 90));
    }
}
