<?php

namespace App\Console\Commands;

use App\Models\Allocation;
use App\Models\Project;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Repairs Distribution jobs damaged by the old Project Management sync and Distribution
 * edit bugs: estimators missing a project for some of the job's GCs, and projects left
 * with an estimator who is no longer on the job. Also lists what it can't decide on its
 * own (statuses reset to Open, overwritten dates, missing due dates) for a manual check.
 * Dry run by default; --fix applies the changes.
 */
class RepairAllocationGcs extends Command
{
    protected $signature = 'allocations:repair-gcs
                            {--fix : Apply the changes (default is a dry run)}
                            {--job= : Only this job number, e.g. 26989}';

    protected $description = 'Give every estimator on a Distribution job a project for each of its GCs, and list jobs to check by hand';

    public function handle(): int
    {
        $fix = (bool) $this->option('fix');

        $query = Allocation::with([
            'estimators' => fn($q) => $q->orderBy('allocation_user.id'),
            'projects'   => fn($q) => $q->orderBy('id'),
        ])->has('projects', '>', 1);

        if ($this->option('job')) {
            $query->where('job_number', $this->option('job'));
        }

        $actions = [];
        $checks  = [];

        foreach ($query->lazyById(100) as $allocation) {
            DB::transaction(function () use ($allocation, $fix, &$actions, &$checks) {
                $this->repairOrphans($allocation, $fix, $actions, $checks);
                $this->repairMissingGcs($allocation, $fix, $actions);
                $this->collectChecks($allocation, $checks);
            });
        }

        $this->info($fix ? 'Changes applied:' : 'Dry run — nothing changed. Changes that --fix would make:');
        $actions
            ? $this->table(['Job', 'Change'], $actions)
            : $this->line('  none');

        $this->newLine();
        $this->info('To check by hand (not changed automatically):');
        $checks
            ? $this->table(['Job', 'What to check'], $checks)
            : $this->line('  none');

        if (!$fix && $actions) {
            $this->newLine();
            $this->comment('Run again with --fix to apply.');
        }

        return self::SUCCESS;
    }

    /**
     * Projects still assigned to an estimator who is no longer on the job. When exactly one
     * estimator left and exactly one estimator on the job has no project, the swap is clear:
     * hand the projects over. Anything else is listed for a manual check.
     */
    private function repairOrphans(Allocation $allocation, bool $fix, array &$actions, array &$checks): void
    {
        $onJob   = $allocation->estimators->pluck('id')->map(fn($id) => (int) $id);
        $orphans = $allocation->projects
            ->filter(fn($p) => $p->assigned_to && !$onJob->contains((int) $p->assigned_to))
            ->groupBy('assigned_to');

        if ($orphans->isEmpty()) {
            return;
        }

        $withoutProjects = $onJob->reject(fn($id) => $allocation->projects->contains(fn($p) => (int) $p->assigned_to === $id));

        if ($orphans->count() === 1 && $withoutProjects->count() === 1) {
            $from = (int) $orphans->keys()->first();
            $to   = $withoutProjects->first();
            $actions[] = [$allocation->job_number, sprintf(
                'Move %d project(s) from %s (no longer on the job) to %s',
                $orphans->first()->count(), $this->userName($from), $this->userName($to)
            )];

            if ($fix) {
                Project::where('allocation_id', $allocation->id)->where('assigned_to', $from)->update(['assigned_to' => $to]);
                $allocation->load(['projects' => fn($q) => $q->orderBy('id')]);
            }
            return;
        }

        foreach ($orphans as $userId => $projects) {
            $checks[] = [$allocation->job_number, sprintf(
                '%d project(s) assigned to %s, who is not on the job (ids %s)',
                $projects->count(), $this->userName((int) $userId), $projects->pluck('id')->implode(', ')
            )];
        }
    }

    /** Every estimator on the job gets a project for each GC the job has. */
    private function repairMissingGcs(Allocation $allocation, bool $fix, array &$actions): void
    {
        $projects  = $allocation->projects;
        $primaryGc = $projects->first()?->gc;
        $gcs       = $projects->pluck('gc')->filter()->unique()->values();

        foreach ($allocation->estimators as $estimator) {
            $own = $projects->filter(fn($p) => (int) $p->assigned_to === (int) $estimator->id);
            if ($own->isEmpty()) {
                continue; // nothing to copy the name/type from; reported by collectChecks()
            }

            $main = $own->firstWhere('gc', $primaryGc) ?? $own->first();

            foreach ($gcs->diff($own->pluck('gc')) as $gcName) {
                $ref = $projects->firstWhere('gc', $gcName);
                $actions[] = [$allocation->job_number, sprintf(
                    'Create %s — %s for %s (due %s)',
                    strtok($main->name, ' '), $gcName, $estimator->name, $ref->due_date?->format('M d, Y') ?? 'none'
                )];

                if (!$fix) {
                    continue;
                }

                Project::create([
                    'allocation_id' => $allocation->id,
                    'name'          => $main->name,
                    'gc'            => $gcName,
                    'status'        => 'RECEIVED',
                    'due_date'      => $ref->due_date,
                    'web_link'      => $ref->web_link,
                    'type'          => $main->type,
                    'assigned_to'   => $estimator->id,
                ]);

                // Main project lists its other GCs in other_gc, like the Distribution edit does
                if ($gcName !== $primaryGc && $main->gc === $primaryGc) {
                    $otherGc = $main->other_gc ?? [];
                    if (!isset($otherGc[$gcName])) {
                        $otherGc[$gcName] = [
                            'due_date' => $ref->due_date?->toDateString(),
                            'web_link' => $ref->web_link,
                        ];
                        $main->other_gc = $otherGc;
                        $main->save();
                    }
                }
            }
        }
    }

    private function collectChecks(Allocation $allocation, array &$checks): void
    {
        $projects = $allocation->projects;

        foreach ($allocation->estimators as $estimator) {
            $own = $projects->filter(fn($p) => (int) $p->assigned_to === (int) $estimator->id);

            if ($own->isEmpty()) {
                $checks[] = [$allocation->job_number, "{$estimator->name} is on the job but has no project"];
                continue;
            }

            // Old Project Management saves re-added estimators as Open
            if ($estimator->pivot->status === 'open' && $own->every(fn($p) => $p->status === 'SUBMITTED')) {
                $checks[] = [$allocation->job_number, "{$estimator->name} is Open in Distribution but all their projects are SUBMITTED"];
            }
        }

        // Distribution sets the job due date 2 days after the estimator due date (3 over a Sunday);
        // old Project Management saves overwrote it with "estimator due date + days required".
        $gap = (int) round(abs($allocation->assigned_date->diffInDays($allocation->due_date)));
        if (!in_array($gap, [2, 3], true)) {
            $checks[] = [$allocation->job_number, sprintf(
                'Dates may have been overwritten: estimator due %s, job due %s, %s day(s) required',
                $allocation->assigned_date->format('M d, Y'), $allocation->due_date->format('M d, Y'), $allocation->days_required
            )];
        }

        $noDue = $projects->filter(fn($p) => $p->gc && !$p->due_date);
        if ($noDue->isNotEmpty()) {
            $checks[] = [$allocation->job_number, 'No due date for GC: ' . $noDue->pluck('gc')->unique()->implode(', ')];
        }
    }

    private function userName(int $id): string
    {
        static $names = [];

        return $names[$id] ??= (\App\Models\User::find($id)?->name ?? "user #{$id}");
    }
}
