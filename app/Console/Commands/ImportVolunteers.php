<?php

namespace App\Console\Commands;

use App\Models\Congregation;
use App\Models\Department;
use App\Models\Volunteer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ImportVolunteers extends Command
{
    protected $signature = 'ivs:import {file : Path to the legacy .xlsx/.xls spreadsheet}';

    protected $description = 'One-time import of volunteers from the legacy spreadsheet into the database';

    /** Columns we read from the sheet (matched case-insensitively against the header row). */
    private const COLUMNS = ['first name', 'last name', 'congregation', 'department', 'overseer', 'approved'];

    public function handle(): int
    {
        $file = $this->argument('file');

        if (! is_file($file)) {
            $this->error("File not found: {$file}");

            return self::FAILURE;
        }

        try {
            $rows = IOFactory::load($file)->getActiveSheet()->toArray(null, true, true, false);
        } catch (\Throwable $e) {
            $this->error('Could not read spreadsheet: '.$e->getMessage());

            return self::FAILURE;
        }

        if (count($rows) < 2) {
            $this->error('The spreadsheet has no data rows.');

            return self::FAILURE;
        }

        // Map each column-of-interest to its 0-based index in the header row.
        $headers = array_map(fn ($h) => strtolower(trim((string) $h)), $rows[0]);
        $col = [];
        foreach (self::COLUMNS as $name) {
            $idx = array_search($name, $headers, true);
            if ($idx !== false) {
                $col[$name] = $idx;
            }
        }

        foreach (['first name', 'last name'] as $required) {
            if (! isset($col[$required])) {
                $this->error("Missing required column: \"{$required}\".");

                return self::FAILURE;
            }
        }

        $get = fn (array $row, string $name): string => isset($col[$name])
            ? trim((string) ($row[$col[$name]] ?? ''))
            : '';

        $stats = [
            'volunteers' => 0, 'congregations' => 0, 'departments' => 0,
            'overseers' => 0, 'rows_without_department' => 0,
        ];

        DB::transaction(function () use ($rows, $get, &$stats) {
            foreach (array_slice($rows, 1) as $row) {
                $first = $get($row, 'first name');
                $last = $get($row, 'last name');

                if ($first === '' && $last === '') {
                    continue; // blank row
                }

                // Congregation (nullable — blank means "unknown").
                $congregationId = null;
                if (($congName = $get($row, 'congregation')) !== '') {
                    $congregation = $this->firstOrCreateByName(Congregation::class, $congName);
                    $stats['congregations'] += $congregation->wasRecentlyCreated ? 1 : 0;
                    $congregationId = $congregation->id;
                }

                // Department (required — blank falls back to "Unassigned").
                if (($deptName = $get($row, 'department')) === '') {
                    $deptName = 'Unassigned';
                    $stats['rows_without_department']++;
                }
                $department = $this->firstOrCreateByName(Department::class, $deptName);
                $stats['departments'] += $department->wasRecentlyCreated ? 1 : 0;

                // Overseer name -> department overseer (legacy data has no overseer email).
                if (($overseerName = $get($row, 'overseer')) !== '') {
                    $overseer = $department->overseers()->firstOrCreate(['name' => $overseerName]);
                    $stats['overseers'] += $overseer->wasRecentlyCreated ? 1 : 0;
                }

                // One volunteer per person; first occurrence sets congregation + status.
                $volunteer = Volunteer::whereRaw('lower(first_name) = ?', [strtolower($first)])
                    ->whereRaw('lower(last_name) = ?', [strtolower($last)])
                    ->first();

                if (! $volunteer) {
                    $volunteer = Volunteer::create([
                        'first_name' => $first,
                        'last_name' => $last,
                        'congregation_id' => $congregationId,
                        'status' => $this->statusFrom($get($row, 'approved')),
                    ]);
                    $stats['volunteers']++;
                }

                $volunteer->departments()->syncWithoutDetaching([$department->id]);
            }
        });

        $departmentsMissingOverseer = Department::doesntHave('overseers')->count();

        $this->info('Import complete.');
        $this->table(
            ['Metric', 'Count'],
            collect($stats)
                ->put('departments_without_overseer', $departmentsMissingOverseer)
                ->map(fn ($value, $key) => [$key, $value])
                ->values()
                ->all()
        );

        if ($stats['rows_without_department'] > 0 || $departmentsMissingOverseer > 0) {
            $this->warn('Review needed: some rows had no department, or some departments have no overseer (a department requires at least one).');
        }

        return self::SUCCESS;
    }

    /**
     * Derive an approval status from the legacy "approved" column.
     */
    private function statusFrom(string $approved): string
    {
        $approved = strtolower($approved);

        return match (true) {
            $approved === '' => 'waiting',
            (bool) preg_match('/^(y|yes)$/', $approved) => 'approved',
            (bool) preg_match('/^(n|no)$/', $approved) => 'denied',
            default => 'waiting',
        };
    }

    /**
     * Match names the way the app's forms do (F-15): case-insensitive, ignoring
     * surrounding spaces, so "Hall A" and " hall a " end up as one record.
     *
     * @template T of Congregation|Department
     *
     * @param  class-string<T>  $model
     * @return T
     */
    private function firstOrCreateByName(string $model, string $name)
    {
        $name = trim($name);

        return $model::whereRaw('lower(trim(name)) = ?', [strtolower($name)])->first()
            ?? $model::create(['name' => $name]);
    }
}
