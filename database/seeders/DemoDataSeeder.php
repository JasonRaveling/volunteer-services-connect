<?php

namespace Database\Seeders;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\EmailTemplate;
use App\Models\Setting;
use App\Models\User;
use App\Models\Volunteer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Local-only demo data so the site can be tried out by hand.
 *
 *   php artisan migrate:fresh --seed --seeder=DemoDataSeeder
 *
 * Not called by DatabaseSeeder, so production seeding is unchanged. The
 * passwords below are public knowledge, which is why this refuses to run
 * outside the local and testing environments.
 */
class DemoDataSeeder extends Seeder
{
    public const ALLOWED_ENVIRONMENTS = ['local', 'testing'];

    public const ADMIN_PASSWORD = 'password';

    public const STAFF_EMAIL = 'staff@example.com';

    public const STAFF_PASSWORD = 'password';

    public const SHARE_PASSPHRASE = 'open sesame';

    /** Congregation name => email (null = no email, an edge case on purpose). */
    protected const CONGREGATIONS = [
        'Northside Congregation' => 'northside@example.org',
        'Riverside Congregation' => 'riverside@example.org',
        'Lakeview Congregation' => 'lakeview@example.org',
        'Hillcrest Congregation' => 'hillcrest@example.org',
        "St. Mary's Park Congregation" => 'stmaryspark@example.org',
        'Ciudad Jardín Congregación (Spanish)' => 'ciudadjardin@example.org',
        'Oakwood Congregation' => 'oakwood@example.org',
        'Pine Valley Congregation' => null,
    ];

    /** Department name => overseers [name, email|null]. The last one gets no volunteers. */
    protected const DEPARTMENTS = [
        'Attendant' => [['Marcus Bell', 'marcus.bell@example.org'], ['Sean O\'Brien', 'sean.obrien@example.org']],
        'Cleaning' => [['Rosa Delgado', 'rosa.delgado@example.org']],
        'First Aid' => [['Dr. Amelia Chen', 'amelia.chen@example.org'], ['Tomás Ruiz', null], ['Grace Okafor', 'grace.okafor@example.org']],
        'Parking' => [['Henry Walsh', 'henry.walsh@example.org']],
        'Sound & Video' => [['Kenji Watanabe', 'kenji.watanabe@example.org'], ['Ingrid Sørensen', 'ingrid.sorensen@example.org']],
        'Lost & Found' => [['Patricia Moore', 'patricia.moore@example.org']],
    ];

    public function run(): void
    {
        $this->guardEnvironment();

        $this->call(SettingsSeeder::class);
        // Run without a console so the admin seeder doesn't print its random
        // password; we replace it with a known one below.
        $this->container->make(AdminUserSeeder::class)->run();

        $admin = User::where('email', config('ivs.first_admin.email', 'admin@example.com'))->firstOrFail();
        $admin->update(['password' => Hash::make(self::ADMIN_PASSWORD)]);

        $staff = User::create([
            'name' => 'Sam Staff',
            'email' => self::STAFF_EMAIL,
            'password' => Hash::make(self::STAFF_PASSWORD),
            'is_admin' => false,
            'email_verified_at' => now(),
        ]);
        $this->seedDefaultTemplates($staff);

        $congregations = $this->seedCongregations();
        $departments = $this->seedDepartments();
        $this->seedVolunteers($congregations, $departments);
        $this->seedAssignmentsAndContacts($congregations, $departments, $admin, $staff);
        [$openUrl, $lockedUrl] = $this->seedShareLinks($departments);

        $this->printSummary($admin, $openUrl, $lockedUrl);
    }

    protected function guardEnvironment(): void
    {
        if (! app()->environment(self::ALLOWED_ENVIRONMENTS)) {
            throw new RuntimeException(
                'DemoDataSeeder refused to run: APP_ENV is "'.app()->environment().'". '
                .'Demo data uses publicly known passwords and is only allowed when APP_ENV is '
                .implode(' or ', self::ALLOWED_ENVIRONMENTS).'. Never run it in production.'
            );
        }

        if (Congregation::exists() || Department::exists() || Volunteer::exists()) {
            throw new RuntimeException(
                'DemoDataSeeder needs an empty database. Run: php artisan migrate:fresh --seed --seeder=DemoDataSeeder'
            );
        }
    }

    /** @return list<Congregation> */
    protected function seedCongregations(): array
    {
        $congregations = [];
        foreach (self::CONGREGATIONS as $name => $email) {
            $congregations[] = Congregation::factory()->create(['name' => $name, 'email' => $email]);
        }

        return $congregations;
    }

    /** @return list<Department> */
    protected function seedDepartments(): array
    {
        $departments = [];
        foreach (self::DEPARTMENTS as $name => $overseers) {
            $department = Department::factory()->create(['name' => $name]);
            foreach ($overseers as [$overseerName, $email]) {
                $department->overseers()->create(['name' => $overseerName, 'email' => $email]);
            }
            $departments[] = $department;
        }

        return $departments;
    }

    /**
     * 16 hand-picked edge cases plus 44 factory volunteers. Statuses and
     * department assignments are spread by index (not random) so every run
     * produces the same shape of data.
     *
     * @param  list<Congregation>  $congregations
     * @param  list<Department>  $departments
     */
    protected function seedVolunteers(array $congregations, array $departments): void
    {
        $statuses = array_keys(config('ivs.statuses'));
        // Every department except the last ("Lost & Found") gets volunteers.
        $staffed = array_slice($departments, 0, -1);

        $edgeCases = [
            // [first, last, congregation index|null, public note, internal note]
            ['Sean', "O'Brien", 0, "Prefers mornings; can't lift heavy items.", null],
            ['Siobhán', "O'Sullivan-D'Arcy", 4, null, 'Called twice, no answer yet.'],
            ['José', 'Hernández', 5, 'Bilingual (English/Spanish).', null],
            ['Zoë', 'Brontë', 1, null, null],
            ['Renée', 'Faÿ-Lefèvre', 2, null, 'Needs wheelchair-accessible post.'],
            ['伟', '李', 3, 'Speaks Mandarin.', null],
            ['Дмитрий', 'Иванов', 6, null, null],
            ['Αλέξανδρος', 'Παπαδόπουλος', 0, null, null],
            ['Maximiliana Alexandrina', 'Konstantinopoulou-Vandersteenhoven-Abernathy-Worthington', 1, 'Very long name, for layout testing.', null],
            ['Unassigned', 'Volunteer', null, 'No congregation on file.', null],
            ['Kwame', 'Mensah', null, null, 'Moved recently; congregation unknown.'],
            ['Ngozi', 'Adébáyọ̀', 2, null, null],
            ['Björn', 'Ångström', 3, null, null],
            ['Ana', 'Ñúñez', 5, 'Available Friday only.', null],
            ['Jean-Luc', 'Dubois', 6, null, null],
            ['Mary-Kate', "D'Angelo", 7, null, 'From the congregation with no email.'],
        ];

        $i = 0;
        foreach ($edgeCases as [$first, $last, $congregation, $public, $internal]) {
            $this->createVolunteer($i++, [
                'first_name' => $first,
                'last_name' => $last,
                'congregation_id' => $congregation === null ? null : $congregations[$congregation]->id,
                'notes_public' => $public,
                'notes_internal' => $internal,
            ], $statuses, $staffed);
        }

        while ($i < 60) {
            $this->createVolunteer($i, [
                'congregation_id' => $congregations[$i % count($congregations)]->id,
                'notes_public' => $i % 7 === 0 ? 'Has served before.' : null,
                'notes_internal' => $i % 9 === 0 ? 'Check availability for Sunday.' : null,
            ], $statuses, $staffed);
            $i++;
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  list<string>  $statuses
     * @param  list<Department>  $staffed
     */
    protected function createVolunteer(int $i, array $attributes, array $statuses, array $staffed): void
    {
        $volunteer = Volunteer::factory()->create($attributes + ['status' => $statuses[$i % count($statuses)]]);

        // One department each; every fourth volunteer serves in a second, every
        // tenth in a third.
        $ids = [$staffed[$i % count($staffed)]->id];
        if ($i % 4 === 0) {
            $ids[] = $staffed[($i + 1) % count($staffed)]->id;
        }
        if ($i % 10 === 0) {
            $ids[] = $staffed[($i + 2) % count($staffed)]->id;
        }
        $volunteer->departments()->sync($ids);
    }

    /**
     * T-086: the admin and the staff user share most congregations (two stay unassigned),
     * and a few congregations and departments have a contact history, including one
     * back-filled date and one by a user who has since left (no user_id).
     *
     * @param  list<Congregation>  $congregations
     * @param  list<Department>  $departments
     */
    protected function seedAssignmentsAndContacts(array $congregations, array $departments, User $admin, User $staff): void
    {
        foreach ($congregations as $i => $congregation) {
            if ($i % 4 !== 3) {
                $congregation->update(['assigned_user_id' => ($i % 2 === 0 ? $admin : $staff)->id]);
            }
        }

        $today = now(Setting::timezone())->startOfDay();
        $history = [
            // [contactable, days ago, user|null (null = a former user), recorded days ago]
            [$congregations[0], 12, $admin, 12],
            [$congregations[0], 3, $staff, 3],
            [$congregations[0], 8, $staff, 1], // back-filled: recorded after the newer one
            [$congregations[1], 20, null, 20],
            [$congregations[2], 1, $admin, 1],
            [$departments[0], 5, $staff, 5],
            [$departments[2], 30, $admin, 30],
            [$departments[2], 2, null, 2],
        ];

        foreach ($history as [$contactable, $daysAgo, $user, $recordedDaysAgo]) {
            $contact = $contactable->contacts()->make([
                'contacted_on' => $today->copy()->subDays($daysAgo)->toDateString(),
                'user_id' => $user?->id,
                'contacted_by_name' => $user?->name ?? 'Pat Former',
            ]);
            $contact->created_at = $contact->updated_at = now()->subDays($recordedDaysAgo)->setTime(9 + $daysAgo % 8, 15);
            $contact->save();
        }
    }

    /**
     * Attendant gets an open share link; First Aid one with a passphrase that
     * expires in 30 days.
     *
     * @param  list<Department>  $departments
     * @return array{0: string, 1: string}
     */
    protected function seedShareLinks(array $departments): array
    {
        [$open, , $locked] = $departments;

        $open->update(['share_token' => Str::random(48), 'share_token_created_at' => now()]);
        $locked->update([
            'share_token' => Str::random(48),
            'share_token_created_at' => now(),
            'share_passphrase_hash' => Hash::make(self::SHARE_PASSPHRASE),
            'share_expires_on' => now()->addDays(30)->toDateString(),
        ]);

        return [route('share.show', $open->share_token), route('share.show', $locked->share_token)];
    }

    /** Same as AdminUserSeeder: per-user copies of the config default templates. */
    protected function seedDefaultTemplates(User $user): void
    {
        foreach (config('ivs.default_templates') as $type => $template) {
            EmailTemplate::create([
                'user_id' => $user->id,
                'type' => $type,
                'subject' => $template['subject'],
                'body_html' => $template['body_html'],
            ]);
        }
    }

    protected function printSummary(User $admin, string $openUrl, string $lockedUrl): void
    {
        $this->command?->newLine();
        $this->command?->info('Demo data seeded (local use only).');
        $this->command?->line('  Admin:  '.$admin->email.' / '.self::ADMIN_PASSWORD);
        $this->command?->line('  Staff:  '.self::STAFF_EMAIL.' / '.self::STAFF_PASSWORD);
        $this->command?->line('  Overseer share link (open):       '.$openUrl);
        $this->command?->line('  Overseer share link (passphrase): '.$lockedUrl);
        $this->command?->line('  Passphrase: '.self::SHARE_PASSPHRASE);
        $this->command?->newLine();
    }
}
