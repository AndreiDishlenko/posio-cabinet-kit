<?php

namespace Posio\CabinetKit\Exceptions;

use RuntimeException;

// Новую учётку с этого IP сейчас заводить нельзя: исчерпан лимит регистраций.
// Отдельный класс, чтобы вход через провайдера отличал отказ от сбоя.
class SignUpThrottledException extends RuntimeException
{
}
