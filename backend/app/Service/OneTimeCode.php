<?php

namespace App\Service;

use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * 6-digit codes sent by e-mail (portal login, password recovery). Only the hash is kept, in the cache; a code
 * works once, for TTL_MINUTES, and dies after MAX_ATTEMPTS wrong tries. A new code replaces the previous one.
 */
final class OneTimeCode
{
    public const TTL_MINUTES = 10;

    private const MAX_ATTEMPTS = 5;

    public static function issue(string $key): string
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = now()->addMinutes(self::TTL_MINUTES);

        // Scalars only: Redis won't unserialize objects.
        Cache::put($key, ['hash' => hash('sha256', $code), 'attempts' => 0, 'expires_at' => $expiresAt->getTimestamp()], $expiresAt);

        return $code;
    }

    public static function forget(string $key): void
    {
        Cache::forget($key);
    }

    /**
     * Consumes the code when it matches.
     *
     * @throws ValidationException (field `code`) missing, expired, wrong or out of attempts
     */
    public static function consume(string $key, string $code): void
    {
        $stored = Cache::get($key);
        $invalid = ['code' => ['Código inválido ou expirado. Confira ou peça um novo.']];

        if (!$stored) {
            throw ValidationException::withMessages($invalid);
        }

        if (!hash_equals($stored['hash'], hash('sha256', trim($code)))) {
            if (++$stored['attempts'] >= self::MAX_ATTEMPTS) {
                Cache::forget($key);
                throw ValidationException::withMessages(['code' => ['Muitas tentativas erradas. Peça um novo código.']]);
            }
            Cache::put($key, $stored, max($stored['expires_at'] - now()->getTimestamp(), 1));
            throw ValidationException::withMessages($invalid);
        }

        Cache::forget($key);
    }
}
