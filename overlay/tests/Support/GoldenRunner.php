<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Services\Results\GradeScale;
use App\Services\Results\OptionalSubjectChoice;
use App\Services\Results\ResultCalculator;
use App\Services\Results\ResultRules;

/**
 * results_golden.json = আসল admitcard (Python) কোড চালিয়ে পাওয়া আউটপুট।
 * PHP পোর্ট প্রতিটি কেসে হুবহু (±1e-9) একই ফল দিতে হবে।
 */
final class GoldenRunner
{
    /** @return list<string> ব্যর্থতার তালিকা (ফাঁকা = সব পাস) */
    public static function run(string $fixture): array
    {
        $data = json_decode((string) file_get_contents($fixture), true, 512, JSON_THROW_ON_ERROR);
        $fails = [];
        $calc = new ResultCalculator();

        foreach ($data['cases'] as $i => $c) {
            $in = $c['input'];
            $r = $calc->studentResult(
                $in['main'], $in['opt'], $in['assess'], $in['exm'], $in['marks'],
                ResultRules::fromArray($in['rules']), new GradeScale($in['scale'])
            );
            $got = [
                'status' => $r['status'], 'gpa' => $r['gpa'], 'letter' => $r['letter'], 'bonus' => $r['bonus'],
                'total_got' => $r['total_got'], 'total_max' => $r['total_max'],
                'units' => self::units($r['units']), 'opt' => self::units($r['opt']), 'assess' => self::units($r['assess']),
                'best' => $r['best']['name'] ?? null,
            ];
            if (! self::same($c['expected'], $got)) {
                $fails[] = "result case #$i: expected " . json_encode($c['expected']) . ' got ' . json_encode($got);
            }
        }

        foreach ($data['rank_cases'] as $i => $c) {
            $got = $calc->rank($c['input']);
            $exp = [];
            foreach ($c['expected'] as $k => $v) {
                $exp[(int) $k] = $v;
            }
            ksort($exp);
            ksort($got);
            if ($exp !== $got) {
                $fails[] = "rank case #$i: expected " . json_encode($exp) . ' got ' . json_encode($got);
            }
        }

        foreach ($data['choice_cases'] as $i => $c) {
            $in = $c['input'];
            $got = OptionalSubjectChoice::validate($in['main'], $in['opts'], $in['pool'], $in['only4'], $in['picks'], $in['maxopt']);
            if ($got !== $c['expected']) {
                $fails[] = "choice case #$i: expected " . json_encode($c['expected']) . ' got ' . json_encode($got);
            }
        }

        foreach ($data['resolve_cases'] as $i => $c) {
            $in = $c['input'];
            [$chosen, $opts, $ok] = OptionalSubjectChoice::resolve(
                OptionalSubjectChoice::parseIds($in['main_ids']), OptionalSubjectChoice::parseIds($in['opt_ids']),
                $in['pool'], $in['only4'], $in['n']
            );
            if ($c['expected'] !== ['chosen' => $chosen, 'opts' => $opts, 'ok' => $ok]) {
                $fails[] = "resolve case #$i: expected " . json_encode($c['expected']) . ' got ' . json_encode(compact('chosen', 'opts', 'ok'));
            }
        }

        return $fails;
    }

    /** @param list<array<string, mixed>> $units */
    private static function units(array $units): array
    {
        return array_map(static fn ($u) => [
            'name' => $u['name'], 'codes' => $u['codes'], 'status' => $u['status'], 'grade' => $u['grade'],
            'gp' => $u['gp'], 'got' => $u['got'], 'max' => $u['max'], 'pct' => $u['pct'],
        ], $units);
    }

    private static function same(mixed $a, mixed $b): bool
    {
        if (is_array($a) && is_array($b)) {
            if (array_keys($a) !== array_keys($b)) {
                return false;
            }
            foreach ($a as $k => $v) {
                if (! self::same($v, $b[$k])) {
                    return false;
                }
            }

            return true;
        }
        if (is_numeric($a) && is_numeric($b)) {
            return abs((float) $a - (float) $b) < 1e-9;
        }

        return $a === $b;
    }
}
