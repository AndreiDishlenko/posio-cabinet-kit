<?php

namespace Posio\CabinetKit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Posio\CabinetKit\Support\TemporaryIpBans;
use Symfony\Component\HttpFoundation\IpUtils;

// Закрывает весь сервис адресам из списка блокировок и временно заблокированным (сторож
// атак, команда ip:ban). Стоит первым в глобальной цепочке: заблокированный запрос не
// открывает сессию и не трогает базу.
class BlockListedIps
{
    // Список разбирается один раз на значение настройки, а не на каждый запрос.
    protected static ?string $parsedFrom = null;

    /** @var array<string, true> отдельные адреса в каноническом виде */
    protected static array $exact = [];

    /** @var string[] подсети */
    protected static array $ranges = [];

    public function handle(Request $request, Closure $next)
    {
        $ip = $request->ip();

        if ($ip !== null && (static::isBlocked($ip) || TemporaryIpBans::isBanned($ip))) {
            // Голый ответ без шаблонов: страница ошибки приложения уводила бы на свои
            // маршруты, а они закрыты тем же списком.
            return response('Access denied', 403, ['Content-Type' => 'text/plain; charset=UTF-8']);
        }

        return $next($request);
    }

    public static function isBlocked(string $ip): bool
    {
        static::load();

        if (static::$exact === [] && static::$ranges === []) {
            return false;
        }

        if (isset(static::$exact[static::canonical($ip) ?? $ip])) {
            return true;
        }

        return static::$ranges !== [] && IpUtils::checkIp($ip, static::$ranges);
    }

    protected static function load(): void
    {
        $setting = config('cabinet-kit.blocked_ips', '');
        $raw = is_array($setting) ? implode(',', $setting) : (string) $setting;

        if ($raw === static::$parsedFrom) {
            return;
        }

        static::$parsedFrom = $raw;
        static::$exact = [];
        static::$ranges = [];

        foreach (preg_split('/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) as $entry) {
            if (str_contains($entry, '/')) {
                static::$ranges[] = $entry;

                continue;
            }

            // Опечатка в адресе не должна блокировать что-то другое - такая запись пропускается.
            $canonical = static::canonical($entry);

            if ($canonical !== null) {
                static::$exact[$canonical] = true;
            }
        }
    }

    // Один IPv6-адрес пишется по-разному (сокращения нулей, регистр) - сравниваем
    // в едином виде.
    protected static function canonical(string $ip): ?string
    {
        $packed = @inet_pton($ip);

        return $packed === false ? null : inet_ntop($packed);
    }
}
