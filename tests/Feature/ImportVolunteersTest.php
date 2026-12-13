<?php

namespace Tests\Feature;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\Volunteer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ImportVolunteersTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_imports_volunteers_from_a_spreadsheet(): void
    {
        $path = $this->makeFixture([
            ['first name', 'last name', 'congregation', 'department', 'overseer', 'approved'],
            ['John', 'Smith', 'Ely', 'Attendants', 'Bro A', 'yes'],
            ['Jane', 'Doe', 'Ely', 'Parking', 'Bro B', ''],
            ['John', 'Smith', 'Ely', 'Parking', 'Bro B', 'yes'],  // same person, second department
            ['Bill', 'Jones', '', 'Attendants', 'Bro A', 'no'],   // no congregation
            ['Sara', 'Lee', 'Tower', '', '', ''],                 // no department -> Unassigned
        ]);

        $this->artisan('ivs:import', ['file' => $path])->assertSuccessful();

        // One row per person: John Smith is deduped across his two department rows.
        $this->assertSame(4, Volunteer::count());

        $john = Volunteer::where('first_name', 'John')->where('last_name', 'Smith')->first();
        $this->assertSame('approved', $john->status);
        $this->assertSame('Ely', $john->congregation->name);
        $this->assertEqualsCanonicalizing(['Attendants', 'Parking'], $john->departments->pluck('name')->all());

        $this->assertSame('waiting', Volunteer::where('first_name', 'Jane')->first()->status);

        $bill = Volunteer::where('first_name', 'Bill')->first();
        $this->assertSame('denied', $bill->status);
        $this->assertNull($bill->congregation_id);

        // No-department row landed in "Unassigned".
        $this->assertSame('Unassigned', Volunteer::where('first_name', 'Sara')->first()->departments->first()->name);

        // Overseers attached to their department (deduped).
        $this->assertEqualsCanonicalizing(
            ['Bro A'],
            Department::where('name', 'Attendants')->first()->overseers->pluck('name')->all()
        );

        $this->assertSame(2, Congregation::count()); // Ely + Tower (Bill has none)

        @unlink($path);
    }

    public function test_names_match_case_insensitively_and_ignore_spaces(): void
    {
        // An existing record typed differently in the app must be reused, too (F-15).
        Congregation::factory()->create(['name' => 'Hall A']);

        $path = $this->makeFixture([
            ['first name', 'last name', 'congregation', 'department', 'overseer', 'approved'],
            ['Ann', 'One', 'hall a', 'Parking', '', ''],
            ['Ben', 'Two', ' HALL A ', 'PARKING', '', ''],
            ['Cy', 'Three', 'Hall A', ' parking ', '', ''],
        ]);

        $this->artisan('ivs:import', ['file' => $path])->assertSuccessful();

        $this->assertSame(['Hall A'], Congregation::pluck('name')->all());
        $this->assertSame(['Parking'], Department::pluck('name')->all());
        $this->assertSame(3, Department::first()->volunteers()->count());

        @unlink($path);
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     */
    private function makeFixture(array $rows): string
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray($rows, null, 'A1');
        $path = tempnam(sys_get_temp_dir(), 'ivs').'.xlsx';
        (new Xlsx($spreadsheet))->save($path);

        return $path;
    }
}
