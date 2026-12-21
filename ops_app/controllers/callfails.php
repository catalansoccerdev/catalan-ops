<?php
declare(strict_types=1);

/*
 * Failed contact count (5 Nov 2026), like 6B's "3 fails": how many of a family's most recent calls in a row
 * didn't get through (Failed, Dodged or Left message). It resets as soon as a call connects. Shown as a badge next
 * to the latest call on the family page, the Families list and the sales dashboard lists.
 */

const CALL_FAIL_OUTCOMES = ['Failed', 'Dodged', 'Left message'];

/** family_id => failed calls in a row (latest first), for many families at once. */
function call_fail_streaks(array $familyIds): array
{
    static $cache = [];
    $ids = array_values(array_diff(array_unique(array_filter(array_map('intval', $familyIds))), array_keys($cache)));
    foreach (array_chunk($ids, 500) as $chunk) {
        foreach ($chunk as $id) {
            $cache[$id] = 0;
        }
        $done = [];
        foreach (Db::all('SELECT family_id, outcome FROM calls WHERE family_id IN (' . implode(',', $chunk) . ') ORDER BY family_id, called_at DESC, id DESC') as $c) {
            $fid = (int) $c['family_id'];
            if (isset($done[$fid])) {
                continue;
            }
            if (in_array($c['outcome'], CALL_FAIL_OUTCOMES, true)) {
                $cache[$fid]++;
            } else {
                $done[$fid] = true;
            }
        }
    }
    $out = [];
    foreach ($familyIds as $id) {
        $out[(int) $id] = $cache[(int) $id] ?? 0;
    }
    return $out;
}

function call_fail_streak(int $familyId): int
{
    return call_fail_streaks([$familyId])[$familyId] ?? 0;
}

/** Red badge at 3 or more ("time waster"), amber for 1–2, nothing when the last call got through. */
function call_fail_badge(int $n): string
{
    if ($n < 1) {
        return '';
    }
    return '<span class="badge ' . ($n >= 3 ? 'bad' : 'warn') . '" title="No answer on the last ' . $n . ' call' . ($n === 1 ? '' : 's') . ' in a row">'
        . $n . ' fail' . ($n === 1 ? '' : 's') . '</span>';
}
