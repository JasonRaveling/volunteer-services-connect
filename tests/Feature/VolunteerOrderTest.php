<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\User;
use App\Models\Volunteer;
use App\Support\EmailGenerator;
use App\Support\VolunteerOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Volunteers are always alphabetical by last name, then first name (T-097). */
class VolunteerOrderTest extends TestCase
{
    use RefreshDatabase;

    /** Last, first pairs in the expected order. */
    private const EXPECTED = [
        ['adams', 'Abe'],
        ['Ávila', 'Bea'],
        ['Avila', 'Cy'],          // accents don't count: Ávila and Avila sort together, then by first name
        ['Baker', 'Dan'],
        ['de la Cruz', 'Ana'],    // particles sort with the d's; case doesn't count
        ['Dean', 'Al'],
        ['Oakley', 'Eve'],
        ["O'Brien", 'Cal'],       // punctuation doesn't count: "obrien" comes after "oakley"
        ['Østergård', 'Ida'],     // Ø as O
        ['Zhang', 'Zoe'],
    ];

    public function test_key_ignores_case_accents_punctuation_and_extra_spaces(): void
    {
        $this->assertSame('avila', VolunteerOrder::key('Ávila'));
        $this->assertSame('de la cruz', VolunteerOrder::key('  de  La Cruz '));
        $this->assertSame('obrien', VolunteerOrder::key("O'Brien"));
        $this->assertSame('faylefevre', VolunteerOrder::key('Faÿ-Lefèvre'));
        $this->assertSame('strasse', VolunteerOrder::key('Straße'));
        $this->assertSame('', VolunteerOrder::key(null));
    }

    public function test_compare_orders_by_last_then_first_then_id(): void
    {
        $make = fn (string $last, string $first, int $id) => tap(new Volunteer(['last_name' => $last, 'first_name' => $first]), fn ($v) => $v->id = $id);

        $shuffled = collect(self::EXPECTED)->reverse()->values()->map(fn ($n, $i) => $make($n[0], $n[1], $i + 1));
        $this->assertSame(self::EXPECTED, VolunteerOrder::sort($shuffled)->map(fn ($v) => [$v->last_name, $v->first_name])->all());

        // The same name falls back to the id, so the order is stable.
        $sameName = VolunteerOrder::sort(collect([$make('Lee', 'Sam', 9), $make('lee', 'sam', 3)]));
        $this->assertSame([3, 9], $sameName->pluck('id')->all());
    }

    public function test_the_database_order_matches_the_in_memory_order(): void
    {
        foreach (collect(self::EXPECTED)->shuffle() as [$last, $first]) {
            Volunteer::factory()->create(['last_name' => $last, 'first_name' => $first]);
        }

        $fromDb = Volunteer::query()->orderByName()->get();
        $this->assertSame(self::EXPECTED, $fromDb->map(fn ($v) => [$v->last_name, $v->first_name])->all());
        $this->assertSame($fromDb->pluck('id')->all(), VolunteerOrder::sort(Volunteer::all()->shuffle())->pluck('id')->all());

        // The keys follow a rename.
        $zhang = Volunteer::where('last_name', 'Zhang')->sole();
        $zhang->update(['last_name' => 'Aaron']);
        $this->assertSame('aaron', $zhang->refresh()->sort_last_name);
        $this->assertSame('Aaron', Volunteer::query()->orderByName()->first()->last_name);
    }

    public function test_volunteers_page_is_alphabetical(): void
    {
        foreach (collect(self::EXPECTED)->shuffle() as [$last, $first]) {
            Volunteer::factory()->create(['last_name' => $last, 'first_name' => $first]);
        }

        $html = $this->actingAs(User::factory()->create())->get(route('volunteers.index'))->assertOk()->getContent();

        // Names show as "First Last" (unchanged); only the order is alphabetical by last name.
        $positions = array_map(fn ($n) => strpos($html, '>'.e($n[1].' '.$n[0]).'</th>'), self::EXPECTED);
        $this->assertNotContains(false, $positions, 'Every volunteer is listed.');
        $sorted = $positions;
        sort($sorted);
        $this->assertSame($sorted, $positions);
    }

    public function test_emails_are_alphabetical_within_each_group_and_the_unknown_list_too(): void
    {
        $ely = Congregation::factory()->create(['name' => 'Ely']);
        $parking = Department::factory()->create(['name' => 'Parking']);
        $create = function (string $last, string $first, string $status, ?Congregation $congregation) use ($parking) {
            $volunteer = Volunteer::factory()->create(['last_name' => $last, 'first_name' => $first, 'status' => $status, 'congregation_id' => $congregation?->id]);
            $volunteer->departments()->attach($parking);
        };
        $create('Zhang', 'Zoe', 'approved', $ely);
        $create('de la Cruz', 'Ana', 'approved', $ely);
        $create('Ávila', 'Bea', 'waiting', $ely);
        $create('Baker', 'Dan', 'waiting', $ely);
        $create("O'Brien", 'Cal', 'waiting', null);
        $create('adams', 'Abe', 'approved', null);

        $html = $this->actingAs(User::factory()->create())->get(route('dashboard'))->assertOk()->getContent();

        $before = fn (string $a, string $b, string $in) => $this->assertLessThan(strpos($in, $b), strpos($in, $a), "{$a} before {$b}");

        // BOE email for Ely: waiting (Ávila, Baker), approved (de la Cruz, Zhang).
        $before('Bea Ávila (Parking)', 'Dan Baker (Parking)', $html);
        $before('Ana de la Cruz (Parking)', 'Zoe Zhang (Parking)', $html);
        // The Emails page unknown-congregation list ("Last, First").
        $before('adams, Abe', e("O'Brien, Cal"), $html);

        // The department email has the same order, unknown group first and alphabetical.
        $list = app(EmailGenerator::class)->volunteerListHtml($parking->volunteers()->with('departments')->get()->shuffle());
        preg_match_all('/<li[^>]*>([^<(]+?) \(/u', $list, $m);
        $this->assertSame(['Abe adams', 'Cal O&#039;Brien', 'Bea Ávila', 'Dan Baker', 'Ana de la Cruz', 'Zoe Zhang'], $m[1]);
    }

    public function test_migration_backfills_the_sort_keys(): void
    {
        $volunteer = Volunteer::factory()->create(['last_name' => 'Ávila', 'first_name' => 'Bea']);

        $this->artisan('migrate:rollback', ['--step' => 1])->assertSuccessful();
        $this->artisan('migrate')->assertSuccessful();

        $volunteer->refresh();
        $this->assertSame('avila', $volunteer->sort_last_name);
        $this->assertSame('bea', $volunteer->sort_first_name);
    }
}
