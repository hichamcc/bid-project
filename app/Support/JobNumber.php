<?php

namespace App\Support;

use App\Models\Allocation;
use App\Models\ScopeReview;
use Carbon\CarbonInterface;

/**
 * The year in a job number is the later of the due-date year and the current year:
 * a project due in 2027 gets a 27 number even when approved in 2026, and anything
 * approved from 2027 on gets at least 27. No due date → the current year.
 *
 * Job number formats:
 *   - up to 2026: {yy}{seq}, e.g. 26985, then 261000 once the 3-digit sequence runs out;
 *   - from 2027:  {yy}-{seq}, 4 digits: 27-0001 … 27-9999 (then 27-10000).
 * Project names start with the number plus an optional estimator letter: "27-0001A. Project Name".
 */
class JobNumber
{
    /** Leading "{number}{letter}. " of a project name; group 1 is the number + letter. */
    public const NAME_PREFIX = '/^([^0-9]*[0-9]+(?:-[0-9]+)?[A-Za-z]*)\.\s*/';

    /** "27-0001A. Project Name" → "Project Name" */
    public static function stripFromName(?string $name): string
    {
        return trim(preg_replace(self::NAME_PREFIX, '', (string) $name));
    }

    /** "27-0001A. Project Name" → "27-0001A", or null when the name has no number prefix. */
    public static function fromName(?string $name): ?string
    {
        return preg_match(self::NAME_PREFIX, (string) $name, $m) ? trim($m[1]) : null;
    }

    /**
     * Order by a job number (or a name starting with one) as numbers, not text — as text,
     * 261000 would land between 26100 and 26101, and 27-1000 before 27-999.
     * Sorts by year, then sequence, then the raw value (so 26430A comes before 26430B).
     */
    public static function orderBy($query, string $column, string $direction = 'asc')
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        return $query
            ->orderByRaw("CAST(LEFT({$column}, 2) AS UNSIGNED) {$direction}")
            ->orderByRaw("CAST(SUBSTRING({$column}, IF({$column} REGEXP '^[0-9]{2}-', 4, 3)) AS UNSIGNED) {$direction}")
            ->orderBy($column, $direction);
    }

    /** Digits in the sequence part of a 2027+ number: 27-0001. */
    public const SEQ_DIGITS = 4;

    /** "27" + 42 → "27-0042" */
    public static function dashed(string $yearPrefix, int $seq): string
    {
        return $yearPrefix . '-' . str_pad((string) $seq, self::SEQ_DIGITS, '0', STR_PAD_LEFT);
    }

    /** Two-digit year prefix for a project with this due date ("26", "27", …). */
    public static function yearPrefixFor(?CarbonInterface $dueDate): string
    {
        $year = max((int) now()->format('Y'), $dueDate ? (int) $dueDate->format('Y') : 0);

        return substr((string) $year, -2);
    }

    /**
     * Next free job number for a project with this due date.
     *   - 2027 and later: {yy}-{seq}, 4 digits minimum: 27-0001 … 27-9999, 27-10000.
     *   - Up to 2026: {yy}{seq}: 26985 → 26986, and 26999 → 261000 once the
     *     3-digit sequence runs out.
     * Numbers already used by Distribution jobs and scope reviews are both counted.
     */
    public static function next(?CarbonInterface $dueDate = null): string
    {
        $yearPrefix = self::yearPrefixFor($dueDate);

        if ((int) $yearPrefix >= 27) {
            $maxSeq = max(
                self::maxDashedSequence(Allocation::query(), 'job_number', $yearPrefix),
                self::maxDashedSequence(ScopeReview::query(), 'project_number', $yearPrefix)
            );

            return self::dashed($yearPrefix, $maxSeq + 1);
        }

        $maxForYear = max(
            (int) self::maxNumericJobNumber(Allocation::query(), 'job_number', $yearPrefix),
            (int) self::maxNumericJobNumber(ScopeReview::query(), 'project_number', $yearPrefix)
        );

        if ($maxForYear === 0) {
            return $yearPrefix . '0001';
        }

        // 3-digit sequence used up: 26999 would roll into 27000, so jump to 261000.
        if ($maxForYear === (int) ($yearPrefix . '999')) {
            return $yearPrefix . '1000';
        }

        return (string) ($maxForYear + 1);
    }

    /**
     * Highest job number for a year: the 2-digit prefix followed by a 3- or
     * 4-digit sequence (e.g. 26985 or 261000). Anything else is ignored.
     */
    private static function maxNumericJobNumber($query, string $column, string $prefix): ?string
    {
        return $query->whereRaw("{$column} REGEXP ?", ['^' . $prefix . '[0-9]{3,4}$'])
            ->orderByRaw("CAST({$column} AS UNSIGNED) DESC")
            ->value($column);
    }

    /**
     * Highest sequence for a year in the 2027+ format: the part after the dash
     * of "{yy}-{seq}" (27-0042 → 42, also old 3-digit 27-042), or 0 when there is none yet.
     */
    private static function maxDashedSequence($query, string $column, string $prefix): int
    {
        return (int) $query->toBase()
            ->whereRaw("{$column} REGEXP ?", ['^' . $prefix . '-[0-9]+$'])
            ->selectRaw("MAX(CAST(SUBSTRING_INDEX({$column}, '-', -1) AS UNSIGNED)) AS seq")
            ->value('seq');
    }
}
