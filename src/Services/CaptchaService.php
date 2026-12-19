<?php

namespace Posio\CabinetKit\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Psr\Log\LoggerInterface;

// Проверка «не робот» через Cloudflare Turnstile: виджет на форме выдаёт одноразовый
// токен на 5 минут, сервер подтверждает его у Cloudflare.
class CaptchaService
{
    public const VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public const ACTION_REGISTER = 'register';

    public const ACTION_PASSWORD_RESET = 'password_reset';

    // Ответы Cloudflare, означающие ошибку настройки, а не робота: о них нужно знать.
    protected const SETUP_ERRORS = ['missing-input-secret', 'invalid-input-secret', 'bad-request', 'internal-error'];

    public function enabled(): bool
    {
        return (bool) config('cabinet-kit.captcha.enabled', true)
            && $this->siteKey() !== ''
            && $this->secretKey() !== '';
    }

    // Что нужно форме, чтобы показать виджет; null - проверки нет.
    public function clientConfig(): ?array
    {
        if (! $this->enabled()) {
            return null;
        }

        return [
            'provider' => 'turnstile',
            'site_key' => $this->siteKey(),
        ];
    }

    public function ensurePassed(Request $request, string $action): void
    {
        if (! $this->enabled()) {
            return;
        }

        // Боты присылают в поле массив вместо строки - это просто непройденная проверка.
        $token = $request->input('captcha_token');

        if ($this->verify(is_string($token) ? $token : '', $request->ip(), $action)) {
            return;
        }

        throw ValidationException::withMessages([
            'captcha_token' => __('cabinet-kit::auth.captcha_failed'),
        ]);
    }

    public function verify(string $token, ?string $ip, string $action): bool
    {
        // Токен Cloudflare не длиннее 2048 символов: иное не стоит запроса.
        if ($token === '' || strlen($token) > 2048) {
            return false;
        }

        try {
            $response = Http::asForm()
                ->connectTimeout(5)
                ->timeout(10)
                ->post(self::VERIFY_URL, array_filter([
                    'secret' => $this->secretKey(),
                    'response' => $token,
                    'remoteip' => $ip,
                ]));
        } catch (\Throwable $e) {
            // Без ответа Cloudflare регистрация закрыта, а не открыта ботам.
            $this->log()->error('Captcha verification unavailable: '.$e->getMessage());

            return false;
        }

        $result = $response->json();

        if (! is_array($result) || empty($result['success'])) {
            $codes = is_array($result) ? (array) ($result['error-codes'] ?? []) : [];

            if (! $response->successful() || array_intersect($codes, self::SETUP_ERRORS)) {
                $this->log()->error('Captcha verification failed: HTTP '.$response->status().' '.implode(', ', $codes));
            }

            return false;
        }

        // Тестовые ключи действие не передают; токен боевого виджета с другой формы не годится.
        return ! isset($result['action']) || $result['action'] === $action;
    }

    protected function siteKey(): string
    {
        return trim((string) config('cabinet-kit.captcha.site_key', ''));
    }

    protected function secretKey(): string
    {
        return trim((string) config('cabinet-kit.captcha.secret_key', ''));
    }

    protected function log(): LoggerInterface
    {
        $channel = config('cabinet-kit.captcha.log_channel');

        return $channel ? Log::channel($channel) : Log::getFacadeRoot();
    }
}
