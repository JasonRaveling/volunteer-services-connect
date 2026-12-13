<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Laragear\WebAuthn\Assertion\Creator\AssertionCreation;
use Laragear\WebAuthn\Assertion\Creator\AssertionCreator;
use Laragear\WebAuthn\Assertion\Validator\AssertionValidation;
use Laragear\WebAuthn\Assertion\Validator\AssertionValidator;
use Laragear\WebAuthn\Attestation\Creator\AttestationCreation;
use Laragear\WebAuthn\Attestation\Creator\AttestationCreator;
use Laragear\WebAuthn\Attestation\Validator\AttestationValidation;
use Laragear\WebAuthn\Attestation\Validator\AttestationValidator;
use Laragear\WebAuthn\Enums\ResidentKey;
use Laragear\WebAuthn\Enums\UserVerification;
use Laragear\WebAuthn\Events\CredentialCreated;
use Laragear\WebAuthn\Exceptions\AssertionException;
use Laragear\WebAuthn\Exceptions\AttestationException;
use Laragear\WebAuthn\JsonTransport;
use Laragear\WebAuthn\Models\WebAuthnCredential;
use Throwable;

/**
 * Security keys and passkeys as a SECOND factor (T-019), on laragear/webauthn's
 * ceremonies. Not passwordless: keys are only checked for a user we already know
 * (password step done, or signed in). Challenges live in the session.
 */
class SecurityKeys
{
    public const NAME_MAX = 50;

    public function __construct(private TwoFactor $twoFactor) {}

    /** Options for navigator.credentials.create(). */
    public function creationOptions(User $user): array
    {
        $this->useToolNameAsRelyingParty();

        $creation = new AttestationCreation(
            $user,
            residentKey: ResidentKey::Discouraged,      // second factor, not a passkey sign-in
            userVerification: UserVerification::Preferred,
        );

        return app(AttestationCreator::class)->send($creation)
            ->then(fn (AttestationCreation $c) => $c->json)->toArray();
    }

    /**
     * Check the browser's attestation and save the key.
     *
     * @throws AttestationException when the response is invalid or for another challenge
     */
    public function register(User $user, array $credential, string $name): WebAuthnCredential
    {
        $saved = app(AttestationValidator::class)
            ->send(new AttestationValidation($user, new JsonTransport($this->only($credential, AttestationValidation::REQUEST_KEYS))))
            ->then(fn (AttestationValidation $v) => $v->credential);

        $saved->forceFill(['alias' => $name])->save();
        CredentialCreated::dispatch($user, $saved);

        return $saved;
    }

    /** Options for navigator.credentials.get(), limited to this user's keys. */
    public function assertionOptions(User $user): array
    {
        $creation = new AssertionCreation($user, userVerification: UserVerification::Preferred);

        $options = app(AssertionCreator::class)->send($creation)
            ->then(fn (AssertionCreation $c) => $c->json)->toArray();

        // The package lists disabled (e.g. cloned) keys too; don't offer them to the browser.
        // (They're refused on verify either way.)
        $enabled = $user->webAuthnCredentials()->whereNull('disabled_at')->pluck('id')->all();
        $options['allowCredentials'] = collect($options['allowCredentials'] ?? [])
            ->filter(fn ($c) => in_array($c['id'], $enabled, true))->values()->all();

        return $options;
    }

    /**
     * Check a key's signature for this user (challenge, origin, owner, counter).
     *
     * @return 'ok'|'invalid'|'unknown'
     */
    public function verify(User $user, array $assertion): string
    {
        // A key that isn't one of this user's (active) keys gets its own message.
        $id = $assertion['id'] ?? null;
        if (! is_string($id) || ! $user->webAuthnCredentials()->whereKey($id)->whereNull('disabled_at')->exists()) {
            return 'unknown';
        }

        try {
            $credential = app(AssertionValidator::class)
                ->send(new AssertionValidation(new JsonTransport($this->only($assertion, AssertionValidation::REQUEST_KEYS)), $user))
                ->then(fn (AssertionValidation $v) => $v->credential);
        } catch (AssertionException $e) {
            Log::info('Security key assertion rejected', ['user_id' => $user->getKey(), 'reason' => $e->getMessage()]);

            return 'invalid';
        } catch (Throwable $e) {
            report($e);

            return 'invalid';
        }

        $credential->forceFill(['last_used_at' => now()])->save();

        return 'ok';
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
        return 'Security key '.($user->webAuthnCredentials()->count() + 1);
    }

    private function useToolNameAsRelyingParty(): void
    {
        config(['webauthn.relying_party.name' => $this->twoFactor->issuer()]);
    }

    /** @param  list<string>  $keys */
    private function only(array $data, array $keys): array
    {
        return array_intersect_key($data, array_flip($keys));
    }
}
