<?php

declare(strict_types=1);

namespace App\Services\Results;

/**
 * শতকরা নম্বর → গ্রেড ও গ্রেড পয়েন্ট। (সর্বনিম্ন % → গ্রেড, পয়েন্ট)
 */
final class GradeScale
{
    /** @var list<array{0: float, 1: string, 2: float}> min_percent অনুযায়ী বড় থেকে ছোট */
    private array $rows;

    /** @param array<int, array{0: int|float, 1: string, 2: int|float}> $rows */
    public function __construct(array $rows)
    {
        $rows = array_map(
            static fn ($r) => [(float) $r[0], (string) $r[1], (float) $r[2]],
            array_values($rows)
        );
        usort($rows, static fn ($a, $b) => $b[0] <=> $a[0]);
        $this->rows = $rows ?: [[0.0, 'F', 0.0]];
    }

    public static function bangladeshDefault(): self
    {
        return new self([
            [80, 'A+', 5], [70, 'A', 4], [60, 'A-', 3.5], [50, 'B', 3], [40, 'C', 2], [33, 'D', 1], [0, 'F', 0],
        ]);
    }

    /** @return array{0: string, 1: float} [গ্রেড, পয়েন্ট] */
    public function forPercent(float $pct): array
    {
        foreach ($this->rows as [$min, $grade, $point]) {
            if ($pct + 1e-9 >= $min) {
                return [$grade, $point];
            }
        }
        $last = $this->rows[array_key_last($this->rows)];

        return [$last[1], $last[2]];
    }

    /** মোট GPA থেকে লেটার গ্রেড */
    public function letterForGpa(float $gpa): string
    {
        $byPoint = $this->rows;
        usort($byPoint, static fn ($a, $b) => $b[2] <=> $a[2]);
        foreach ($byPoint as [, $grade, $point]) {
            if ($gpa + 1e-9 >= $point) {
                return $grade;
            }
        }

        return $this->failGrade();
    }

    public function failGrade(): string
    {
        return $this->rows[array_key_last($this->rows)][1];
    }
}
