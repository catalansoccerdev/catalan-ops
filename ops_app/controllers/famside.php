<?php
declare(strict_types=1);

/*
 * The 6B-style details sidebar on a family page: status, tariff, preferred days, DD, type, card.
 * Each control posts here with one field; the page reloads at the sidebar.
 */

const FAM_DAYS = ['Mon' => 'Monday', 'Tue' => 'Tuesday', 'Wed' => 'Wednesday', 'Thu' => 'Thursday', 'Fri' => 'Friday', 'SatAM' => 'Saturday (AM)', 'SatPM' => 'Saturday (PM)'];
const FAM_DD = ['None', 'CX', 'DD'];
const FAM_TYPES = ['OO', 'HT', 'AN'];

/** POST /families/{id}/side */
function families_side_save(int $id): void
{
    Auth::require();
    $f = Db::one('SELECT id, membership_status, pref_days, pay_type FROM families WHERE id = ?', [$id]) ?? not_found();
    $set = [];
    if (isset($_POST['status'])) {
        $s = mb_substr(trim((string) $_POST['status']), 0, 80);
        if ($s !== '') {
            $set['membership_status'] = $s;
        }
    }
    if (isset($_POST['tariff'])) {
        $set['tariff'] = mb_substr(trim((string) $_POST['tariff']), 0, 60) ?: null;
    }
    if (isset($_POST['toggle_day']) && isset(FAM_DAYS[(string) $_POST['toggle_day']])) {
        $days = array_filter(explode(',', (string) $f['pref_days']));
        $d = (string) $_POST['toggle_day'];
        $days = in_array($d, $days, true) ? array_diff($days, [$d]) : [...$days, $d];
        $days = array_values(array_filter(array_keys(FAM_DAYS), fn($k) => in_array($k, $days, true)));
        $set['pref_days'] = $days ? implode(',', $days) : null;
    }
    if (isset($_POST['dd']) && in_array((string) $_POST['dd'], FAM_DD, true)) {
        $set['dd_status'] = (string) $_POST['dd'];
    }
    if (isset($_POST['type']) && in_array((string) $_POST['type'], FAM_TYPES, true)) {
        $set['pay_type'] = $f['pay_type'] === $_POST['type'] ? null : (string) $_POST['type'];
    }
    if (isset($_POST['card'])) {
        $set['pays_card'] = (string) $_POST['card'] === '1' ? 1 : 0;
    }
    if ($set) {
        $sql = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($set)));
        Db::run("UPDATE families SET $sql, updated_at = NOW() WHERE id = ?", [...array_values($set), $id]);
        audit('family_details_changed', 'family', $id, $set);
    }
    redirect("/families/$id#side");
}

/** A family page form sent here keeps staff on the family page afterwards (only /families/… links are accepted). */
function fam_back(string $default): string
{
    $b = (string) input('back', '');
    return str_starts_with($b, '/families/') && !str_contains($b, '//') ? $b : $default;
}

/** POST /families/{id}/enrol — add one of the family's children to a class (same as the child page's Enrol). */
function families_enrol(int $id): void
{
    Auth::require();
    $childId = (int) input('child_id', 0);
    if (!$childId || (int) Db::value('SELECT family_id FROM children WHERE id = ?', [$childId]) !== $id) {
        flash('Pick one of this family\'s children.', 'bad');
        redirect("/families/$id#classes");
    }
    children_enrol($childId);
}
