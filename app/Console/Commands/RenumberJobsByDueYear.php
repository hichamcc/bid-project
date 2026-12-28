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
 * Gives a new job number to projects numbered with the wrong year: approved in 2026
 * with a 26 number (e.g. 261088) but due in 2027, so they should be 27-001, 27-002, …
 * (see JobNumber::yearPrefixFor). The old number is replaced everywhere it is stored:
 * scope review, Distribution job, project names ("261088A. Name" → "27-004A. Name"),
 * proposals and progress rows. Keeps the original order. Dry run by default; --fix applies.
 */
class RenumberJobsByDueYear extends Command
{
    protected $signature = 'jobs:renumber-by-due-year
                            {--fix : Apply the changes (default is a dry run)}
                            {--job=* : Only these old job numbers, e.g. --job=261085 --job=261086}';

    protected $description = 'Renumber jobs whose number year does not match their due-date year (e.g. 261088 due 2027 → 27-004)';

    public function handle(): int
    {
        $fix  = (bool) $this->option('fix');
        $only = array_filter((array) $this->option('job'));

        // Old-format numbers (26xxx / 26xxxx) whose due date calls for a later year.
        $query = ScopeReview::whereRaw("project_number REGEXP '^[0-9]{5,6}$'")->whereNotNull('due_date');
        if ($only) {
            $query->whereIn('project_number', $only);
        }

        $reviews = JobNumber::orderBy($query, 'project_number')->get()
            ->filter(fn($sr) => (int) JobNumber::yearPrefixFor($sr->due_date) > (int) substr($sr->project_number, 0, 2))
            ->groupBy('project_number');

        if ($reviews->isEmpty()) {
            $this->info('Nothing to renumber.');
            return self::SUCCESS;
        }

        // New numbers, worked out up front so the dry run shows the real result.
        $nextSeq = [];
        $plan    = [];
        foreach ($reviews as $old => $group) {
            $prefix = JobNumber::yearPrefixFor($group->first()->due_date);
            if ((int) $prefix < 27) {
                continue; // only the dashed 2027+ format is handled here
            }
            if (!isset($nextSeq[$prefix])) {
                $nextSeq[$prefix] = (int) substr(JobNumber::next($group->first()->due_date), 3);
            }
            $plan[$old] = $prefix . '-' . str_pad((string) $nextSeq[$prefix]++, 3, '0', STR_PAD_LEFT);
        }

        $rows = [];
        foreach ($plan as $old => $new) {
            $changes = $this->renumber((string) $old, $new, $reviews[$old], $fix);
            $rows[] = [$old, $new, $reviews[$old]->first()->due_date->format('M j, Y'), implode("\n", $changes)];
        }

        $this->info($fix ? 'Renumbered:' : 'Dry run — nothing changed. --fix would renumber:');
        $this->table(['Old', 'New', 'Due', 'Changes'], $rows);

        if (!$fix) {
            $this->newLine();
            $this->comment('Run again with --fix to apply.');
        }

        return self::SUCCESS;
    }

    /** Replace $old with $new everywhere; returns a description of each change. */
    private function renumber(string $old, string $new, $reviews, bool $fix): array
    {
        // "261088" or "261088A" (estimator letter) → captures the letter.
        $pattern = '/^' . preg_quote($old, '/') . '([A-Za-z]*)$/';
        $changes = [];

        $allocations = Allocation::where('job_number', $old)->get();
        $projects = Project::where('name', 'like', $old . '%')->get()
            ->filter(fn($p) => preg_match($pattern, (string) JobNumber::fromName($p->name)));
        $proposals = Proposal::where('job_number', 'like', $old . '%')->get()
            ->filter(fn($p) => preg_match($pattern, trim((string) $p->job_number)));
        $progress = Progress::where('job_number', 'like', $old . '%')->get()
            ->filter(fn($p) => preg_match($pattern, trim((string) $p->job_number)));

        $changes[] = $reviews->count() . ' scope review(s)';
        $changes[] = $allocations->count() . ' Distribution job(s)';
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
            DB::transaction(function () use ($reviews, $allocations, $projects, $proposals, $progress, $old, $new, $pattern) {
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
            });
        }

        return $changes;
    }

    /** "261088A. Primary Day School" → "27-004A. Primary Day School" */
    private function renamed(string $name, string $old, string $new): string
    {
        return $new . substr($name, strlen($old));
    }
}
