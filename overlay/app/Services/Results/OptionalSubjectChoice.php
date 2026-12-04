<?php

declare(strict_types=1);

namespace App\Services\Results;

/**
 * ঐচ্ছিক বিষয়ের বাছাই (Main বনাম ৪র্থ/Optional) ও যাচাই। admitcard v1.5-1.6 থেকে পোর্ট করা।
 */
final class OptionalSubjectChoice
{
    /** "1,2,x" → [1, 2] */
    public static function parseIds(?string $text): array
    {
        $out = [];
        foreach (explode(',', $text ?? '') as $x) {
            $x = trim($x);
            if ($x !== '' && ctype_digit($x)) {
                $out[] = (int) $x;
            }
        }

        return $out;
    }

    /**
     * শিক্ষার্থীর সংরক্ষিত বাছাই ঠিক না থাকলে ডিফল্টে ফিরে যায়।
     *
     * @param  list<int>  $mainIds   সংরক্ষিত Main বাছাই
     * @param  list<int>  $optIds    সংরক্ষিত Optional বাছাই
     * @param  list<int>  $poolIds   গ্রুপের "choice" বিষয়
     * @param  list<int>  $only4Ids  শুধু ৪র্থ হওয়ার মতো বিষয়
     * @param  int  $n               কয়টি Main হতে হবে
     * @return array{0: list<int>, 1: list<int>, 2: bool} [main, optional, বাছাই-সঠিক-কি-না]
     */
    public static function resolve(array $mainIds, array $optIds, array $poolIds, array $only4Ids, int $n): array
    {
        $saved = array_values(array_filter($optIds, static fn ($i) => in_array($i, $poolIds, true) || in_array($i, $only4Ids, true)));
        $chosen = array_slice(array_values(array_filter($mainIds, static fn ($i) => in_array($i, $poolIds, true))), 0, $n);
        $ok = count($chosen) === $n;
        if (! $ok) {
            $chosen = array_slice(array_values(array_filter($poolIds, static fn ($i) => ! in_array($i, $saved, true))), 0, $n);
        }

        return [$chosen, array_values(array_filter($saved, static fn ($i) => ! in_array($i, $chosen, true))), $ok];
    }

    /**
     * ভর্তি/সম্পাদনার সময় বাছাই যাচাই।
     *
     * @return array{main: list<int>, opts: list<int>, error: string}
     */
    public static function validate(array $main, array $opts, array $poolIds, array $only4Ids, int $picks, int $maxOptional): array
    {
        $n = min($picks, count($poolIds));
        $main = array_values(array_unique($main));
        $opts = array_values(array_unique($opts));

        foreach ($main as $x) {
            if (! in_array($x, $poolIds, true)) {
                return ['main' => [], 'opts' => [], 'error' => 'A chosen subject does not belong to this group.'];
            }
        }
        foreach ($opts as $x) {
            if (! in_array($x, $poolIds, true) && ! in_array($x, $only4Ids, true)) {
                return ['main' => [], 'opts' => [], 'error' => 'A chosen subject does not belong to this group.'];
            }
        }
        if (count($main) !== $n) {
            return ['main' => [], 'opts' => [], 'error' => sprintf('Tick exactly %d Main subject(s) (you ticked %d).', $n, count($main))];
        }
        foreach ($opts as $x) {
            if (in_array($x, $main, true)) {
                return ['main' => [], 'opts' => [], 'error' => 'A subject cannot be both Main and Optional.'];
            }
        }
        if (count($opts) > $maxOptional) {
            return ['main' => [], 'opts' => [], 'error' => sprintf('At most %d Optional subject(s) can be ticked (you ticked %d).', $maxOptional, count($opts))];
        }

        return ['main' => $main, 'opts' => $opts, 'error' => ''];
    }
}
