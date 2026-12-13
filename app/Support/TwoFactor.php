<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;

/**
 * Authenticator-app (TOTP, RFC 6238) and recovery-code logic for two-factor
 * sign-in (T-010 plan, task A). Time comes from now(), so tests can travel.
 */
class TwoFactor
{
    public const PERIOD = 30;

    /** Accept the previous and next code as well, for clock drift. */
    public const WINDOW = 1;

    public const RECOVERY_CODE_COUNT = 10;

    /** No lookalikes (0/O, 1/I/L), so codes are easy to read and type. Shown lowercase. */
    private const RECOVERY_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(private Google2FA $google2fa = new Google2FA) {}

    // --- Setup ---

    /** The name shown in authenticator apps (the configurable tool name). */
    public function issuer(): string
    {
        return (string) rescue(
            fn () => Setting::get('tool_name', config('ivs.default_settings.tool_name')),
            config('ivs.default_settings.tool_name'),
            report: false,
        );
    }

    /** Start (or resume) setup: an unconfirmed secret stored on the user. */
    public function pendingSecret(User $user): string
    {
        if ($user->two_factor_secret === null || $user->two_factor_confirmed_at !== null) {
            $user->forceFill([
                'two_factor_secret' => $this->google2fa->generateSecretKey(32),
                'two_factor_confirmed_at' => null,
                'two_factor_last_used_step' => null,
            ])->save();
        }

        return $user->two_factor_secret;
    }

    public function cancelSetup(User $user): void
    {
        if ($user->two_factor_confirmed_at === null) {
            $user->forceFill(['two_factor_secret' => null])->save();
        }
    }

    public function otpauthUrl(User $user, string $secret): string
    {
        return $this->google2fa->getQRCodeUrl($this->issuer(), $user->email, $secret);
    }

    public function qrCodeSvg(User $user, string $secret): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(200, 4), new SvgImageBackEnd));

        return $writer->writeString($this->otpauthUrl($user, $secret));
    }

    /** "ABCD EFGH …" for reading and typing; apps accept it with or without spaces. */
    public static function groupKey(string $secret): string
    {
        return trim(chunk_split($secret, 4, ' '));
    }

    // --- Codes ---

    /**
     * Check a 6-digit code and burn its time step, so it can't be used again.
     *
     * @return 'ok'|'invalid'|'reused'
     */
    public function verifyCode(User $user, string $code): string
    {
        $code = self::digitsOnly($code);
        $step = $this->matchingStep((string) $user->two_factor_secret, $code);

        if ($step === null) {
            return 'invalid';
        }

        // Atomic compare-and-set: only one request can claim this step.
        $claimed = User::whereKey($user->getKey())
            ->where(fn ($query) => $query->whereNull('two_factor_last_used_step')
                ->orWhere('two_factor_last_used_step', '<', $step))
            ->update(['two_factor_last_used_step' => $step]);

        if ($claimed === 0) {
            return 'reused';
        }

        $user->two_factor_last_used_step = $step;

        return 'ok';
    }

    /** The time step whose code matches, within the window, or null. */
    public function matchingStep(string $secret, string $code): ?int
    {
        if ($secret === '' || ! preg_match('/^\d{6}$/', $code)) {
            return null;
        }

        $current = $this->currentStep();

        for ($offset = -self::WINDOW; $offset <= self::WINDOW; $offset++) {
            if (hash_equals($this->google2fa->oathTotp($secret, $current + $offset), $code)) {
                return $current + $offset;
            }
        }

        return null;
    }

    public function currentStep(): int
    {
        return intdiv(now()->getTimestamp(), self::PERIOD);
    }

    /** The code an app would show right now (used by tests and the seeder-free demo). */
    public function codeAt(string $secret, ?int $step = null): string
    {
        return $this->google2fa->oathTotp($secret, $step ?? $this->currentStep());
    }

    public static function digitsOnly(string $code): string
    {
        return preg_replace('/[\s\-]+/', '', $code) ?? '';
    }

    // --- Turning on and off ---

    /**
     * Confirm the app. Returns fresh recovery codes (shown once) when this turned
     * two-factor sign-in on; none if the user already had codes (e.g. from a key).
     *
     * @return list<string>
     */
    public function confirm(User $user, int $step): array
    {
        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_last_used_step' => $step,
        ])->save();

        return $user->recoveryCodes()->exists() ? [] : $this->regenerateRecoveryCodes($user);
    }

    /** Remove only the authenticator app (the user still has a security key). */
    public function removeAuthenticatorApp(User $user): void
    {
        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_used_step' => null,
        ])->save();
    }

    /** Remove every method: app secret, security keys and recovery codes. */
    public function disable(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->recoveryCodes()->delete();
            $user->webAuthnCredentials()->delete();
            $user->forceFill([
                'two_factor_secret' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_last_used_step' => null,
            ])->save();
        });
    }

    // --- Recovery codes ---

    /** @return list<string> plain codes (xxxxx-xxxxx), for showing once */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = [];
        while (count($codes) < self::RECOVERY_CODE_COUNT) {
            $codes[$this->generateRecoveryCode()] = true;
        }
        $codes = array_keys($codes);

        DB::transaction(function () use ($user, $codes) {
            $user->recoveryCodes()->delete();
            $user->recoveryCodes()->createMany(array_map(
                fn (string $code) => ['code_hash' => self::hashRecoveryCode($code)],
                $codes,
            ));
        });

        return $codes;
    }

    /** Use a recovery code once. Accepts any case, with or without the dash. */
    public function useRecoveryCode(User $user, string $code): bool
    {
        $normalised = self::normaliseRecoveryCode($code);

        if (strlen($normalised) !== 10) {
            return false;
        }

        return $user->recoveryCodes()
            ->where('code_hash', hash('sha256', $normalised))
            ->whereNull('used_at')
            ->update(['used_at' => now()]) === 1;
    }

    public static function normaliseRecoveryCode(string $code): string
    {
        // Codes made before T-018's fix may contain "l"; accept a "1" typed for it.
        return strtr(strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? ''), '1', 'L');
    }

    public static function hashRecoveryCode(string $code): string
    {
        return hash('sha256', self::normaliseRecoveryCode($code));
    }

    private function generateRecoveryCode(): string
    {
        $chars = '';
        for ($i = 0; $i < 10; $i++) {
            $chars .= self::RECOVERY_ALPHABET[random_int(0, strlen(self::RECOVERY_ALPHABET) - 1)];
        }

        return strtolower(substr($chars, 0, 5).'-'.substr($chars, 5));
    }

    // --- Display helpers ---

    /** s***@example.com: confirms the account without showing the whole address. */
    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'***@'.$domain;
    }
}
