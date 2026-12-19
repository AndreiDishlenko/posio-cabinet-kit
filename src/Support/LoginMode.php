<?php

namespace Posio\CabinetKit\Support;

use Throwable;

// Рубильник новых входов в кабинет. Закрытый вход пускает только администраторов
// платформы, чтобы рубильником нельзя было запереть самих себя; уже открытые сессии
// не прерываются. Непонятное значение в настройке читается как «закрыт» - так же,
// как у регистрации: опечатка во время инцидента не должна оставить вход открытым.
class LoginMode
{
    public const OPEN = 'open';

    public const CLOSED = 'closed';

    public static function isClosed(): bool
    {
        return strtolower(trim((string) config('cabinet-kit.login_access', self::OPEN))) !== self::OPEN;
    }

    public static function admits($user): bool
    {
        if (! static::isClosed()) {
            return true;
        }

        if (method_exists($user, 'isSystem') && $user->isSystem()) {
            return true;
        }

        $permission = (string) config('cabinet-kit.login_closed_bypass_permission', 'sysper-users');

        if ($permission === '' || ! method_exists($user, 'canSystem')) {
            return false;
        }

        // Неизвестное право у хоста - не повод открыть вход.
        try {
            return (bool) $user->canSystem($permission);
        } catch (Throwable) {
            return false;
        }
    }
}
