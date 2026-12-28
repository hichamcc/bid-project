<?php

namespace App\Console\Commands;

use App\Models\Allocation;
use App\Models\Progress;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\ScopeReview;
use App\Support\JobNumber;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Brings job numbers in line with the current rules (see JobNumber):
 *   - wrong year: approved in 2026 with a 26 number (e.g. 261088) but due in 2027,
 *     so they get the next 27 numbers (27-0001, 27-0002, …) in their original order;
 *   - short sequence: 2027+ numbers made with 3 digits (27-001) get 4 (27-0001).
 * The old number is replaced everywhere it is stored: scope review, Distribution job,
 * project names ("261088A. Name" → "27-0041A. Name"), proposals and progress rows.
 * Dry run by default; --fix applies.
 */
class RenumberJobsByDueYear extends Command
{
    protected $signature = 'jobs:renumber-by-due-year
                            {--fix : Apply the changes (default is a dry run)}
                            {--job=* : Only these old job numbers, e.g. --job=261085 --job=261086}';

    protected $description = 'Renumber jobs to the current rules: due-date year (261088 due 2027 → 27-00xx) and 4-digit sequence (27-001 → 27-0001)';

    public function handle(): int
    {
        $fix  = (bool) $this->option('fix');
        $only = array_filter((array) $this->option('job'));

        $plan = $this->padPlan($only) + $this->wrongYearPlan($only);

        if (!$plan) {
            $this->info('Nothing to renumber.');
            return self::SUCCESS;
        }

        // Every new number must be free (and not taken twice in this run).
        $new = array_column($plan, 'new');
        if (count($new) !== count(array_unique($new))) {
            $this->error('Two jobs would get the same new number — nothing changed.');
            return self::FAILURE;
        }
        foreach ($plan as $old => $row) {
            if (!isset($plan[$row['new']]) && $this->numberInUse($row['new'])) {
                $this->error("{$row['new']} (for {$old}) is already used — nothing changed.");
                return self::FAILURE;
            }
        }

        $rows = [];
        DB::transaction(function () use ($plan, $fix, &$rows) {
            foreach ($plan as $old => $row) {
                $changes = $this->renumber((string) $old, $row['new'], $fix);
                $rows[] = [$old, $row['new'], $row['due'] ?: '-', implode("\n", $changes)];
            }
        });

        $this->info($fix ? 'Renumbered:' : 'Dry run — nothing changed. --fix would renumber:');
        $this->table(['Old', 'New', 'Due', 'Changes'], $rows);

        if (!$fix) {
            $this->newLine();
            $this->comment('Run again with --fix to apply.');
        }

        return self::SUCCESS;
    }

    /** 2027+ numbers with fewer than 4 sequence digits: 27-001 → 27-0001 (same sequence). */
    private function padPlan(array $only): array
    {
        $short = "REGEXP '^[0-9]{2}-[0-9]{1," . (JobNumber::SEQ_DIGITS - 1) . "}$'";

        $numbers = ScopeReview::whereRaw("project_number {$short}")->pluck('project_number')
            ->concat(Allocation::whereRaw("job_number {$short}")->pluck('job_number'))
            ->unique();
        if ($only) {
            $numbers = $numbers->intersect($only);
        }

        $plan = [];
        foreach ($numbers->sort(SORT_NATURAL) as $old) {
            [$prefix, $seq] = explode('-', $old);
            $due = ScopeReview::where('project_number', $old)->value('due_date');
            $plan[$old] = [
                'new' => JobNumber::dashed($prefix, (int) $seq),
                'due' => $due ? \Illuminate\Support\Carbon::parse($due)->format('M j, Y') : null,
            ];
        }

        return $plan;
    }

    /** Old-format numbers (26xxx / 26xxxx) whose due date calls for 2027 or later. */
    private function wrongYearPlan(array $only): array
    {
        $query = ScopeReview::whereRaw("project_number REGEXP '^[0-9]{5,6}$'")->whereNotNull('due_date');
        if ($only) {
            $query->whereIn('project_number', $only);
        }

        $reviews = JobNumber::orderBy($query, 'project_number')->get()
            ->filter(fn($sr) => (int) JobNumber::yearPrefixFor($sr->due_date) > (int) substr($sr->project_number, 0, 2))
            ->unique('project_number');

        // Worked out up front so the dry run shows the real result. JobNumber::next()
        // counts existing 3- and 4-digit 27 numbers alike, so padding doesn't affect it.
        $nextSeq = [];
        $plan    = [];
        foreach ($reviews as $sr) {
            $prefix = JobNumber::yearPrefixFor($sr->due_date);
            if ((int) $prefix < 27) {
                continue; // only the dashed 2027+ format is handled here
            }
            $nextSeq[$prefix] ??= (int) substr(JobNumber::next($sr->due_date), 3);
            $plan[$sr->project_number] = [
                'new' => JobNumber::dashed($prefix, $nextSeq[$prefix]++),
                'due' => $sr->due_date->format('M j, Y'),
            ];
        }

        return $plan;
    }

    private function numberInUse(string $number): bool
    {
        return ScopeReview::where('project_number', $number)->exists()
            || Allocation::where('job_number', $number)->exists();
    }

    /** Replace $old with $new everywhere; returns a description of each change. */
    private function renumber(string $old, string $new, bool $fix): array
    {
        // "261088" or "261088A" (estimator letter) → captures the letter. Anchored, so
        // 27-001 never matches 27-0010.
        $pattern = '/^' . preg_quote($old, '/') . '([A-Za-z]*)$/';

        $reviews     = ScopeReview::where('project_number', $old)->get();
        $allocations = Allocation::where('job_number', $old)->get();
        $projects = Project::where('name', 'like', $old . '%')->get()
            ->filter(fn($p) => preg_match($pattern, (string) JobNumber::fromName($p->name)));
        $proposals = Proposal::where('job_number', 'like', $old . '%')->get()
            ->filter(fn($p) => preg_match($pattern, trim((string) $p->job_number)));
        $progress = Progress::where('job_number', 'like', $old . '%')->get()
            ->filter(fn($p) => preg_match($pattern, trim((string) $p->job_number)));

        $changes = [
            $reviews->count() . ' scope review(s)',
            $allocations->count() . ' Distribution job(s)',
        ];
        foreach ($projects as $p) {
            $changes[] = 'Project #' . $p->id . ': ' . $this->renamed($p->name, $old, $new);
        }
        if ($proposals->isNotEmpty()) {
            $changes[] = $proposals->count() . ' proposal(s)';
        }
        if ($progress->isNotEmpty()) {
            $changes[] = $progress->count() . ' progress row(s)';
        }

        if ($fix) {
            foreach ($reviews as $sr) {
                $sr->update(['project_number' => $new]);
            }
            foreach ($allocations as $a) {
                $a->update(['job_number' => $new]);
            }
            foreach ($projects as $p) {
                $p->update(['name' => $this->renamed($p->name, $old, $new)]);
            }
            foreach ($proposals->concat($progress) as $row) {
                $row->update(['job_number' => preg_replace($pattern, $new . '$1', trim($row->job_number))]);
            }
        }

        return $changes;
    }

    /** "261088A. Primary Day School" → "27-0041A. Primary Day School" */
    private function renamed(string $name, string $old, string $new): string
    {
        return $new . substr($name, strlen($old));
    }
}
