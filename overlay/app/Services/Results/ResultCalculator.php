<?php

declare(strict_types=1);

namespace App\Services\Results;

/**
 * বাংলাদেশ বোর্ড-ধাঁচের ফলাফল ইঞ্জিন (GPA, ৪র্থ বিষয়, pair বিষয়, পজিশন)।
 * admitcard v2.4.1 (app.py) থেকে পোর্ট করা; আসল কোডের আউটপুটের সাথে গোল্ডেন ফিক্সচারে মেলানো আছে।
 *
 * এই ক্লাস ডাটাবেস/Laravel-এ নির্ভর করে না। সাধারণ অ্যারে ইনপুট নেয়:
 *   বিষয়:   ['id' => int, 'code' => string, 'name' => string, 'pair' => string]
 *   $exm:    [subjectId => ['inc' => 0|1, 'cq' => x, 'mcq' => x, 'pr' => x]]   (এই পরীক্ষার পূর্ণমান)
 *   $marks:  [subjectId => ['cq' => ?x, 'mcq' => ?x, 'pr' => ?x, 'absent' => bool] | null]
 */
final class ResultCalculator
{
    private const PARTS = ['cq' => 'CQ', 'mcq' => 'MCQ', 'pr' => 'PR'];

    /** .5 হলে উপরে (half up) */
    public static function roundHalfUp(float $x): int
    {
        return (int) ($x + 0.5 + 1e-9);
    }

    public static function passMin(float $max, float $pct): int
    {
        return $max > 0 ? self::roundHalfUp($max * $pct / 100.0) : 0;
    }

    /**
     * একজন শিক্ষার্থীর একটি পত্রের মূল্যায়ন।
     *
     * @param  array<string, mixed>  $max  ['cq' =>, 'mcq' =>, 'pr' =>] পূর্ণমান (0 = এই অংশ নেই)
     * @param  array<string, mixed>|null  $mk
     * @return array<string, mixed>
     */
    public function evaluatePaper(array $max, ?array $mk, ResultRules $rules, GradeScale $scale): array
    {
        $parts = [];
        $totalMax = 0.0;
        $got = 0.0;
        $absent = $mk !== null && ! empty($mk['absent']);
        $missing = false;

        foreach (self::PARTS as $key => $label) {
            $mx = (float) ($max[$key] ?? 0);
            if ($mx <= 0) {
                continue;
            }
            $v = $mk[$key] ?? null;
            $v = $v === null ? null : (float) $v;
            if ($v === null && ! $absent) {
                $missing = true;
            }
            $totalMax += $mx;
            $got += $v ?? 0.0;
            $parts[] = [
                'key' => $key, 'label' => $label, 'max' => $mx, 'got' => $v,
                'ok' => $v !== null && $v + 1e-9 >= self::passMin($mx, $rules->passPct),
            ];
        }

        $r = [
            'parts' => $parts, 'max' => $totalMax, 'got' => $got,
            'pct' => $totalMax ? $got / $totalMax * 100 : 0.0, 'absent' => $absent,
        ];

        if ($missing) {
            return $r + ['status' => 'MISSING', 'grade' => '', 'gp' => 0.0];
        }
        if ($absent) {
            return $r + ['status' => 'ABS', 'grade' => 'ABS', 'gp' => 0.0];
        }

        $partFailed = $rules->partPass && count(array_filter($parts, static fn ($p) => ! $p['ok'])) > 0;
        $bad = $partFailed || $got + 1e-9 < self::passMin($totalMax, $rules->passPct);
        if ($bad) {
            return $r + ['status' => 'FAIL', 'grade' => 'F', 'gp' => 0.0];
        }
        [$g, $p] = $scale->forPercent($r['pct']);

        return $r + ['status' => 'OK', 'grade' => $g, 'gp' => $p];
    }

    /**
     * একই pair key-র পত্রগুলো (বাংলা ১ম+২য়) একটি বিষয়ে মিলিয়ে ফেলে।
     *
     * @param  list<array{subject: array<string, mixed>, result: array<string, mixed>}>  $rows
     * @return list<array<string, mixed>>
     */
    public function makeUnits(array $rows, ResultRules $rules, GradeScale $scale): array
    {
        $units = [];
        $byPair = [];
        foreach ($rows as $row) {
            $sub = $row['subject'];
            $key = trim((string) ($sub['pair'] ?? ''));
            if ($key !== '' && isset($byPair[$key])) {
                $units[$byPair[$key]]['rows'][] = $row;

                continue;
            }
            $units[] = ['name' => $key !== '' ? $key : $sub['name'], 'rows' => [$row]];
            if ($key !== '') {
                $byPair[$key] = array_key_last($units);
            }
        }

        foreach (array_keys($units) as $i) {
            $u = $units[$i];
            $rs = array_map(static fn ($row) => $row['result'], $u['rows']);
            $u['codes'] = implode(' + ', array_map(static fn ($row) => (string) $row['subject']['code'], $u['rows']));
            $u['got'] = array_sum(array_column($rs, 'got'));
            $u['max'] = array_sum(array_column($rs, 'max'));
            $u['pct'] = $u['max'] ? $u['got'] / $u['max'] * 100 : 0.0;
            $statuses = array_column($rs, 'status');

            if (in_array('MISSING', $statuses, true)) {
                $u += ['status' => 'MISSING', 'grade' => '', 'gp' => 0.0];
            } elseif (in_array('ABS', $statuses, true)) {
                $u += ['status' => 'ABS', 'grade' => 'ABS', 'gp' => 0.0];
            } else {
                if (count($rs) > 1 && ! $rules->pairEach) {
                    $fail = $u['got'] + 1e-9 < self::passMin((float) $u['max'], $rules->passPct);
                } else {
                    $fail = in_array('FAIL', $statuses, true);
                }
                if ($fail) {
                    $u += ['status' => 'FAIL', 'grade' => 'F', 'gp' => 0.0];
                } else {
                    [$g, $p] = $scale->forPercent($u['pct']);
                    $u += ['status' => 'OK', 'grade' => $g, 'gp' => $p];
                }
            }
            $units[$i] = $u;
        }

        return $units;
    }

    /**
     * একজন শিক্ষার্থীর মোট ফলাফল (GPA ও পাস/ফেল)।
     *
     * @param  list<array<string, mixed>>  $main     মূল বিষয় (বাধ্যতামূলক + Main হিসেবে বাছা ঐচ্ছিক)
     * @param  list<array<string, mixed>>  $optional ৪র্থ/অতিরিক্ত বিষয়
     * @param  list<array<string, mixed>>  $assess   ধারাবাহিক মূল্যায়নের বিষয়
     * @param  array<int|string, array<string, mixed>>  $exm
     * @param  array<int|string, array<string, mixed>|null>  $marks
     * @return array<string, mixed>
     */
    public function studentResult(
        array $main,
        array $optional,
        array $assess,
        array $exm,
        array $marks,
        ResultRules $rules,
        GradeScale $scale
    ): array {
        $rowsFor = function (array $list) use ($exm, $marks, $rules, $scale): array {
            $out = [];
            foreach ($list as $sub) {
                if (! self::taken($exm, $sub)) {
                    continue;
                }
                $out[] = [
                    'subject' => $sub,
                    'result' => $this->evaluatePaper($exm[$sub['id']], $marks[$sub['id']] ?? null, $rules, $scale),
                ];
            }

            return $out;
        };

        $mrows = $rowsFor($main);
        $orows = $rowsFor($optional);
        $arows = $rowsFor($assess);
        if ($rules->assessInGpa) {
            $mrows = array_merge($mrows, $arows);
            $arows = [];
        }

        $units = $this->makeUnits($mrows, $rules, $scale);
        $ounits = $this->makeUnits($orows, $rules, $scale);
        $aunits = $this->makeUnits($arows, $rules, $scale);

        $best = null;
        foreach ($ounits as $u) {
            if ($u['status'] === 'OK' && ($best === null || $u['gp'] > $best['gp'])) {
                $best = $u;
            }
        }

        $res = [
            'units' => $units, 'opt' => $ounits, 'assess' => $aunits, 'best' => $best, 'bonus' => 0.0,
            'total_got' => array_sum(array_column($units, 'got')),
            'total_max' => array_sum(array_column($units, 'max')),
        ];

        $bad = static fn (array $list): bool => count(array_filter(
            $list,
            static fn ($u) => in_array($u['status'], ['FAIL', 'ABS'], true)
        )) > 0;

        if (! $units) {
            return $res + ['status' => 'NO SUBJECTS', 'gpa' => null, 'letter' => ''];
        }
        if (in_array('MISSING', array_column($units, 'status'), true)) {
            return $res + ['status' => 'INCOMPLETE', 'gpa' => null, 'letter' => ''];
        }
        if ($bad($units) || ($rules->fourthFailFails && $bad($ounits))) {
            return $res + ['status' => 'FAIL', 'gpa' => 0.0, 'letter' => $scale->failGrade()];
        }

        $bonus = $best ? max(0.0, $best['gp'] - $rules->fourthBase) : 0.0;
        $g = min($rules->gpaCap, (array_sum(array_column($units, 'gp')) + $bonus) / count($units));
        $g = $rules->gpaRound === 'trunc'
            ? (int) ($g * 100 + 1e-9) / 100.0
            : self::roundHalfUp($g * 100) / 100.0;
        $res['bonus'] = $bonus;

        return $res + ['status' => 'PASS', 'gpa' => $g, 'letter' => $scale->letterForGpa($g)];
    }

    /**
     * পজিশন (মেরিট): GPA বেশি, তারপর মোট নম্বর বেশি; সমান হলে একই পজিশন।
     *
     * @param  list<array{id: int, status: string, gpa: float|null, total_got: float|int}>  $results
     * @return array<int, int> [শিক্ষার্থীর id => পজিশন]
     */
    public function rank(array $results): array
    {
        $ok = array_values(array_filter($results, static fn ($r) => $r['status'] === 'PASS'));
        usort($ok, static fn ($a, $b) => [$b['gpa'], $b['total_got']] <=> [$a['gpa'], $a['total_got']]);

        $pos = [];
        $last = null;
        $rank = 0;
        foreach ($ok as $i => $r) {
            $key = [$r['gpa'], $r['total_got']];
            if ($key != $last) {
                $rank = $i + 1;
                $last = $key;
            }
            $pos[$r['id']] = $rank;
        }

        return $pos;
    }

    /** @param array<int|string, array<string, mixed>> $exm */
    public static function taken(array $exm, array $sub): bool
    {
        $e = $exm[$sub['id']] ?? null;

        return $e !== null && ! empty($e['inc'])
            && ((float) ($e['cq'] ?? 0) + (float) ($e['mcq'] ?? 0) + (float) ($e['pr'] ?? 0)) > 0;
    }
}
