<?php

namespace Tests\Support;

/**
 * A software security key for tests (T-019): an EC P-256 key pair that produces the
 * same JSON the browser module posts, so the real WebAuthn checks (laravel/passkeys on web-auth/webauthn-lib) run.
 * Only what's needed: "none" attestation, ES256, a tiny CBOR encoder.
 */
class VirtualAuthenticator
{
    public string $credentialId;

    public int $counter = 0;

    private \OpenSSLAsymmetricKey $key;

    public function __construct(public string $rpId = 'localhost', public string $origin = 'http://localhost')
    {
        $this->credentialId = random_bytes(32);
        $this->key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    }

    public function id(): string
    {
        return self::b64url($this->credentialId);
    }

    /** navigator.credentials.create() result for the given options. */
    public function create(array $options): array
    {
        $clientData = $this->clientData('webauthn.create', $options['challenge']);
        $ec = openssl_pkey_get_details($this->key)['ec'];
        // OpenSSL drops leading zero bytes; COSE wants exactly 32-byte coordinates.
        $x = str_pad($ec['x'], 32, "\0", STR_PAD_LEFT);
        $y = str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
        $cose = self::cbor([1 => 2, 3 => -7, -1 => 1, -2 => new CborBytes($x), -3 => new CborBytes($y)]);

        $authData = hash('sha256', $this->rpId, true)
            .chr(0x01 | 0x04 | 0x40)              // user present, verified, attested data
            .pack('N', $this->counter)
            .str_repeat("\0", 16)                  // AAGUID
            .pack('n', strlen($this->credentialId)).$this->credentialId
            .$cose;

        $attestation = self::cbor(['fmt' => 'none', 'attStmt' => [], 'authData' => new CborBytes($authData)]);

        return [
            'id' => $this->id(),
            'rawId' => $this->id(),
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => self::b64url($clientData),
                'attestationObject' => self::b64url($attestation),
                'transports' => ['usb'],
            ],
            // As resources/js/security-keys.js sends them.
            'clientExtensionResults' => ['credProps' => ['rk' => false]],
            'authenticatorAttachment' => 'cross-platform',
        ];
    }

    /** navigator.credentials.get() result for the given options. */
    public function get(array $options, ?int $counter = null): array
    {
        $this->counter = $counter ?? $this->counter + 1;
        $clientData = $this->clientData('webauthn.get', $options['challenge']);
        $authData = hash('sha256', $this->rpId, true).chr(0x01 | 0x04).pack('N', $this->counter);
        openssl_sign($authData.hash('sha256', $clientData, true), $signature, $this->key, OPENSSL_ALGO_SHA256);

        return [
            'id' => $this->id(),
            'rawId' => $this->id(),
            'type' => 'public-key',
            'response' => [
                'clientDataJSON' => self::b64url($clientData),
                'authenticatorData' => self::b64url($authData),
                'signature' => self::b64url($signature),
                'userHandle' => null,
            ],
            'clientExtensionResults' => [],
            'authenticatorAttachment' => 'cross-platform',
        ];
    }

    private function clientData(string $type, string $challenge): string
    {
        return json_encode(['type' => $type, 'challenge' => $challenge, 'origin' => $this->origin, 'crossOrigin' => false]);
    }

    public static function b64url(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    private static function cbor(mixed $value): string
    {
        return match (true) {
            $value instanceof CborBytes => self::head(2, strlen($value->bytes)).$value->bytes,
            is_int($value) => $value >= 0 ? self::head(0, $value) : self::head(1, -1 - $value),
            is_string($value) => self::head(3, strlen($value)).$value,
            is_array($value) => self::head(5, count($value)).implode('', array_map(
                fn ($k) => self::cbor($k).self::cbor($value[$k]), array_keys($value),
            )),
        };
    }

    private static function head(int $major, int $length): string
    {
        $m = $major << 5;

        return match (true) {
            $length < 24 => chr($m | $length),
            $length < 256 => chr($m | 24).chr($length),
            $length < 65536 => chr($m | 25).pack('n', $length),
            default => chr($m | 26).pack('N', $length),
        };
    }
}
