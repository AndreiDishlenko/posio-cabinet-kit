<?php

namespace Posio\CabinetKit\Support;

// Временные блокировки адресов: их ставит сторож атак хоста или оператор командой, и
// они снимаются сами по сроку. Хранятся файлом, а не в базе и не в кэше: проверка стоит
// первой на каждом запросе и должна работать и тогда, когда база задыхается под атакой.
class TemporaryIpBans
{
    public static function path(): string
    {
        return storage_path('framework/cabinet-kit/ip-bans.json');
    }

    public static function isBanned(string $ip): bool
    {
        $path = static::path();

        // Без блокировок файла нет - обычный запрос платит одной проверкой его наличия.
        if (! is_file($path)) {
            return false;
        }

        $key = static::canonical($ip) ?? $ip;

        return isset(static::active(static::read($path))[$key]);
    }

    /**
     * Действующие блокировки.
     *
     * @return array<string, array{until: int, reason: string, at: int}>
     */
    public static function all(): array
    {
        $path = static::path();

        return is_file($path) ? static::active(static::read($path)) : [];
    }

    public static function ban(string $ip, int $minutes, string $reason = ''): bool
    {
        $key = static::canonical($ip);

        if ($key === null || $minutes <= 0) {
            return false;
        }

        return static::mutate(function (array $bans) use ($key, $minutes, $reason) {
            $now = time();

            // Повторная блокировка продлевает срок, но не сокращает уже назначенный.
            $bans[$key] = [
                'until'  => max($now + $minutes * 60, (int) ($bans[$key]['until'] ?? 0)),
                'reason' => mb_substr($reason, 0, 200),
                'at'     => $now,
            ];

            return $bans;
        });
    }

    public static function unban(string $ip): bool
    {
        $key = static::canonical($ip) ?? $ip;
        $found = false;

        static::mutate(function (array $bans) use ($key, &$found) {
            $found = isset($bans[$key]);
            unset($bans[$key]);

            return $bans;
        });

        return $found;
    }

    protected static function read(string $path): array
    {
        $data = json_decode((string) @file_get_contents($path), true);

        return is_array($data) ? $data : [];
    }

    protected static function active(array $bans): array
    {
        $now = time();

        return array_filter($bans, fn ($entry) => is_array($entry) && (int) ($entry['until'] ?? 0) > $now);
    }

    // Запись через временный файл и переименование: читатель на соседнем запросе не
    // увидит наполовину записанный список и не пропустит заблокированный адрес.
    protected static function mutate(callable $change): bool
    {
        $path = static::path();
        $dir = dirname($path);

        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return false;
        }

        $lock = @fopen($path.'.lock', 'c');

        if ($lock === false) {
            return false;
        }

        try {
            flock($lock, LOCK_EX);

            $bans = $change(static::active(is_file($path) ? static::read($path) : []));

            $tmp = $path.'.'.getmypid().'.tmp';

            if (@file_put_contents($tmp, json_encode($bans, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false) {
                return false;
            }

            return @rename($tmp, $path);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    // Один IPv6-адрес пишется по-разному (сокращения нулей, регистр) - храним в едином виде.
    protected static function canonical(string $ip): ?string
    {
        $packed = @inet_pton(trim($ip));

        return $packed === false ? null : inet_ntop($packed);
    }
}
