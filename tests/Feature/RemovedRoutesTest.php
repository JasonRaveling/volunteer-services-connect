<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Starter-kit pages removed in T-037 stay gone; the password confirmation used by 2FA stays. */
class RemovedRoutesTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: string, 1: string}> */
    public static function removed(): array
    {
        return [
            'register form' => ['get', '/register'],
            'register submit' => ['post', '/register'],
            'verify notice' => ['get', '/email/verify'],
            'verify link' => ['get', '/email/verify/1/abc'],
            'verify resend' => ['post', '/email/resend'],
        ];
    }

    #[DataProvider('removed')]
    public function test_removed_routes_are_404_for_guests_and_users(string $method, string $uri): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);

        $this->{$method}($uri)->assertNotFound();
        $this->actingAs(User::factory()->create())->{$method}($uri)->assertNotFound();
    }

    public function test_password_confirmation_is_still_available(): void
    {
        $this->actingAs(User::factory()->create())->get(route('password.confirm'))->assertOk();
    }
}
