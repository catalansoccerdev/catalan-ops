<?php
declare(strict_types=1);

/*
 * Out-of-area check for Meta leads (30 Nov 2026).
 * A Meta lead whose postcode district isn't in the areas we cover (Admin → Meta leads), or who answers the
 * form question saying Goals Leeds is too far, is tagged OUT OF AREA and the note says why.
 * A lead with no postcode (or one that doesn't look like a UK postcode) is never flagged on postcode alone.
 * Called from meta_process_lead() and admin_meta_save() in controllers/meta.php.
 */

const META_AREA_DEFAULT = 'LS1-LS21, LS25-LS28';

/** The postcode areas we cover, as typed in Admin → Meta leads (default: the Leeds LS districts). */
function meta_area_postcodes(): string
{
    $v = trim((string) bk_get('meta_area_postcodes'));
    return $v !== '' ? $v : META_AREA_DEFAULT;
}

/** "LS1-LS21, LS25-28, BD11, WF" → [['LS', 1, 21], ['LS', 25, 28], ['BD', 11, 11], ['WF', 0, 99]]. */
function meta_area_rules(string $list): array
{
    $rules = [];
    foreach (preg_split('/[\s,;]+/', strtoupper($list)) ?: [] as $part) {
        if ($part === '' || !preg_match('/^([A-Z]{1,2})(\d{1,2})?(?:-(?:[A-Z]{1,2})?(\d{1,2}))?$/', $part, $m)) {
            continue;
        }
        if (!isset($m[2]) || $m[2] === '') {
            $rules[] = [$m[1], 0, 99];
            continue;
        }
        $lo = (int) $m[2];
        $hi = isset($m[3]) && $m[3] !== '' ? (int) $m[3] : $lo;
        $rules[] = [$m[1], min($lo, $hi), max($lo, $hi)];
    }
    return $rules;
}

/** The rules written back tidily, e.g. "LS1-LS21, LS25-LS28, BD11". */
function meta_area_tidy(array $rules): string
{
    return implode(', ', array_map(function (array $r): string {
        [$area, $lo, $hi] = $r;
        if ($lo === 0 && $hi === 99) {
            return $area;
        }
        return $lo === $hi ? $area . $lo : $area . $lo . '-' . $area . $hi;
    }, $rules));
}

/** Area letters and district number of a UK postcode ("ls4 2aw" → ['LS', 4]); null if it doesn't look like one. */
function meta_area_district(string $postcode): ?array
{
    $p = (string) preg_replace('/[^A-Z0-9]/', '', strtoupper($postcode));
    if (preg_match('/^([A-Z]{1,2})(\d{1,2})[A-Z]?\d[A-Z]{2}$/', $p, $m)) {
        return [$m[1], (int) $m[2]];
    }
    if (preg_match('/^([A-Z]{1,2})(\d{1,2})[A-Z]?$/', $p, $m)) {
        return [$m[1], (int) $m[2]];
    }
    return null;
}

/**
 * Why this lead looks out of area ('' = it doesn't).
 * $d is the result of meta_lead_fields(): the "is Goals Leeds close enough" answer arrives in $d['extra'].
 */
function meta_area_check(string $postcode, array $d = []): string
{
    $why = [];
    $dist = trim($postcode) !== '' ? meta_area_district($postcode) : null;
    $rules = meta_area_rules(meta_area_postcodes());
    if ($dist && $rules) {
        $in = false;
        foreach ($rules as [$area, $lo, $hi]) {
            if ($dist[0] === $area && $dist[1] >= $lo && $dist[1] <= $hi) {
                $in = true;
                break;
            }
        }
        if (!$in) {
            $why[] = 'postcode ' . strtoupper(trim($postcode)) . ' is outside the areas we cover';
        }
    }
    foreach ($d['extra'] ?? [] as $q => $a) {
        $q2 = strtolower(str_replace('_', ' ', (string) $q));
        $a2 = strtolower(trim(str_replace('_', ' ', (string) $a)));
        if (preg_match('/goals|kirkstall|close enough|too far|travel|venue/', $q2) && preg_match('/too far|^no\b/', $a2)) {
            $why[] = 'said Goals Leeds is too far for them';
            break;
        }
    }
    return implode('; ', $why);
}

/** POST /admin/meta with action=area: save the postcode areas we cover. */
function meta_area_save(): void
{
    $raw = trim((string) input('areas', ''));
    $rules = meta_area_rules($raw);
    if ($raw !== '' && !$rules) {
        flash('Couldn\'t read those postcode areas. Use something like: LS1-LS21, LS25-LS28, BD11', 'bad');
        return;
    }
    $tidy = $raw === '' ? '' : meta_area_tidy($rules);
    bk_set('meta_area_postcodes', $tidy);
    audit('meta_area_saved', null, null, ['areas' => $tidy ?: META_AREA_DEFAULT]);
    flash('Out-of-area check saved. Areas we cover: ' . ($tidy ?: META_AREA_DEFAULT) . '.');
}
