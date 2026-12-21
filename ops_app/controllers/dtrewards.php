<?php
declare(strict_types=1);

/*
 * Dream Team cards in Ops (18 Nov 2026): each child's Dream Team, and the rewards they unlock.
 *
 * Children (/cards/children): find a child, or see who's collecting; one page per child with their cards, team rating,
 * Player of the Week cards, rewards and coins, for answering parents' questions.
 * Rewards (/cards/rewards): rewards waiting to be collected (e.g. a free football at camp), by reward and class, with a
 * CSV for emailing families before a camp ("your child has unlocked a reward, book camp to collect it"), a button to mark
 * one collected, and the ladder itself (rating milestones, names and prizes, and the full-series reward).
 * The rules live in cardsapp/dream.php, shared with the parents' app. Rewards are unlocked when the app or these pages
 * work out a child's rating, so opening the Rewards page brings everyone up to date first.
 * Prestige (18 Nov 2026): the Rewards page also opens Prestige at the end of a term (date, season name, bonus coins) and sets
 * the swaps an upgrade takes. Each milestone has an "after prestige" prize for children who've had it before.
 */

/** The class a child last came to (their latest register tick in a programme that isn't a camp). */
const DTR_CLASS_SQL = "(SELECT p.name FROM attendance a JOIN sessions s ON s.id = a.session_id JOIN programmes p ON p.id = s.programme_id
    WHERE a.child_id = ch.id AND a.attended = 1 AND p.type <> 'camp' ORDER BY s.session_date DESC LIMIT 1)";

/** Unlock any rewards children have reached (only children who have cards). */
function dtr_refresh_all(): void
{
    $pdo = Db::pdo();
    foreach (Db::all("SELECT DISTINCT child_id FROM dt_collection WHERE state = 'team'") as $r) {
        dtd_check_rewards($pdo, (int) $r['child_id']);
    }
}

/** GET /cards/children — find a child, or the children with the most cards. */
function dreamteam_children(): void
{
    dtc_require();
    $q = mb_substr(trim((string) input('q', '')), 0, 60);
    if ($q !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $rows = Db::all(
            "SELECT ch.id, ch.first_name, ch.last_name, f.name AS family_name,
                (SELECT COUNT(DISTINCT k.design_id) FROM dt_collection k WHERE k.child_id = ch.id AND k.state = 'team') AS cards
             FROM children ch LEFT JOIN families f ON f.id = ch.family_id
             WHERE CONCAT_WS(' ', ch.first_name, ch.last_name) LIKE ? ORDER BY ch.first_name, ch.last_name LIMIT 25",
            [$like]
        );
    } else {
        $rows = Db::all(
            "SELECT ch.id, ch.first_name, ch.last_name, f.name AS family_name, x.cards
             FROM (SELECT child_id, COUNT(DISTINCT design_id) AS cards FROM dt_collection WHERE state = 'team' GROUP BY child_id ORDER BY cards DESC LIMIT 50) x
             JOIN children ch ON ch.id = x.child_id LEFT JOIN families f ON f.id = ch.family_id
             ORDER BY x.cards DESC, ch.first_name"
        );
    }
    $pdo = Db::pdo();
    $min = dtd_min_cards($pdo);
    $s = dtcoin_settings($pdo);
    foreach ($rows as &$r) {
        $id = (int) $r['id'];
        $r['rating'] = (int) $r['cards'] > 0 ? dtd_rating(dtd_owned($pdo, $id), $min, dtd_formation($pdo, $id))['rating'] : null;
        $r['coins'] = dtcoin_balance($pdo, $id, $s);
        $r['to_collect'] = (int) Db::value("SELECT COUNT(*) FROM dt_rewards WHERE child_id = ? AND status = 'unlocked'", [$id]);
        $r['prestige'] = dtd_prestige_level($pdo, $id);
    }
    unset($r);
    $stats = Db::one(
        "SELECT (SELECT COUNT(DISTINCT child_id) FROM dt_collection) AS collectors,
                (SELECT COUNT(DISTINCT family_id) FROM dt_devices WHERE revoked_at IS NULL) AS families,
                (SELECT COUNT(*) FROM dt_rewards WHERE status = 'unlocked') AS to_collect,
                (SELECT COUNT(*) FROM dt_prestige) AS prestiges"
    ) ?? [];
    render('cards/children', compact('q', 'rows', 'stats') + ['title' => 'Children']);
}

/** GET /cards/children/{id} — one child's Dream Team. */
function dreamteam_child(int $id): void
{
    dtc_require();
    $child = dtc_child_or_404($id);
    $pdo = Db::pdo();
    $owned = dtd_owned($pdo, $id);
    $rating = dtd_rating($owned, dtd_min_cards($pdo), dtd_formation($pdo, $id));
    dtd_check_rewards($pdo, $id, $rating);
    $rewards = dtd_rewards($pdo, $id);
    $potwWaiting = dtd_potw_pending($pdo, $id);
    $potwLive = dtd_potw_live($pdo);
    $history = Db::all(
        'SELECT k.id, k.created_at, k.source, k.pack_slot, k.star_id, k.state, k.state_at, k.archived_level, k.trade_id,
            d.id AS design_id, d.name, d.version, d.rarity, d.overall, c.code, c.pack
         FROM dt_collection k JOIN dt_designs d ON d.id = k.design_id LEFT JOIN dt_codes c ON c.id = k.code_id
         WHERE k.child_id = ? ORDER BY k.id DESC LIMIT 300',
        [$id]
    );
    $prestige = dtd_prestige_status($pdo, $id, $rating);
    $pastTeams = dtd_past_teams($pdo, $id);
    $upgrades = dtd_upgrades_ready($pdo, $owned);
    $coins = dtcoin_balance($pdo, $id, dtcoin_settings($pdo));
    $className = Db::value('SELECT ' . DTR_CLASS_SQL . ' FROM children ch WHERE ch.id = ?', [$id]);
    $signedIn = (int) Db::value('SELECT COUNT(*) FROM dt_devices WHERE family_id = ? AND revoked_at IS NULL', [(int) $child['family_id']]);
    $collectable = dtd_collectable($pdo);
    render('cards/child', compact('child', 'owned', 'rating', 'rewards', 'potwWaiting', 'potwLive', 'history', 'coins', 'className', 'signedIn', 'collectable', 'prestige', 'pastTeams', 'upgrades')
        + ['title' => 'Dream Team: ' . $child['first_name']]);
}

/** GET /cards/rewards — rewards to collect, recently collected, and the ladder. */
function dreamteam_rewards(array $errors = [], ?array $form = null): void
{
    dtc_require();
    dtr_refresh_all();
    $reward = mb_substr(trim((string) input('reward', '')), 0, 40);
    $class = mb_substr(trim((string) input('class', '')), 0, 120);
    $rows = dtr_unclaimed($reward, $class);
    $all = dtr_unclaimed('', '');
    $rewardNames = array_values(array_unique(array_map(fn ($r) => (string) $r['reward'], $all)));
    $classNames = array_values(array_unique(array_filter(array_map(fn ($r) => (string) $r['class_name'], $all))));
    sort($rewardNames);
    sort($classNames);
    $collected = Db::all(
        "SELECT r.*, ch.first_name, ch.last_name, u.name AS claimed_by_name FROM dt_rewards r JOIN children ch ON ch.id = r.child_id
         LEFT JOIN users u ON u.id = r.claimed_by WHERE r.status = 'claimed' ORDER BY r.claimed_at DESC LIMIT 30"
    );
    $badges = Db::all("SELECT reward, COUNT(*) AS n FROM dt_rewards WHERE status = 'badge' GROUP BY reward ORDER BY n DESC");
    $ladder = dtd_ladder(Db::pdo());
    $prestige = dtd_prestige_settings(Db::pdo());
    $swaps = dtd_upgrade_swaps(Db::pdo());
    $levels = Db::all('SELECT level, COUNT(*) AS n FROM (SELECT child_id, MAX(level) AS level FROM dt_prestige GROUP BY child_id) x GROUP BY level ORDER BY level');
    $seasonCount = $prestige['from'] !== null ? (int) Db::value('SELECT COUNT(*) FROM dt_prestige WHERE season = ?', [$prestige['from']]) : 0;
    render('cards/rewards', compact('rows', 'reward', 'class', 'rewardNames', 'classNames', 'collected', 'badges', 'ladder', 'errors', 'form', 'prestige', 'swaps', 'levels', 'seasonCount')
        + ['title' => 'Rewards']);
}

/** Rewards waiting to be collected, with the child, family and the class they last came to. */
function dtr_unclaimed(string $reward, string $class): array
{
    $rows = Db::all(
        "SELECT r.*, ch.first_name, ch.last_name, ch.family_id, f.name AS family_name, f.email, f.email2, " . DTR_CLASS_SQL . " AS class_name
         FROM dt_rewards r JOIN children ch ON ch.id = r.child_id LEFT JOIN families f ON f.id = ch.family_id
         WHERE r.status = 'unlocked'" . ($reward !== '' ? ' AND r.reward = ?' : '') . '
         ORDER BY r.unlocked_at, r.id',
        $reward !== '' ? [$reward] : []
    );
    if ($class !== '') {
        $rows = array_values(array_filter($rows, fn ($r) => (string) $r['class_name'] === $class));
    }
    return $rows;
}

/** GET /cards/rewards/export — admin: the rewards to collect as a CSV (parent emails, for Mailchimp or an email before camp). */
function dreamteam_rewards_export(): void
{
    dtc_require_admin();
    $rows = dtr_unclaimed(mb_substr(trim((string) input('reward', '')), 0, 40), mb_substr(trim((string) input('class', '')), 0, 120));
    audit('dt_rewards_exported', null, null, ['rows' => count($rows)]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="dream-team-rewards-to-collect-' . date('Y-m-d') . '.csv"');
    header('Cache-Control: no-store, private');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Parent', 'Email', 'Email 2', 'Child first name', 'Child last name', 'Reward', 'Prize', 'Unlocked', 'Class', 'Prestige level']);
    foreach ($rows as $r) {
        fputcsv($out, [
            (string) $r['family_name'], (string) $r['email'], (string) $r['email2'], $r['first_name'], (string) $r['last_name'],
            $r['reward'], (string) $r['description'], date('d/m/Y', strtotime((string) $r['unlocked_at'])), (string) $r['class_name'], (int) $r['prestige'],
        ]);
    }
    fclose($out);
    exit;
}

/** POST /cards/rewards/{id}/collect — mark a reward collected (handed over), with an optional note. */
function dreamteam_reward_collect(int $id): void
{
    dtc_require();
    $r = Db::one('SELECT r.*, ch.first_name FROM dt_rewards r JOIN children ch ON ch.id = r.child_id WHERE r.id = ?', [$id]) ?? not_found();
    $back = (string) input('back', '') === 'child' ? '/cards/children/' . (int) $r['child_id'] : '/cards/rewards';
    if ($r['status'] !== 'unlocked') {
        flash('That reward isn’t waiting to be collected.', 'bad');
        redirect($back);
    }
    $note = mb_substr(trim((string) input('note', '')), 0, 255);
    Db::run("UPDATE dt_rewards SET status = 'claimed', claimed_at = NOW(), claimed_by = ?, claimed_note = ? WHERE id = ? AND status = 'unlocked'", [Auth::id(), $note !== '' ? $note : null, $id]);
    audit('dt_reward_collected', 'child', (int) $r['child_id'], ['reward' => $r['reward']]);
    flash($r['first_name'] . '’s ' . $r['reward'] . ' reward marked as collected.');
    redirect($back);
}

/** POST /cards/rewards/{id}/undo — put a reward marked collected by mistake back on the list. */
function dreamteam_reward_undo(int $id): void
{
    dtc_require();
    $r = Db::one('SELECT r.*, ch.first_name FROM dt_rewards r JOIN children ch ON ch.id = r.child_id WHERE r.id = ?', [$id]) ?? not_found();
    $back = (string) input('back', '') === 'child' ? '/cards/children/' . (int) $r['child_id'] : '/cards/rewards';
    if ($r['status'] === 'claimed') {
        Db::run("UPDATE dt_rewards SET status = 'unlocked', claimed_at = NULL, claimed_by = NULL, claimed_note = NULL WHERE id = ?", [$id]);
        audit('dt_reward_uncollected', 'child', (int) $r['child_id'], ['reward' => $r['reward']]);
        flash($r['first_name'] . '’s ' . $r['reward'] . ' is back on the list to collect.');
    }
    redirect($back);
}

/** POST /cards/rewards — admin: save the ladder (rating milestones, names, prizes) and the full-series reward. */
function dreamteam_rewards_save(): void
{
    dtc_require_admin();
    $errors = [];
    $steps = [];
    $ratings = (array) ($_POST['step_rating'] ?? []);
    $names = (array) ($_POST['step_name'] ?? []);
    $prizes = (array) ($_POST['step_prize'] ?? []);
    $prizes2 = (array) ($_POST['step_prize2'] ?? []);
    foreach ($ratings as $i => $raw) {
        $raw = trim((string) $raw);
        $name = mb_substr(trim((string) ($names[$i] ?? '')), 0, 40);
        $prize = mb_substr(trim((string) ($prizes[$i] ?? '')), 0, 160);
        $prize2 = mb_substr(trim((string) ($prizes2[$i] ?? '')), 0, 160);
        if ($raw === '' && $name === '' && $prize === '' && $prize2 === '') {
            continue; // an empty row: removed, or the spare row left blank
        }
        if (!ctype_digit($raw) || (int) $raw < 1 || (int) $raw > 99) {
            $errors['step_' . $i] = 'A team rating from 1 to 99.';
        } elseif ($name === '') {
            $errors['step_' . $i] = 'Give this milestone a name, e.g. Gold Squad.';
        } elseif (isset($steps[(int) $raw])) {
            $errors['step_' . $i] = 'Two milestones have the rating ' . (int) $raw . '.';
        }
        $steps[(int) $raw] = ['rating' => (int) $raw, 'name' => $name, 'prize' => $prize, 'prize2' => $prize2];
    }
    ksort($steps);
    $set = [
        'on' => input('set_on', '') === '1',
        'name' => mb_substr(trim((string) input('set_name', '')), 0, 30),
        'prize' => mb_substr(trim((string) input('set_prize', '')), 0, 160),
    ];
    if ($set['on'] && $set['name'] === '') {
        $errors['set'] = 'Give the full-series reward a name, e.g. Legend status.';
    }
    if ($errors) {
        flash('Nothing saved yet. Check the boxes marked in red.', 'bad');
        dreamteam_rewards($errors, $_POST);
        return;
    }
    dtc_set('dt_reward_ladder', (string) json_encode(['steps' => array_values($steps), 'set' => $set], JSON_UNESCAPED_UNICODE));
    audit('dt_reward_ladder', null, null, ['steps' => array_values($steps), 'set' => $set]);
    flash('Reward ladder saved. Children who already reach a new milestone get it the next time their team is worked out.');
    redirect('/cards/rewards#ladder');
}

/** POST /cards/prestige — admin: open Prestige at the end of a term, name the season, set the bonus coins and upgrade swaps. */
function dreamteam_prestige_save(): void
{
    dtc_require_admin();
    $from = trim((string) input('prestige_from', ''));
    $name = mb_substr(trim((string) input('prestige_name', '')), 0, 60);
    $coins = trim((string) input('prestige_coins', ''));
    $swaps = trim((string) input('swaps', ''));
    $errors = [];
    if ($from !== '') {
        $dt = DateTime::createFromFormat('Y-m-d', $from);
        if (!$dt || $dt->format('Y-m-d') !== $from) {
            $errors[] = 'Pick the date Prestige opens, or leave it blank to keep it closed.';
        }
    }
    if (!ctype_digit($coins) || (int) $coins > 100000) {
        $errors[] = 'Bonus coins: a whole number (0 for none).';
    }
    if (!ctype_digit($swaps) || (int) $swaps < 1 || (int) $swaps > 20) {
        $errors[] = 'Swaps for an upgrade: a number from 1 to 20.';
    }
    if ($errors) {
        flash('Nothing saved yet. ' . implode(' ', $errors), 'bad');
        redirect('/cards/rewards#prestige');
    }
    dtc_set('dt_prestige_from', $from);
    dtc_set('dt_prestige_name', $name);
    dtc_set('dt_prestige_coins', (string) (int) $coins);
    dtc_set('dt_upgrade_swaps', (string) (int) $swaps);
    audit('dt_prestige_settings', null, null, ['from' => $from, 'name' => $name, 'coins' => (int) $coins, 'swaps' => (int) $swaps]);
    flash($from === '' ? 'Saved. Prestige is closed.' : ($from <= date('Y-m-d') ? 'Saved. Prestige is open now: children with a full eleven see the button on their team page.' : 'Saved. Prestige opens on ' . fdate($from) . '.'));
    redirect('/cards/rewards#prestige');
}
