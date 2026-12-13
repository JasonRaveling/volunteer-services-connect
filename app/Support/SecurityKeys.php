<?php

namespace App\Support;

use App\Models\User;
use App\Support\SecurityKeyOptions\RegistrationOptions;
use App\Support\SecurityKeyOptions\VerificationOptions;
use Illuminate\Support\Facades\Log;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Actions\VerifyPasskey;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;
use Laravel\Passkeys\Support\WebAuthn;
use RuntimeException;
use Throwable;
use Webauthn\PublicKeyCredential;
use Webauthn\PublicKeyCredentialCreationOptions;
use Webauthn\PublicKeyCredentialRequestOptions;

/**
 * Security keys and passkeys as a SECOND factor (T-019), on laravel/passkeys'
 * actions (T-026, D-007). Not passwordless: keys are only checked for a user we
 * already know (password step done, or signed in), and the package's routes are off.
 * Each ceremony's options are kept in the session and used once.
 */
class SecurityKeys
{
    public const NAME_MAX = 50;

    private const CREATION_KEY = 'security_keys.creation';

    private const ASSERTION_KEY = 'security_keys.assertion';

    /** Options for navigator.credentials.create(). */
    public function creationOptions(User $user): array
    {
        $options = app(RegistrationOptions::class)($user);
        $this->remember(self::CREATION_KEY, $options);

        return WebAuthn::toBrowserArray($options);
    }

    /**
     * Check the browser's attestation and save the key.
     *
     * @throws Throwable when the response is invalid, a duplicate or for another challenge
     */
    public function register(User $user, array $credential, string $name): Passkey
    {
        $options = $this->recall(self::CREATION_KEY, PublicKeyCredentialCreationOptions::class)
            ?? throw new RuntimeException('No security key registration in progress (or it timed out).');

        return app(StorePasskey::class)($user, $name, $this->credential($credential), $options);
    }

    /** Options for navigator.credentials.get(), limited to this user's keys. */
    public function assertionOptions(User $user): array
    {
        $options = app(VerificationOptions::class)($user);
        $this->remember(self::ASSERTION_KEY, $options);

        return WebAuthn::toBrowserArray($options);
    }

    /**
     * Check a key's signature for this user (challenge, origin, owner, counter).
     *
     * @return 'ok'|'invalid'|'unknown'
     */
    public function verify(User $user, array $assertion): string
    {
        // Use up the challenge first, whatever happens next (T-035): every attempt,
        // including one with someone else's key, needs fresh options.
        $options = $this->recall(self::ASSERTION_KEY, PublicKeyCredentialRequestOptions::class);

        // A key that isn't one of this user's keys gets its own message.
        $id = $assertion['rawId'] ?? $assertion['id'] ?? null;
        if (! is_string($id) || ! $user->passkeys()->where('credential_id', $id)->exists()) {
            return 'unknown';
        }

        if ($options === null) {
            return 'invalid';
        }

        try {
            // Also enforces ownership and sets last_used_at.
            app(VerifyPasskey::class)($this->credential($assertion), $options, $user);
        } catch (Throwable $e) {
            Log::info('Security key assertion rejected', ['user_id' => $user->getKey(), 'reason' => $e->getMessage()]);

            return 'invalid';
        }

        return 'ok';
    }

    /** The credential with this browser id, if anyone has registered it. */
    public static function exists(string $credentialId): bool
    {
        return Passkeys::passkeyModel()::where('credential_id', $credentialId)->exists();
    }

    /** Decode the JSON a form posted (the JS module puts the credential in a hidden field). */
    public static function decode(?string $json): ?array
    {
        if (! is_string($json) || $json === '' || strlen($json) > 20000) {
            return null;
        }

        $data = json_decode($json, true);

        return is_array($data) ? $data : null;
    }

    public static function defaultName(User $user): string
    {
        return 'Security key '.($user->passkeys()->count() + 1);
    }

    private function credential(array $data): PublicKeyCredential
    {
        $allowed = array_intersect_key($data, array_flip(['id', 'rawId', 'type', 'response', 'clientExtensionResults', 'authenticatorAttachment']));
        // json_decode(…, true) turns {} into [], which would re-encode as a list.
        if (empty($allowed['clientExtensionResults'])) {
            unset($allowed['clientExtensionResults']);
        }
        if (empty($allowed['authenticatorAttachment'])) {
            unset($allowed['authenticatorAttachment']);
        }

        return WebAuthn::fromJson(json_encode($allowed, JSON_THROW_ON_ERROR), PublicKeyCredential::class);
    }

    private function remember(string $key, object $options): void
    {
        session()->put($key, ['options' => WebAuthn::toJson($options), 'at' => now()->timestamp]);
    }

    /**
     * The stored options, once (pulled, so a challenge can't be replayed), and only
     * within the ceremony timeout plus a little slack.
     *
     * @template T of object
     *
     * @param  class-string<T>  $class
     * @return T|null
     */
    private function recall(string $key, string $class): ?object
    {
        $stored = session()->pull($key);
        if (! is_array($stored) || ! is_string($stored['options'] ?? null)) {
            return null;
        }

        if (now()->timestamp - (int) ($stored['at'] ?? 0) > intdiv(Passkeys::timeout(), 1000) + 60) {
            return null;
        }

        return WebAuthn::fromJson($stored['options'], $class);
    }
}
