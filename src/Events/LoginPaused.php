<?php

namespace Posio\CabinetKit\Events;

use Illuminate\Http\Request;

// Серия неудачных входов поставила вход на паузу. Хост решает, считать ли это атакой:
// несколько пауз подряд с одного адреса - уже не забытый пароль.
class LoginPaused
{
    public function __construct(
        public Request $request,
        public string $email,
        // Какой счётчик сработал: почта с адреса, адрес по всем почтам или почта со всех адресов.
        public string $scope,
        // Номер паузы подряд для этого счётчика, начиная с первой.
        public int $strike,
        public int $minutes,
    ) {}
}
