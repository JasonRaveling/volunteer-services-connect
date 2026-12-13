<?php

namespace App\Support\SecurityKeyOptions;

use App\Support\TwoFactor;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Passkeys;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\PublicKeyCredentialRpEntity;

/**
 * The package's defaults are for passwordless sign-in (discoverable credential and
 * user verification required). As a second factor (T-010/T-019) any key works:
 * plain U2F-style keys without a PIN included.
 */
class RegistrationOptions extends GenerateRegistrationOptions
{
    public function authenticatorSelection(): AuthenticatorSelectionCriteria
    {
        return AuthenticatorSelectionCriteria::create(
            authenticatorAttachment: AuthenticatorSelectionCriteria::AUTHENTICATOR_ATTACHMENT_NO_PREFERENCE,
            userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_PREFERRED,
            residentKey: AuthenticatorSelectionCriteria::RESIDENT_KEY_REQUIREMENT_DISCOURAGED,
        );
    }

    /** Show the tool name in the browser's prompt, not the bare domain. */
    protected function relyingParty(): PublicKeyCredentialRpEntity
    {
        return PublicKeyCredentialRpEntity::create(
            name: app(TwoFactor::class)->issuer(),
            id: Passkeys::relyingPartyId(),
        );
    }
}
