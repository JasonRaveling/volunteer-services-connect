<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Notifications\SignInSecurityChanged;
use App\Support\SecurityKeyOptions\VerificationOptions;
use App\Support\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Laravel\Passkeys\Passkey;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\Totp;
use Tests\Support\VirtualAuthenticator;
use Tests\TestCase;

/**
 * T-019: security keys and passkeys as a second factor. Uses a software authenticator
 * (tests/Support/VirtualAuthenticator) so laravel/passkeys' real checks run.
 */
class SecurityKeyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-12 10:00:15'));
        config(['app.url' => 'http://localhost', 'passkeys.relying_party_id' => 'localhost', 'passkeys.allowed_origins' => ['http://localhost']]);
        Notification::fake();
    }

    /** Signed in with a fresh password confirmation (key pages sit behind password.confirm). */
    private function signedIn(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth.password_confirmed_at' => now()->timestamp]);
    }

    private function addKey(User $user, VirtualAuthenticator $key, string $name = 'Blue YubiKey')
    {
        $options = $this->signedIn($user)->postJson(route('profile.two-factor.keys.options'))->assertOk()->json();

        return $this->post(route('profile.two-factor.keys.store'), [
            'name' => $name,
            'credential' => json_encode($key->create($options)),
        ]);
    }

    private function userWithKey(string $name = 'Blue YubiKey'): array
    {
        $user = User::factory()->create();
        $key = new VirtualAuthenticator;
        $this->addKey($user, $key, $name)->assertRedirect();
        auth()->logout();
        $this->flushSession();

        return [$user->fresh(), $key];
    }

    /** The key's database id (used in the rename/remove URLs). */
    private function rowId(VirtualAuthenticator $key): int
    {
        return Passkey::where('credential_id', $key->id())->value('id');
    }

    private function startChallenge(User $user): void
    {
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.challenge'));
    }

    // --- Adding keys ---

    public function test_the_add_key_page_has_a_labelled_name_field_and_a_status_region(): void
    {
        $user = User::factory()->create();

        $this->signedIn($user)->get(route('profile.two-factor.keys.create'))->assertOk()
            ->assertSee('<label for="name" class="', false)
            ->assertSee('>Name for this key</label>', false)
            ->assertSee('aria-describedby="name-help"', false)
            ->assertSee('So you can tell your keys apart, for example &#039;Blue YubiKey&#039; or &#039;Work laptop&#039;.', false)
            ->assertSee('data-webauthn="register"', false)
            ->assertSee('data-msg-waiting="Waiting for your security key. Insert it and touch it, or follow your browser&#039;s instructions."', false)
            ->assertSee('data-msg-duplicate="This key is already added to your account."', false)
            ->assertSee('data-msg-unsupported=', false)
            ->assertSee('data-msg-insecure="Security keys only work over a secure (https) connection."', false)
            ->assertSee('<div id="key-status" role="status"', false)
            ->assertSee('aria-describedby="key-status"', false)
            ->assertSee('<div data-webauthn-needs-support>', false)
            ->assertDontSee('onclick', false);
    }

    public function test_key_buttons_carry_the_allowed_origins_and_the_address_messages(): void
    {
        // T-077: the script compares these with the page's origin before starting a ceremony.
        config(['passkeys.allowed_origins' => ['http://localhost:8000', 'https://desk.example.org']]);
        $user = User::factory()->create();

        $this->signedIn($user)->get(route('profile.two-factor.keys.create'))->assertOk()
            ->assertSee('data-allowed-origins="[&quot;http://localhost:8000&quot;,&quot;https://desk.example.org&quot;]"', false)
            ->assertSee('<template id="key-status-wrong-origin">Security keys don&#039;t work at this address. Go to <a href="#" class="', false)
            ->assertSee('[overflow-wrap:anywhere]" data-webauthn-origin-link="data-webauthn-origin-link"></a> and try there (you may need to sign in again).</template>', false)
            ->assertDontSee('data-msg-wrong-origin', false)
            ->assertSee('data-msg-misconfigured="Security keys can&#039;t be used at this address because the site&#039;s address settings don&#039;t match it.', false)
            // T-091: same host, other scheme or port; the script fills in the placeholders.
            ->assertSee('data-msg-wrong-scheme="Security keys can&#039;t be used here because the site&#039;s address setting doesn&#039;t match this page: it&#039;s set to :configured, but this page is :current (:current_scheme instead of :configured_scheme). Ask an administrator to set APP_URL to :current."', false)
            ->assertSee('data-msg-wrong-port="Security keys can&#039;t be used here because the site&#039;s address setting doesn&#039;t match this page: it&#039;s set to :configured, but this page is :current (port :current_port instead of :configured_port). Ask an administrator to set APP_URL to :current."', false)
            ->assertSee('<div id="key-status" role="status" class="mt-2 text-sm [overflow-wrap:anywhere]">', false);
    }

    public function test_the_chooser_has_a_hidden_note_for_an_address_that_cannot_use_keys(): void
    {
        // T-077 follow-up: security-keys.js shows it (and keeps the key option hidden) when the
        // page's origin isn't one the server accepts keys from.
        config(['passkeys.allowed_origins' => ['http://localhost:8000']]);
        $user = User::factory()->create();

        $html = $this->signedIn($user)->get(route('profile.two-factor.start'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/<p class="[^"]*" data-webauthn-wrong-origin-note data-allowed-origins="\[&quot;http:\/\/localhost:8000&quot;\]"\s+data-msg-wrong-scheme="[^"]*\(:current_scheme instead of :configured_scheme\)[^"]*"\s+data-msg-wrong-port="[^"]*\(port :current_port instead of :configured_port\)[^"]*"\s+hidden>\s*Security keys and passkeys aren\'t offered at this address\. To use one, go to <a href="http:\/\/localhost:8000\/profile\/two-factor" class="[^"]*\[overflow-wrap:anywhere\]">http:\/\/localhost:8000\/profile\/two-factor<\/a> \(you may need to sign in again\)\./', $html);

        config(['passkeys.allowed_origins' => []]);
        $this->get(route('profile.two-factor.start'))->assertOk()->assertDontSee('data-webauthn-wrong-origin-note', false);
    }

    public function test_the_key_pages_need_a_recent_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('profile.two-factor.keys.create'))->assertRedirect(route('password.confirm'));
        $this->postJson(route('profile.two-factor.keys.options'))->assertStatus(423);
    }

    public function test_creation_options_use_the_app_url_host_as_rp_id_and_exclude_existing_keys(): void
    {
        [$user, $key] = $this->userWithKey();

        $options = $this->signedIn($user)->postJson(route('profile.two-factor.keys.options'))->assertOk()->json();

        $this->assertSame('localhost', $options['rp']['id'] ?? parse_url(config('app.url'), PHP_URL_HOST));
        $this->assertSame(300000, $options['timeout']);
        $this->assertSame([$key->id()], array_column($options['excludeCredentials'], 'id'));
        $this->assertSame('discouraged', $options['authenticatorSelection']['residentKey']);
    }

    public function test_the_first_key_turns_two_factor_on_and_shows_recovery_codes(): void
    {
        $user = User::factory()->create();

        $this->addKey($user, new VirtualAuthenticator)
            ->assertRedirect(route('profile.two-factor.recovery-codes'))
            ->assertSessionHas('status', 'Two-factor sign-in is on.');

        $user->refresh();
        $this->assertTrue($user->hasTwoFactorEnabled());
        $this->assertFalse($user->hasAuthenticatorApp());
        $this->assertSame(TwoFactor::RECOVERY_CODE_COUNT, $user->unusedRecoveryCodeCount());
        $this->assertSame('Blue YubiKey', $user->passkeys()->first()->name);
        Notification::assertSentToTimes($user, SignInSecurityChanged::class, 1);
        $this->assertSame($user->id, Activity::where('description', 'added security key "Blue YubiKey"')->first()->subject_id);
    }

    public function test_a_second_key_keeps_the_codes_and_sends_key_added(): void
    {
        [$user] = $this->userWithKey();
        $codesBefore = $user->recoveryCodes()->pluck('code_hash')->all();

        $this->addKey($user, new VirtualAuthenticator, '')
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status', "Security key 'Security key 2' added.");

        $this->assertSame($codesBefore, $user->recoveryCodes()->pluck('code_hash')->all());
        Notification::assertSentTo($user, SignInSecurityChanged::class, fn ($n) => $n->event === 'key_added');
    }

    public function test_adding_the_same_key_twice_is_refused(): void
    {
        [$user, $key] = $this->userWithKey();

        $this->addKey($user, $key)->assertSessionHasErrors(['credential' => 'This key is already added to your account.']);
        $this->assertSame(1, $user->passkeys()->count());
    }

    public function test_a_bad_or_stale_attestation_is_refused_with_the_saving_copy(): void
    {
        $user = User::factory()->create();
        $key = new VirtualAuthenticator;

        $this->signedIn($user)->postJson(route('profile.two-factor.keys.options'));
        $forged = $key->create(['challenge' => VirtualAuthenticator::b64url(random_bytes(16))]);

        $this->post(route('profile.two-factor.keys.store'), ['name' => 'X', 'credential' => json_encode($forged)])
            ->assertSessionHasErrors(['credential' => 'Something went wrong saving the key. Try again.']);
        $this->post(route('profile.two-factor.keys.store'), ['name' => 'X', 'credential' => 'not json'])
            ->assertSessionHasErrors(['credential' => 'Something went wrong saving the key. Try again.']);
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_a_post_without_the_key_step_gets_a_clear_message_not_a_failure(): void
    {
        // T-061: Enter in "Name for this key" used to post an empty credential.
        $user = User::factory()->create();

        foreach (['', '   '] as $credential) {
            $this->signedIn($user)->from(route('profile.two-factor.keys.create'))
                ->post(route('profile.two-factor.keys.store'), ['name' => 'Blue key', 'credential' => $credential])
                ->assertRedirect(route('profile.two-factor.keys.create'))
                ->assertSessionHasErrors(['credential' => "Use the Add key button and follow your browser's steps to add your key."])
                ->assertSessionHasInput('name', 'Blue key');
        }
        $this->signedIn($user)->post(route('profile.two-factor.keys.store'), ['name' => 'Blue key'])
            ->assertSessionHasErrors(['credential' => "Use the Add key button and follow your browser's steps to add your key."]);
        $this->assertSame(0, $user->passkeys()->count());
    }

    public function test_the_wrong_origin_is_refused(): void
    {
        $user = User::factory()->create();
        $key = new VirtualAuthenticator('localhost', 'https://evil.example');

        $this->addKey($user, $key)->assertSessionHasErrors('credential');
        $this->assertSame(0, $user->passkeys()->count());
    }

    public function test_key_names_are_limited_to_50_characters(): void
    {
        $user = User::factory()->create();

        $this->addKey($user, new VirtualAuthenticator, str_repeat('a', 51))
            ->assertSessionHasErrors(['name' => 'Use 50 characters or fewer.']);
    }

    // --- Set-up chooser (T-038) ---

    public function test_the_chooser_offers_the_app_and_a_security_key(): void
    {
        $user = User::factory()->create(['is_admin' => true]);

        $this->actingAs($user)->get(route('profile.two-factor.start'))->assertOk()
            ->assertSee('>Set up two-factor sign-in</h1>', false)
            ->assertSee('aria-label="Ways to set up two-factor sign-in"', false)
            ->assertSee('<a href="'.route('profile.two-factor.setup').'" class="', false)
            ->assertSee('>Use an authenticator app</a>', false)
            ->assertSee('<a href="'.route('profile.two-factor.keys.create').'" class="', false)
            ->assertSee('>Use a security key or passkey</a>', false)
            // The key choice is hidden until the script confirms keys can work here, and a
            // line explains its absence until then (T-042).
            ->assertSee('data-webauthn-option hidden>', false)
            ->assertSee('data-webauthn-unavailable>', false)
            ->assertSee('Back to profile');
    }

    public function test_the_chooser_redirects_once_two_factor_is_on(): void
    {
        [$user] = $this->userWithKey();

        $this->actingAs($user)->get(route('profile.two-factor.start'))->assertRedirect(route('profile.edit'));
    }

    public function test_forced_setup_can_be_finished_with_a_security_key(): void
    {
        config(['ivs.two_factor.required' => 'admins']);
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->get(route('dashboard'))->assertRedirect(route('profile.two-factor.start'));
        $this->get(route('profile.two-factor.start'))->assertOk()->assertDontSee('Back to profile');
        // Pages outside setup stay closed...
        $this->get(route('volunteers.index'))->assertRedirect(route('profile.two-factor.start'));

        // ...but the key path is open all the way: password, add page, options, store, codes.
        $this->get(route('profile.two-factor.keys.create'))->assertRedirect(route('password.confirm'));
        $this->post('/password/confirm', ['password' => 'password'])->assertRedirect(route('profile.two-factor.keys.create'));
        $this->get(route('profile.two-factor.keys.create'))->assertOk()
            ->assertSee('Two-factor sign-in is required for your account.');
        $options = $this->postJson(route('profile.two-factor.keys.options'))->assertOk()->json();
        $this->post(route('profile.two-factor.keys.store'), ['name' => 'Desk key', 'credential' => json_encode((new VirtualAuthenticator)->create($options))])
            ->assertRedirect(route('profile.two-factor.recovery-codes'));
        $this->get(route('profile.two-factor.recovery-codes'))->assertOk();

        $this->get(route('volunteers.index'))->assertOk();
    }

    // --- Signing in with a key ---

    public function test_a_keys_only_user_gets_the_key_state_with_one_auto_prompt(): void
    {
        [$user] = $this->userWithKey();
        $this->startChallenge($user);

        // T-116 overrides T-011's "no automatic prompt": the key step starts once on arrival.
        $this->get(route('two-factor.challenge'))->assertOk()
            ->assertSee('Your browser will ask for your security key or passkey. If nothing appears, select Use security key.')
            ->assertSee('data-webauthn-autostart="once"', false)
            ->assertSee('data-webauthn="assert"', false)
            ->assertSee('Use security key')
            ->assertSee('autofocus', false)
            ->assertSee('aria-describedby="key-status"', false)
            ->assertSee('the key isn&#039;t registered to your account', false)
            ->assertSee('Use a recovery code')
            ->assertDontSee('Use your authenticator app')
            ->assertDontSee('name="code"', false);
    }

    public function test_signing_in_with_a_key_works_and_records_last_used(): void
    {
        [$user, $key] = $this->userWithKey();
        $this->startChallenge($user);

        $options = $this->postJson(route('two-factor.key-options'))->assertOk()->json();
        $this->assertSame([$key->id()], array_column($options['allowCredentials'], 'id'));

        $this->post(route('two-factor.verify'), ['method' => 'key', 'credential' => json_encode($key->get($options))])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNotNull(Passkey::first()->last_used_at);
    }

    public function test_key_options_need_a_pending_sign_in(): void
    {
        $this->postJson(route('two-factor.key-options'))->assertStatus(409);
    }

    public function test_assertion_options_are_never_username_less(): void
    {
        // Without keys there's nothing to ask for: an empty allow-list would let the
        // browser offer any passkey for the site.
        $this->actingAs(User::factory()->create())
            ->postJson(route('profile.two-factor.keys.assertion-options'))->assertNotFound();

        $this->expectException(\InvalidArgumentException::class);
        app(VerificationOptions::class)(User::factory()->create());
    }

    public function test_the_package_passkey_login_routes_are_not_registered(): void
    {
        foreach (['passkey.login-options', 'passkey.login', 'passkey.confirm', 'passkey.store', 'passkey.destroy'] as $name) {
            $this->assertFalse(Route::has($name), $name);
        }
        $this->post('/passkeys/login')->assertNotFound();
        $this->get('/passkeys/login/options')->assertNotFound();
    }

    public function test_a_bad_signature_fails_with_the_copy_and_counts_towards_the_limit(): void
    {
        [$user, $key] = $this->userWithKey();
        $this->startChallenge($user);

        $options = $this->postJson(route('two-factor.key-options'))->json();
        $assertion = $key->get($options);
        $assertion['response']['signature'] = VirtualAuthenticator::b64url(random_bytes(70));

        $this->post(route('two-factor.verify'), ['method' => 'key', 'credential' => json_encode($assertion)])
            ->assertRedirect(route('two-factor.challenge', ['method' => 'key']))
            ->assertSessionHasErrors(['credential' => "That security key didn't work. Try again, or choose another way below."]);
        $this->assertGuest();
    }

    public function test_another_users_key_is_not_accepted(): void
    {
        [$alice] = $this->userWithKey();
        [, $bobKey] = $this->userWithKey('Bob key');
        $this->startChallenge($alice);

        $options = $this->postJson(route('two-factor.key-options'))->json();

        $this->post(route('two-factor.verify'), ['method' => 'key', 'credential' => json_encode($bobKey->get($options))])
            ->assertSessionHasErrors(['credential' => "This key isn't registered to your account. Try another key or choose another way below."]);
        $this->assertGuest();
    }

    public function test_a_key_removed_from_the_account_is_not_offered_or_accepted(): void
    {
        [$user, $key] = $this->userWithKey();
        $second = new VirtualAuthenticator;
        $this->addKey($user, $second, 'Spare');
        auth()->logout();
        Passkey::where('credential_id', $key->id())->delete();
        $this->startChallenge($user);

        $options = $this->postJson(route('two-factor.key-options'))->json();
        $this->assertSame([$second->id()], array_column($options['allowCredentials'], 'id'));

        $this->post(route('two-factor.verify'), ['method' => 'key', 'credential' => json_encode($key->get($options))])
            ->assertSessionHasErrors(['credential' => "This key isn't registered to your account. Try another key or choose another way below."]);
        $this->assertGuest();
    }

    public function test_a_wrong_user_assertion_uses_up_the_challenge(): void
    {
        [$alice, $aliceKey] = $this->userWithKey();
        [, $bobKey] = $this->userWithKey('Bob key');
        $this->startChallenge($alice);
        $options = $this->postJson(route('two-factor.key-options'))->json();

        // Someone else's key against Alice's challenge...
        $this->post(route('two-factor.verify'), ['method' => 'key', 'credential' => json_encode($bobKey->get($options))])
            ->assertSessionHasErrors(['credential' => "This key isn't registered to your account. Try another key or choose another way below."]);
        // ...means even Alice's genuine response to that same challenge is refused.
        $this->post(route('two-factor.verify'), ['method' => 'key', 'credential' => json_encode($aliceKey->get($options))])
            ->assertSessionHasErrors(['credential' => "That security key didn't work. Try again, or choose another way below."]);
        $this->assertGuest();

        // A fresh challenge works.
        $options = $this->postJson(route('two-factor.key-options'))->json();
        $this->post(route('two-factor.verify'), ['method' => 'key', 'credential' => json_encode($aliceKey->get($options))])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($alice);
    }

    public function test_a_challenge_can_only_be_used_once(): void
    {
        [$user, $key] = $this->userWithKey();
        $this->startChallenge($user);
        $options = $this->postJson(route('two-factor.key-options'))->json();
        $assertion = $key->get($options);

        // The first try fails on purpose (bad signature) and uses up the challenge...
        $bad = $assertion;
        $bad['response']['signature'] = VirtualAuthenticator::b64url(random_bytes(70));
        $this->post(route('two-factor.verify'), ['method' => 'key', 'credential' => json_encode($bad)]);
        // ...so even the genuine response to the same challenge is refused.
        $this->post(route('two-factor.verify'), ['method' => 'key', 'credential' => json_encode($assertion)])
            ->assertSessionHasErrors('credential');
        $this->assertGuest();
    }

    public function test_a_counter_going_backwards_is_refused(): void
    {
        [$user, $key] = $this->userWithKey();
        $this->startChallenge($user);
        $options = $this->postJson(route('two-factor.key-options'))->json();
        $this->post(route('two-factor.verify'), ['method' => 'key', 'credential' => json_encode($key->get($options, 10))]);
        $this->assertAuthenticatedAs($user);
        auth()->logout();

        $this->startChallenge($user);
        $options = $this->postJson(route('two-factor.key-options'))->json();
        $this->post(route('two-factor.verify'), ['method' => 'key', 'credential' => json_encode($key->get($options, 5))])
            ->assertSessionHasErrors('credential');

        $this->assertGuest();
    }

    public function test_a_user_with_both_methods_defaults_to_the_app_and_can_switch(): void
    {
        [$user] = $this->userWithKey();
        app(TwoFactor::class)->pendingSecret($user);
        app(TwoFactor::class)->confirm($user, app(TwoFactor::class)->currentStep() - 5);
        $this->startChallenge($user);

        $this->get(route('two-factor.challenge'))
            ->assertSee('name="code"', false)
            ->assertSee('Use a security key');
        $this->get(route('two-factor.challenge', ['method' => 'key']))
            ->assertSee('data-webauthn="assert"', false)
            ->assertSee('Use your authenticator app');
    }

    // --- Rename and remove ---

    public function test_the_profile_lists_keys_with_unique_names_for_each_action(): void
    {
        [$user] = $this->userWithKey();
        $this->addKey($user, new VirtualAuthenticator, 'Work laptop');

        $this->signedIn($user)->get(route('profile.edit'))->assertOk()
            ->assertSee('bg-green-50', false)
            ->assertSee('<svg class="icon icon-on size-3"', false)
            ->assertSee('aria-label="Rename Blue YubiKey"', false)
            ->assertSee('aria-label="Remove Blue YubiKey"', false)
            ->assertSee('aria-label="Rename Work laptop"', false)
            ->assertSee('aria-label="Remove Work laptop"', false)
            ->assertSee('Last used never')
            ->assertSee('Add a security key');
    }

    public function test_renaming_a_key(): void
    {
        [$user, $key] = $this->userWithKey();

        $this->signedIn($user)->get(route('profile.two-factor.keys.edit', $this->rowId($key)))->assertOk()
            ->assertSee('value="Blue YubiKey"', false);
        $this->patch(route('profile.two-factor.keys.update', $this->rowId($key)), ['name' => ''])
            ->assertSessionHasErrors(['name' => 'Enter a name for this key.']);
        $this->get(route('profile.two-factor.keys.edit', $this->rowId($key)))->assertDontSee(' required', false);
        $this->patch(route('profile.two-factor.keys.update', $this->rowId($key)), ['name' => 'Keyring'])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHas('status', "Security key renamed to 'Keyring'.");
        $this->assertNotNull(Activity::where('description', 'renamed security key "Blue YubiKey" to "Keyring"')
            ->where('subject_id', $user->id)->first());
        $this->assertSame('Keyring', Passkey::first()->name);
    }

    public function test_another_users_key_is_404_for_rename_and_remove(): void
    {
        [, $key] = $this->userWithKey();
        $mallory = User::factory()->create();

        $this->signedIn($mallory)->get(route('profile.two-factor.keys.edit', $this->rowId($key)))->assertNotFound();
        $this->patch(route('profile.two-factor.keys.update', $this->rowId($key)), ['name' => 'Mine'])->assertNotFound();
        $this->delete(route('profile.two-factor.keys.destroy', $this->rowId($key)))->assertNotFound();
        $this->assertSame('Blue YubiKey', Passkey::first()->name);
    }

    public function test_removing_one_of_two_keys_keeps_two_factor_on(): void
    {
        [$user, $key] = $this->userWithKey();
        $this->addKey($user, new VirtualAuthenticator, 'Spare');

        $this->delete(route('profile.two-factor.keys.destroy', $this->rowId($key)))
            ->assertSessionHas('status', "Security key 'Blue YubiKey' removed.");

        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
        Notification::assertSentTo($user, SignInSecurityChanged::class, fn ($n) => $n->event === 'key_removed');
    }

    public function test_the_last_key_uses_the_turned_off_confirm_and_removing_it_turns_two_factor_off(): void
    {
        [$user, $key] = $this->userWithKey();

        $this->signedIn($user)->get(route('profile.edit'))
            ->assertSee("Remove 'Blue YubiKey'? It's your only two-factor method, so two-factor sign-in will be turned off.");

        $this->delete(route('profile.two-factor.keys.destroy', $this->rowId($key)))
            ->assertSessionHas('status', 'Security key removed. Two-factor sign-in is now off.');

        $user->refresh();
        $this->assertFalse($user->hasTwoFactorEnabled());
        $this->assertSame(0, $user->unusedRecoveryCodeCount());
        Notification::assertSentTo($user, SignInSecurityChanged::class, fn ($n) => $n->event === 'disabled');
    }

    public function test_adding_the_app_to_a_key_account_sends_app_added(): void
    {
        [$user] = $this->userWithKey();
        $tfa = app(TwoFactor::class);
        $tfa->pendingSecret($user);
        $user->refresh();

        $this->signedIn($user)->post(route('profile.two-factor.confirm'), ['code' => Totp::code($user->two_factor_secret, $tfa->currentStep())])
            ->assertSessionHas('status', 'Authenticator app added.');

        Notification::assertSentTo($user, SignInSecurityChanged::class, fn ($n) => $n->event === 'app_added');
    }

    public function test_profile_dates_use_the_settings_timezone(): void
    {
        Setting::set('timezone', 'America/Chicago');
        $this->travelTo(Carbon::parse('2026-12-13 02:44:00', 'UTC')); // 12 Dec, 8:44 pm in Chicago
        [$user] = $this->userWithKey();

        $this->signedIn($user)->get(route('profile.edit'))
            ->assertSee('Turned on 12 Dec 2026.')
            ->assertSee('Added 12 Dec 2026')
            ->assertDontSee('13 Dec 2026');
    }

    public function test_the_turn_off_page_for_a_keys_only_user_asks_for_a_recovery_code(): void
    {
        [$user] = $this->userWithKey();

        $this->signedIn($user)->get(route('profile.two-factor.disable'))
            ->assertSee('Recovery code')
            ->assertSee('Or use your security key below.')
            ->assertDontSee('Code from your authenticator app');
        $this->from(route('profile.two-factor.disable'))->delete(route('profile.two-factor.destroy'), ['code' => ''])
            ->assertSessionHasErrors(['code' => 'Enter a recovery code, or use your security key.']);
    }

    public function test_removing_the_app_keeps_keys_and_needs_a_key(): void
    {
        [$user] = $this->userWithKey();
        $tfa = app(TwoFactor::class);
        $tfa->pendingSecret($user);
        $tfa->confirm($user, $tfa->currentStep() - 5);

        $this->signedIn($user)->delete(route('profile.two-factor.app.destroy'))
            ->assertSessionHas('status', 'Authenticator app removed.');

        $user->refresh();
        $this->assertFalse($user->hasAuthenticatorApp());
        $this->assertTrue($user->hasTwoFactorEnabled());
        Notification::assertSentTo($user, SignInSecurityChanged::class, fn ($n) => $n->event === 'app_removed');
    }

    public function test_turning_off_with_a_security_key(): void
    {
        [$user, $key] = $this->userWithKey();

        $this->signedIn($user)->get(route('profile.two-factor.disable'))->assertSee('Use a security key instead');
        $options = $this->postJson(route('profile.two-factor.keys.assertion-options'))->assertOk()->json();

        $this->delete(route('profile.two-factor.destroy'), ['credential' => json_encode($key->get($options))])
            ->assertSessionHas('status', 'Two-factor sign-in is off.');

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
        $this->assertSame(0, Passkey::count());
    }

    public function test_an_admin_reset_removes_keys_and_lists_methods(): void
    {
        [$user] = $this->userWithKey();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->signedIn($admin)->get(route('users.edit', $user))
            ->assertSee('Methods: 1 security key.');
        $this->delete(route('users.two-factor.destroy', $user))->assertRedirect(route('users.edit', $user));

        $this->assertSame(0, Passkey::count());
        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }
}
