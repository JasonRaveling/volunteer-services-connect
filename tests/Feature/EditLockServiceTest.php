<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Volunteer;
use App\Support\EditLockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class EditLockServiceTest extends TestCase
{
    use RefreshDatabase;

    private EditLockService $locks;

    protected function setUp(): void
    {
        parent::setUp();
        $this->locks = new EditLockService(ttlSeconds: 120);
    }

    public function test_acquire_creates_a_lock_for_the_user(): void
    {
        $user = User::factory()->create();
        $volunteer = Volunteer::factory()->create();

        $lock = $this->locks->acquire($volunteer, $user);

        $this->assertSame($user->id, $lock->user_id);
        $this->assertTrue($lock->expires_at->isFuture());
        $this->assertNull($this->locks->heldByOther($volunteer, $user));
    }

    public function test_a_second_user_cannot_take_an_active_lock(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $volunteer = Volunteer::factory()->create();

        $this->locks->acquire($volunteer, $owner);
        $lock = $this->locks->acquire($volunteer, $other);

        $this->assertSame($owner->id, $lock->user_id, 'lock should still belong to the owner');
        $this->assertNotNull($this->locks->heldByOther($volunteer, $other));
    }

    public function test_an_expired_lock_can_be_taken_over(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $volunteer = Volunteer::factory()->create();

        $this->locks->acquire($volunteer, $owner);

        Carbon::setTestNow(now()->addMinutes(5)); // lease has expired
        $lock = $this->locks->acquire($volunteer, $other);
        Carbon::setTestNow();

        $this->assertSame($other->id, $lock->user_id);
    }

    public function test_renew_keeps_the_lock_with_the_holder(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $volunteer = Volunteer::factory()->create();

        $this->locks->acquire($volunteer, $owner);

        $this->assertTrue($this->locks->renew($volunteer, $owner));
        $this->assertFalse($this->locks->renew($volunteer, $other));
    }

    public function test_release_removes_the_lock_only_for_the_holder(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $volunteer = Volunteer::factory()->create();

        $this->locks->acquire($volunteer, $owner);

        $this->locks->release($volunteer, $other); // not the holder -> no-op
        $this->assertNotNull($this->locks->current($volunteer));

        $this->locks->release($volunteer, $owner);
        $this->assertNull($this->locks->current($volunteer));
    }

    public function test_force_release_lets_an_admin_clear_any_lock(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['is_admin' => true]);
        $volunteer = Volunteer::factory()->create();

        $this->locks->acquire($volunteer, $owner);
        $this->locks->release($volunteer, $admin, force: true);

        $this->assertNull($this->locks->current($volunteer));
    }
}
