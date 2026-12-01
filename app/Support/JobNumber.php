<?php

namespace App\Support;

/**
 * Job number formats:
 *   - up to 2026: {yy}{seq}, e.g. 26985, then 261000 once the 3-digit sequence runs out;
 *   - from 2027:  {yy}-{seq}, e.g. 27-001 … 27-999, 27-1000.
 * Project names start with the number plus an optional estimator letter: "27-001A. Project Name".
 */
class JobNumber
{
    /** Leading "{number}{letter}. " of a project name; group 1 is the number + letter. */
    public const NAME_PREFIX = '/^([^0-9]*[0-9]+(?:-[0-9]+)?[A-Za-z]*)\.\s*/';

    /** "27-001A. Project Name" → "Project Name" */
    public static function stripFromName(?string $name): string
    {
        return trim(preg_replace(self::NAME_PREFIX, '', (string) $name));
    }

    /** "27-001A. Project Name" → "27-001A", or null when the name has no number prefix. */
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
}
