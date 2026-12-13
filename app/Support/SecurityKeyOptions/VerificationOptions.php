<?php

namespace App\Support\SecurityKeyOptions;

use Laravel\Passkeys\Actions\GenerateVerificationOptions;
use Laravel\Passkeys\Contracts\PasskeyUser;
use Laravel\Passkeys\Passkeys;
use Webauthn\AuthenticatorSelectionCriteria;
use Webauthn\PublicKeyCredentialRequestOptions;

/**
 * Always for one known user (never username-less), and user verification only
 * "preferred": the password was already checked, the key is the second factor.
 */
class VerificationOptions extends GenerateVerificationOptions
{
    public function __invoke(?PasskeyUser $user = null): PublicKeyCredentialRequestOptions
    {
        if ($user === null) {
            throw new \InvalidArgumentException('Security keys are only checked for a known user.');
        }

        // An empty list would let the browser offer any discoverable passkey for this
        // site (username-less sign-in). Never ask without naming the user's own keys.
        $allowed = $this->allowCredentials($user);
        if ($allowed === []) {
            throw new \InvalidArgumentException('This user has no security keys.');
        }

        return PublicKeyCredentialRequestOptions::create(
            challenge: random_bytes(32),
            rpId: Passkeys::relyingPartyId(),
            allowCredentials: $allowed,
            userVerification: AuthenticatorSelectionCriteria::USER_VERIFICATION_REQUIREMENT_PREFERRED,
            timeout: Passkeys::timeout(),
        );
    }
}
