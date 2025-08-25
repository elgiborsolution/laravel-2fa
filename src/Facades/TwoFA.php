<?php

namespace ESolution\Laravel2FA\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static array createSelfGenerated(int|string $userId, string $channel, string $destination, ?string $purpose = null)
 * @method static bool validate(int|string $userId, string $code, ?string $purpose = null)
 * @method static array initTotp(int|string $userId, ?string $label = null)
 * @method static bool confirmTotp(int|string $userId, string $code)
 * @method static void disable(int|string $userId)
 */
class TwoFA extends Facade
{
    protected static function getFacadeAccessor()
    {
        return \ESolution\Laravel2FA\Services\TwoFAService::class;
    }
}
