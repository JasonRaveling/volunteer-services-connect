<?php

namespace Tests\Support;

use App\Support\TwoFactor;
use PragmaRX\Google2FA\Google2FA;

/** The code an authenticator app would show (RFC 6238, as App\Support\TwoFactor checks it). */
final class Totp
{
    /** @param  int|null  $step  time step (TwoFactor::currentStep()); default: now */
    public static function code(string $secret, ?int $step = null): string
    {
        return (new Google2FA)->oathTotp($secret, $step ?? app(TwoFactor::class)->currentStep());
    }
}
