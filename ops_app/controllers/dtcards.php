<?php
declare(strict_types=1);

/*
 * Catalan Dream Team cards (14 Nov 2026): the Ops side of the collectible class cards.
 * Card designs (the catalogue), print batches of unique single-use codes, the printer file and a code lookup.
 * Tables come from migrations/039_dream_team_cards.sql (dt_ prefix, never confused with card payments).
 * Parents claim cards in the cards app (www.catalansoccer.com/cards): a claim fills
 * dt_codes.claimed_child_id and adds a row to dt_collection. A pack code (dt_codes.pack, migration 042)
 * adds one row per card, picked when it's claimed, numbered by dt_collection.pack_slot.
 * Coins (migration 043, 14 Nov 2026): each child earns coins from registers and camps and spends them on packs in the app.
 * The sums live in cardsapp/coins.php, shared with the app. Cards > Coins sets the amounts and pack odds, and shows a child's coins.
 * Player versions (migration 044, 18 Nov 2026): each card belongs to a player (dt_players); "Add another version" makes a
 * new card for the same player with its own rarity, stats and version title. Renaming one version renames them all.
 * The rating, Player of the Week cards and rewards live in cardsapp/dream.php (shared with the app); the Children and
 * Rewards pages are in controllers/dtrewards.php, bulk upload in controllers/dtimport.php.
 * Upgrades and Prestige (migration 047, 18 Nov 2026): cards traded in for an upgrade or archived at Prestige stay in
 * dt_collection with another state, so they can't be taken back. Coins and Player of the Week cards wait for the switch on
 * Cards > Coins; every child starts with the starter coins set there.
 */

require_once APP_ROOT . '/cardsapp/coins.php';
require_once APP_ROOT . '/cardsapp/dream.php';
require_once APP_ROOT . '/cardsapp/coach.php'; // coaches' own Dream Teams (4 Dec 2026)
require_once APP_ROOT . '/cardsapp/match.php'; // matches against the coaches' teams (5 Dec 2026)
require_once APP_ROOT . '/cardsapp/games.php'; // daily challenges: reward, penalties, prediction, quiz (7 Dec 2026)
require_once APP_ROOT . '/cardsapp/cup.php'; // the Catalan Champions Cup (17 Dec 2026)

const DTC_ALPHABET = 'ABCDEFGHJKMNPQRTUVWXY346789'; // same letters as gift vouchers: no 0/O, 1/I/L, 2/Z, 5/S
const DTC_POSITIONS = [
    'GK' => 'GK',
    'RB' => 'DEF', 'CB' => 'DEF', 'LB' => 'DEF', 'RWB' => 'DEF', 'LWB' => 'DEF',
    'CDM' => 'MID', 'CM' => 'MID', 'CAM' => 'MID', 'RM' => 'MID', 'LM' => 'MID',
    'RW' => 'FWD', 'LW' => 'FWD', 'CF' => 'FWD', 'ST' => 'FWD',
];
const DTC_LINES = ['GK' => 'Goalkeepers', 'DEF' => 'Defenders', 'MID' => 'Midfielders', 'FWD' => 'Forwards'];
const DTC_ERAS = ['current' => 'Current', 'icon' => 'Icon', 'legend' => 'Legend'];
const DTC_RARITIES = ['common' => 'Common', 'rare' => 'Rare', 'elite' => 'Elite', 'legend' => 'Legend', 'potw' => 'Player of the Week', 'ballon' => 'Ballon d’Or'];
const DTC_SPECIAL = ['potw', 'ballon']; // cards never printed: the digital Player of the Week cards and Ballon d'Or (only from Legend packs)
const DTC_STATUSES = ['draft' => 'Draft', 'live' => 'Live', 'retired' => 'Retired'];
const DTC_STATS = ['pace' => 'PAC', 'shooting' => 'SHO', 'passing' => 'PAS', 'dribbling' => 'DRI', 'defending' => 'DEF', 'physical' => 'PHY'];
// Goalkeepers use the same six columns for diving, handling, kicking, reflexes, speed and positioning (24 Nov 2026)
const DTC_STATS_GK = ['pace' => 'DIV', 'shooting' => 'HAN', 'passing' => 'KIC', 'dribbling' => 'REF', 'defending' => 'SPD', 'physical' => 'POS'];

/** The six stat labels for a card (a dt_designs row or the form's values): goalkeepers get their own. */
function dtc_stat_labels(array $d): array
{
    return (string) ($d['position'] ?? '') === 'GK' ? DTC_STATS_GK : DTC_STATS;
}
const DTC_CODE_STATES = ['unclaimed' => 'Not claimed', 'claimed' => 'Claimed', 'void' => 'Cancelled'];
// Suggested copies of each card per print run, by rarity: rarer cards are printed in smaller numbers (print runs of single cards, before 1 Dec 2026)
const DTC_RARITY_COPIES = ['common' => 20, 'rare' => 8, 'elite' => 3, 'legend' => 1];
// Print runs by player (1 Dec 2026): every printed card of a player looks the same and the version is picked when it's scanned.
// Suggested copies of each player, by how many versions they have (about what the single-card print runs gave each player).
const DTC_TIER_COPIES = [3 => 12, 2 => 20, 1 => 20];
const DTC_TIER_NAMES = [3 => 'Players with 3 versions', 2 => 'Players with 2 versions', 1 => 'Players with 1 version'];
// Printed Player of the Week cards (3 Dec 2026): a guaranteed Prime or Legend, so only players with 2 or more versions
const DTC_POTW_COPIES = [3 => 17, 2 => 17, 1 => 0];
const DTC_MAX_BATCH = 20000;
// Packs (14 Nov 2026): one code opens several cards, picked in the cards app when it's claimed
const DTC_PACK_DEFAULT = ['common', 'rare', 'legend'];
const DTC_MAX_PACKS = 5000;

/*
 * Who can open Cards in Ops (Matt, 14 Nov 2026: only Ben Thornton and Ollie Clarke).
 * The user ids are kept in setting dt_access_users (set first by migration 040) and changed on the Cards page.
 */
function dtc_access_ids(): array
{
    $raw = (string) Db::value("SELECT v FROM settings WHERE k = 'dt_access_users'");
    return array_values(array_unique(array_filter(array_map('intval', explode(',', $raw)))));
}

function dtc_can(): bool
{
    static $can = null;
    if ($can === null) {
        $id = Auth::id();
        try {
            $can = $id !== null && in_array((int) $id, dtc_access_ids(), true);
        } catch (Throwable) {
            $can = false;
        }
    }
    return $can;
}

function dtc_require(): void
{
    Auth::require();
    if (!dtc_can()) {
        http_response_code(403);
        render('cards/denied', ['title' => 'Dream Team cards']);
        exit;
    }
}

function dtc_require_admin(): void
{
    Auth::requireAdmin();
    dtc_require();
}

/** POST /cards/access — admin with Cards access: choose which logins can open Cards. */
function dreamteam_access_save(): void
{
    dtc_require_admin();
    $ids = array_map('intval', (array) ($_POST['users'] ?? []));
    $ids[] = (int) Auth::id(); // never lock yourself out
    $valid = array_map(fn ($r) => (int) $r['id'], Db::all('SELECT id FROM users WHERE active = 1'));
    $ids = array_values(array_unique(array_intersect($ids, $valid)));
    sort($ids);
    Db::run(
        "INSERT INTO settings (k, v) VALUES ('dt_access_users', ?) ON DUPLICATE KEY UPDATE v = VALUES(v)",
        [implode(',', $ids)]
    );
    audit('dt_access_changed', null, null, ['users' => $ids]);
    flash('Saved who can open Cards.');
    redirect('/cards#access');
}

/** Where the cards app lives; each printed QR code opens <app>/c/<code>. */
function dtc_app_url(): string
{
    return rtrim(setting('dt_app_url', 'https://cards.catalansoccer.com'), '/');
}

function dtc_qr_url(string $code): string
{
    return dtc_app_url() . '/c/' . $code;
}

function dtc_img_dir(): string
{
    $dir = APP_ROOT . '/storage/dtcards';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    return $dir;
}

/**
 * Tidy a typed code. Printed cards (from 3 Dec 2026) have short codes: "k7p 4qm", "K7P4QM" and "K7P-4QM" all become K7P-4QM.
 * Older and coin-shop codes are longer: "dt 7k4p q9xm", "7K4PQ9XM" and "DT-7K4P-Q9XM" all become DT-7K4P-Q9XM.
 */
function dtc_norm(string $code): string
{
    $c = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    if (strlen($c) === 6) {
        return substr($c, 0, 3) . '-' . substr($c, 3, 3);
    }
    if (strlen($c) === 8) {
        $c = 'DT' . $c;
    }
    if (strlen($c) === 10 && str_starts_with($c, 'DT')) {
        return 'DT-' . substr($c, 2, 4) . '-' . substr($c, 6, 4);
    }
    return $c;
}

// Letter runs a printed code must never show (children's cards): checked in the code with and without its dash
const DTC_CODE_BLOCK = ['FUK', 'FUC', 'FCK', 'FUQ', 'FAG', 'CUM', 'CUN', 'CNT', 'KKK', 'GAY', 'JEW', 'TWAT', 'WANK', 'WNK', 'DAMN', 'CRAP', 'BUM', 'PUKE', 'POX', 'NUT'];

/**
 * A new random code for a printed card: 6 characters in two groups, like K7P-4QM (3 Dec 2026: short, so children can type
 * it quickly), from letters and numbers that can't be mixed up, never spelling anything rude. 27^6 is 387 million codes,
 * and the app stops a family after a handful of wrong codes, so they can't be guessed.
 */
function dtc_random_code(): string
{
    $n = strlen(DTC_ALPHABET);
    do {
        $c = '';
        for ($i = 0; $i < 6; $i++) {
            $c .= DTC_ALPHABET[random_int(0, $n - 1)];
        }
        $bad = false;
        foreach (DTC_CODE_BLOCK as $w) {
            if (str_contains($c, $w)) {
                $bad = true;
                break;
            }
        }
    } while ($bad);
    return substr($c, 0, 3) . '-' . substr($c, 3, 3);
}

function dtc_design_or_404(int $id): array
{
    return Db::one('SELECT * FROM dt_designs WHERE id = ?', [$id]) ?? not_found();
}

/** Series names with how many cards each has, oldest first. */
function dtc_series(): array
{
    return Db::all('SELECT series, COUNT(*) AS n, MAX(card_no) AS top FROM dt_designs GROUP BY series ORDER BY MIN(id)');
}

/** Cards that can go in a print run: Draft or Live. Player of the Week cards are listed but left out unless a number is typed for them. */
function dtc_printable(string $series): array
{
    return Db::all(
        "SELECT * FROM dt_designs WHERE series = ? AND status IN ('draft', 'live') ORDER BY card_no",
        [$series]
    );
}

/**
 * The players that can go in a print run by player (1 Dec 2026), in front-number order: each player with at least one Draft
 * or Live card in the series that isn't Player of the Week or Ballon d'Or. The front number is the player's place in the
 * series by their first card number (Matt's print list 01, 02, ...). Each row: player_id, no, name, position, base (the
 * card whose finished front is printed), versions (Draft and Live versions, most common first) and tier (1, 2 or 3).
 */
function dtc_print_players(string $series): array
{
    $byPlayer = [];
    foreach (Db::all(
        "SELECT * FROM dt_designs WHERE series = ? AND player_id IS NOT NULL AND rarity NOT IN ('potw', 'ballon') ORDER BY card_no",
        [$series]
    ) as $d) {
        $byPlayer[(int) $d['player_id']][] = $d; // players come in the order of their first card number
    }
    $rank = DTD_RANK;
    $out = [];
    $no = 0;
    foreach ($byPlayer as $pid => $cards) {
        $no++; // a player with only Retired cards keeps their number, so later front numbers don't move
        $versions = array_values(array_filter($cards, fn ($v) => in_array((string) $v['status'], ['draft', 'live'], true)));
        if (!$versions) {
            continue;
        }
        usort($versions, fn ($a, $b) => [$rank[$a['rarity']] ?? 9, (int) $a['overall'], (int) $a['card_no']] <=> [$rank[$b['rarity']] ?? 9, (int) $b['overall'], (int) $b['card_no']]);
        $base = $versions[0];
        $out[] = ['player_id' => $pid, 'no' => $no, 'name' => (string) $base['name'], 'position' => (string) $base['position'],
            'base' => $base, 'versions' => $versions, 'tier' => min(3, count($versions))];
    }
    return $out;
}

/** One player's print row (front number, base card...) from dtc_print_players, or null. */
function dtc_print_player(int $playerId, ?string $series = null): ?array
{
    if ($series === null) {
        $series = (string) Db::value(
            "SELECT series FROM dt_designs WHERE player_id = ? AND rarity NOT IN ('potw', 'ballon') ORDER BY card_no LIMIT 1",
            [$playerId]
        );
    }
    foreach (dtc_print_players($series) as $p) {
        if ($p['player_id'] === $playerId) {
            return $p;
        }
    }
    return null;
}

/** The card whose finished front is printed for this card: the player's base card (Player of the Week, Ballon d'Or and cards with no player use their own). */
function dtc_front_design(array $d): array
{
    if (empty($d['player_id']) || in_array((string) $d['rarity'], DTC_SPECIAL, true)) {
        return $d;
    }
    $p = dtc_print_player((int) $d['player_id'], (string) $d['series']);
    return $p ? $p['base'] : $d;
}

/** Scan odds as words: "Base 75%, Prime 20%, Legend 5%". */
function dtc_odds_words(array $versions, array $chances): string
{
    $bits = [];
    foreach ($versions as $i => $v) {
        $bits[] = ((string) ($v['version'] ?? '') !== '' ? (string) $v['version'] : DTC_RARITIES[$v['rarity']] ?? '') . ' ' . (int) ($chances[$i] ?? 0) . '%';
    }
    return implode(', ', $bits);
}

/**
 * How much one card is used: codes made (all, and not cancelled), claimed, and in collections. Printed cards of the card's
 * player count for each of the player's versions (1 Dec 2026), since a scan could give any of them.
 */
function dtc_usage(int $id): array
{
    $mine = "(design_id = ? OR player_id = (SELECT d.player_id FROM dt_designs d WHERE d.id = ? AND d.rarity NOT IN ('potw', 'ballon')))";
    return Db::one(
        "SELECT
            (SELECT COUNT(*) FROM dt_codes WHERE $mine) AS codes,
            (SELECT COUNT(*) FROM dt_codes WHERE $mine AND status <> 'void') AS printed,
            (SELECT COUNT(*) FROM dt_codes WHERE design_id = ? AND status = 'claimed') AS claimed,
            (SELECT COUNT(*) FROM dt_collection WHERE design_id = ?) AS owned",
        [$id, $id, $id, $id, $id, $id]
    ) ?? ['codes' => 0, 'printed' => 0, 'claimed' => 0, 'owned' => 0];
}

function dtc_image_url(array $d): ?string
{
    if (empty($d['image']) || empty($d['id'])) {
        return null;
    }
    return '/cards/' . (int) $d['id'] . '/image?v=' . substr(md5((string) $d['image']), 0, 8);
}

function dtc_status_badge(string $s): string
{
    $class = ['draft' => 'warn', 'live' => 'good', 'retired' => 'neutral'][$s] ?? 'neutral';
    return '<span class="badge ' . $class . '">' . e(DTC_STATUSES[$s] ?? $s) . '</span>';
}

function dtc_code_badge(string $s): string
{
    $class = ['unclaimed' => 'good', 'claimed' => 'neutral', 'void' => 'bad'][$s] ?? 'neutral';
    return '<span class="badge ' . $class . '">' . e(DTC_CODE_STATES[$s] ?? $s) . '</span>';
}

function dtc_rarity_pill(string $r): string
{
    return '<span class="dtc-pill dtc-r-' . e($r) . '">' . e(DTC_RARITIES[$r] ?? $r) . '</span>';
}

/** A pack's contents as a list of rarities, from dt_codes.pack (e.g. 'common,rare,legend'; a shop Legend pack can hold 'ballon'). */
function dtc_pack_list(?string $pack): array
{
    return array_values(array_filter(explode(',', (string) $pack), fn($r) => isset(DTC_RARITY_COPIES[$r]) || $r === 'ballon'));
}

/** "Common + Rare + Legend" */
function dtc_pack_label(?string $pack): string
{
    return implode(' + ', array_map(fn($r) => DTC_RARITIES[$r], dtc_pack_list($pack)));
}

function dtc_series_label(string $series): string
{
    return $series === '' ? 'All series' : $series;
}

function dtc_err(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<span class="field-error">' . e($errors[$field]) . '</span>' : '';
}

/** Read and check the card form. Returns [values ready for dt_designs, errors]. */
function dtc_form_values(int $id): array
{
    $v = [
        'series' => mb_substr(trim((string) input('series', '')), 0, 60),
        'card_no' => (int) input('card_no', 0),
        'name' => mb_substr(trim((string) input('name', '')), 0, 80),
        'tagline' => mb_substr(trim((string) input('tagline', '')), 0, 120),
        'version' => mb_substr(trim((string) input('version', '')), 0, 40),
        'position' => strtoupper(trim((string) input('position', ''))),
        'era' => (string) input('era', 'current'),
        'rarity' => (string) input('rarity', 'common'),
        'status' => (string) input('status', 'draft'),
    ];
    $errors = [];
    if ($v['series'] === '') {
        $errors['series'] = 'Give the series a name, e.g. Series 1.';
    }
    if ($v['card_no'] < 1 || $v['card_no'] > 999) {
        $errors['card_no'] = 'Card number must be 1 to 999.';
    } elseif ($v['series'] !== '' && Db::value('SELECT id FROM dt_designs WHERE series = ? AND card_no = ? AND id <> ?', [$v['series'], $v['card_no'], $id])) {
        $errors['card_no'] = 'That number is already used in ' . $v['series'] . '.';
    }
    if ($v['name'] === '') {
        $errors['name'] = 'Enter the player’s name.';
    }
    if (!isset(DTC_POSITIONS[$v['position']])) {
        $errors['position'] = 'Pick a position.';
        $v['position'] = 'ST';
    }
    $v['line'] = DTC_POSITIONS[$v['position']];
    if (!isset(DTC_ERAS[$v['era']])) {
        $v['era'] = 'current';
    }
    if (!isset(DTC_RARITIES[$v['rarity']])) {
        $v['rarity'] = 'common';
    }
    if (!isset(DTC_STATUSES[$v['status']])) {
        $v['status'] = 'draft';
    }

    $sum = 0;
    $statsOk = true;
    foreach (DTC_STATS as $k => $label) {
        $raw = trim((string) input($k, ''));
        if (!ctype_digit($raw) || (int) $raw < 1 || (int) $raw > 99) {
            $errors[$k] = $label . ' must be 1 to 99.';
            $statsOk = false;
            $v[$k] = $raw;
            continue;
        }
        $v[$k] = (int) $raw;
        $sum += (int) $raw;
    }
    $rawOverall = trim((string) input('overall', ''));
    if ($rawOverall === '') {
        // Blank overall = the average of the six stats
        $v['overall'] = $statsOk ? (int) round($sum / count(DTC_STATS)) : '';
    } elseif (!ctype_digit($rawOverall) || (int) $rawOverall < 1 || (int) $rawOverall > 99) {
        $errors['overall'] = 'Overall must be 1 to 99, or blank to use the average.';
        $v['overall'] = $rawOverall;
    } else {
        $v['overall'] = (int) $rawOverall;
    }
    $v['tagline'] = $v['tagline'] === '' ? null : $v['tagline'];
    $v['version'] = $v['version'] === '' ? null : $v['version'];
    return [$v, $errors];
}

/** Save an uploaded picture for a card. Returns a problem to show, or null when fine (or nothing was uploaded). */
function dtc_save_image(int $id, ?string $old): ?string
{
    $f = $_FILES['image'] ?? null;
    if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5_000_000) {
        return 'The picture didn’t upload. Use a JPEG, PNG or WebP under 5 MB.';
    }
    $info = @getimagesize($f['tmp_name']);
    $mime = is_array($info) ? (string) ($info['mime'] ?? '') : '';
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if ($ext === null) {
        return 'The picture must be a JPEG, PNG or WebP.';
    }
    $name = 'design-' . $id . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], dtc_img_dir() . '/' . $name)) {
        return 'The picture couldn’t be saved. Try again.';
    }
    Db::run('UPDATE dt_designs SET image = ? WHERE id = ?', [$name, $id]);
    if ($old) {
        @unlink(dtc_img_dir() . '/' . basename($old));
    }
    return null;
}

function dtc_form_page(array $d, array $errors, ?array $usage, string $title): void
{
    $versions = !empty($d['id']) ? dtd_versions(Db::pdo(), $d) : [];
    $player = !empty($d['player_id']) ? Db::one('SELECT * FROM dt_players WHERE id = ?', [(int) $d['player_id']]) : null;
    render('cards/form', ['d' => $d, 'errors' => $errors, 'usage' => $usage, 'allSeries' => dtc_series(), 'title' => $title,
        'versions' => count($versions) > 1 ? $versions : [], 'player' => $player]);
}

/** The player a new card belongs to: the one posted (a new version), or a new player with this name. */
function dtc_player_for(string $name): int
{
    $pid = (int) input('player_id', 0);
    if ($pid > 0 && Db::value('SELECT id FROM dt_players WHERE id = ?', [$pid])) {
        return $pid;
    }
    return Db::insert('dt_players', ['name' => $name]);
}

/** Next rarity up, for a new version (a legend's next version stays legend). */
function dtc_next_rarity(string $r): string
{
    return ['common' => 'rare', 'rare' => 'elite', 'elite' => 'legend'][$r] ?? $r;
}

/** GET /cards — the card catalogue. */
function dreamteam_index(): void
{
    dtc_require();
    $series = trim((string) input('series', ''));
    $status = (string) input('status', '');
    if (!isset(DTC_STATUSES[$status])) {
        $status = '';
    }
    $where = [];
    $p = [];
    if ($series !== '') {
        $where[] = 'd.series = ?';
        $p[] = $series;
    }
    $counts = Db::one(
        "SELECT COUNT(*) AS total, SUM(d.status = 'draft') AS draft, SUM(d.status = 'live') AS live, SUM(d.status = 'retired') AS retired
         FROM dt_designs d" . ($where ? ' WHERE ' . implode(' AND ', $where) : ''),
        $p
    ) ?? [];
    if ($status !== '') {
        $where[] = 'd.status = ?';
        $p[] = $status;
    }
    $designs = Db::all(
        "SELECT d.*,
            (SELECT COUNT(*) FROM dt_codes c WHERE c.status <> 'void'
               AND ((c.design_id = d.id AND c.player_id IS NULL) OR (c.player_id = d.player_id AND d.rarity NOT IN ('potw', 'ballon')))) AS printed,
            (SELECT COUNT(*) FROM dt_codes c WHERE c.design_id = d.id AND c.status = 'claimed') AS claimed
         FROM dt_designs d" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . '
         ORDER BY d.series, d.card_no',
        $p
    );
    $totals = Db::one(
        "SELECT
            (SELECT COUNT(*) FROM dt_codes WHERE status <> 'void') AS printed,
            (SELECT COUNT(*) FROM dt_codes WHERE status = 'claimed') AS claimed,
            (SELECT COUNT(DISTINCT child_id) FROM dt_collection) AS collectors,
            (SELECT COUNT(*) FROM dt_batches) AS batches"
    ) ?? [];
    $allSeries = dtc_series();
    $accessIds = dtc_access_ids();
    $accessUsers = Auth::isAdmin() ? Db::all('SELECT id, name, email FROM users WHERE active = 1 ORDER BY name') : [];
    render('cards/index', compact('designs', 'counts', 'totals', 'series', 'status', 'allSeries', 'accessIds', 'accessUsers') + ['title' => 'Dream Team cards']);
}

/** GET /cards/new */
function dreamteam_design_new(): void
{
    dtc_require();
    $series = trim((string) input('series', ''));
    if ($series === '') {
        $series = (string) (Db::value('SELECT series FROM dt_designs ORDER BY id DESC LIMIT 1') ?: 'Series 1');
    }
    $from = (int) input('from', 0);
    $src = $from > 0 ? Db::one('SELECT * FROM dt_designs WHERE id = ?', [$from]) : null;
    if ($src) {
        // Another version of an existing player: same name, position and series, the next rarity up, starting from its stats
        if (empty($src['player_id'])) {
            $src['player_id'] = Db::insert('dt_players', ['name' => $src['name']]);
            Db::run('UPDATE dt_designs SET player_id = ? WHERE id = ?', [$src['player_id'], $src['id']]);
        }
        $series = (string) $src['series'];
    }
    $next = (int) Db::value('SELECT COALESCE(MAX(card_no), 0) + 1 FROM dt_designs WHERE series = ?', [$series]);
    $d = [
        'id' => 0, 'series' => $series, 'card_no' => $next, 'name' => '', 'tagline' => '', 'version' => '', 'position' => 'ST', 'line' => 'FWD',
        'era' => 'current', 'rarity' => 'common', 'overall' => '', 'status' => 'draft', 'image' => null, 'player_id' => 0,
    ] + array_fill_keys(array_keys(DTC_STATS), '');
    if ($src) {
        $d = array_merge($d, [
            'name' => $src['name'], 'tagline' => (string) $src['tagline'], 'position' => $src['position'], 'line' => $src['line'], 'era' => $src['era'],
            'rarity' => dtc_next_rarity((string) $src['rarity']), 'player_id' => (int) $src['player_id'],
        ]);
        foreach (array_keys(DTC_STATS) as $k) {
            $d[$k] = (int) $src[$k];
        }
    }
    dtc_form_page($d, [], null, $src ? 'New version of ' . $src['name'] : 'New card');
}

/** POST /cards/new */
function dreamteam_design_create(): void
{
    dtc_require();
    [$v, $errors] = dtc_form_values(0);
    if ($errors) {
        dtc_form_page(['id' => 0, 'image' => null, 'player_id' => (int) input('player_id', 0)] + $v, $errors, null, 'New card');
        return;
    }
    $v['player_id'] = dtc_player_for($v['name']);
    $versionsBefore = (int) Db::value('SELECT COUNT(*) FROM dt_designs WHERE player_id = ?', [$v['player_id']]);
    if ($versionsBefore > 0) {
        // A new version keeps the player's name on every version
        Db::run('UPDATE dt_designs SET name = ? WHERE player_id = ?', [$v['name'], $v['player_id']]);
        Db::run('UPDATE dt_players SET name = ? WHERE id = ?', [$v['name'], $v['player_id']]);
    }
    $id = Db::insert('dt_designs', $v);
    $problem = dtc_save_image($id, null);
    audit('dt_card_created', null, null, ['card' => $id, 'name' => $v['name'], 'series' => $v['series']]);
    flash($problem ? 'Card saved, but the picture wasn’t: ' . $problem : 'Card saved.', $problem ? 'bad' : 'ok');
    redirect('/cards/' . $id);
}

/** GET /cards/{id} */
function dreamteam_design_edit(int $id): void
{
    dtc_require();
    $d = dtc_design_or_404($id);
    dtc_form_page($d, [], dtc_usage($id), (string) $d['name']);
}

/** POST /cards/{id} */
function dreamteam_design_save(int $id): void
{
    dtc_require();
    $d = dtc_design_or_404($id);
    [$v, $errors] = dtc_form_values($id);
    $usage = dtc_usage($id);
    if (in_array($v['rarity'], DTC_SPECIAL, true) && !in_array($d['rarity'], DTC_SPECIAL, true) && (int) $usage['codes'] > 0) {
        $errors['rarity'] = 'This card has printed codes, so it can’t become a ' . DTC_RARITIES[$v['rarity']] . ' card.';
    }
    if ($errors) {
        dtc_form_page(array_merge($d, $v), $errors, $usage, (string) $d['name']);
        return;
    }
    $sets = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($v)));
    Db::run("UPDATE dt_designs SET $sets WHERE id = ?", array_merge(array_values($v), [$id]));
    $renamed = 0;
    if (!empty($d['player_id'])) {
        // Every version of a player has the same name
        Db::run('UPDATE dt_players SET name = ? WHERE id = ?', [$v['name'], $d['player_id']]);
        $renamed = Db::run('UPDATE dt_designs SET name = ? WHERE player_id = ? AND id <> ? AND name <> ?', [$v['name'], $d['player_id'], $id, $v['name']])->rowCount();
    }
    $old = $d['image'] ? (string) $d['image'] : null;
    if ((string) input('remove_image', '') === '1' && $old) {
        Db::run('UPDATE dt_designs SET image = NULL WHERE id = ?', [$id]);
        @unlink(dtc_img_dir() . '/' . basename($old));
        $old = null;
    }
    $problem = dtc_save_image($id, $old);
    audit('dt_card_updated', null, null, ['card' => $id, 'name' => $v['name']]);
    $saved = 'Card saved' . ($renamed ? ', and its other ' . ($renamed === 1 ? 'version' : $renamed . ' versions') . ' renamed to match' : '') . '.';
    flash($problem ? $saved . ' The picture wasn’t: ' . $problem : $saved, $problem ? 'bad' : 'ok');
    redirect('/cards/' . $id);
}

/** POST /cards/{id}/delete — admin: delete a card that has no codes and isn't in any collection. */
function dreamteam_design_delete(int $id): void
{
    dtc_require_admin();
    $d = dtc_design_or_404($id);
    $usage = dtc_usage($id);
    if ((int) $usage['codes'] > 0 || (int) $usage['owned'] > 0) {
        flash('This card has printed codes or is in a collection, so it can’t be deleted. Set it to Retired instead.', 'bad');
        redirect('/cards/' . $id);
    }
    if ((string) input('confirm', '') !== '1') {
        flash('Tick the box to confirm you want to delete this card.', 'bad');
        redirect('/cards/' . $id);
    }
    Db::run('DELETE FROM dt_designs WHERE id = ?', [$id]);
    if (!empty($d['player_id']) && !Db::value('SELECT id FROM dt_designs WHERE player_id = ? LIMIT 1', [$d['player_id']])) {
        Db::run('DELETE FROM dt_players WHERE id = ?', [$d['player_id']]);
    }
    if ($d['image']) {
        @unlink(dtc_img_dir() . '/' . basename((string) $d['image']));
    }
    audit('dt_card_deleted', null, null, ['card' => $id, 'name' => $d['name'], 'series' => $d['series']]);
    flash('Card “' . $d['name'] . '” deleted.');
    redirect(url('/cards', ['series' => $d['series']]));
}

/** GET /cards/{id}/image — the card's picture (kept outside the web folder). */
function dreamteam_design_image(int $id): void
{
    dtc_require();
    $d = dtc_design_or_404($id);
    $file = $d['image'] ? dtc_img_dir() . '/' . basename((string) $d['image']) : '';
    if ($file === '' || !is_file($file)) {
        not_found();
    }
    $type = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
    header('Content-Type: ' . $type);
    header('Content-Length: ' . filesize($file));
    header('Cache-Control: private, max-age=86400');
    readfile($file);
    exit;
}

/** GET /cards/batches */
function dreamteam_batches(): void
{
    dtc_require();
    $batches = Db::all(
        "SELECT b.*, u.name AS created_by_name,
            (SELECT COUNT(*) FROM dt_codes c WHERE c.batch_id = b.id) AS codes,
            (SELECT COUNT(*) FROM dt_codes c WHERE c.batch_id = b.id AND c.status = 'claimed') AS claimed,
            (SELECT COUNT(*) FROM dt_codes c WHERE c.batch_id = b.id AND c.status = 'void') AS voided,
            (SELECT COUNT(*) FROM dt_codes c WHERE c.batch_id = b.id AND c.pack IS NOT NULL) AS packs,
            (SELECT COUNT(*) FROM dt_codes c WHERE c.batch_id = b.id AND c.potw = 1) AS potw
         FROM dt_batches b LEFT JOIN users u ON u.id = b.created_by
         WHERE b.id <> ?
         ORDER BY b.id DESC",
        [dtc_shop_batch()]
    );
    render('cards/batches', compact('batches') + ['title' => 'Print batches']);
}

function dtc_batch_page(string $series, array $copies, array $errors, string $name, array $qty, string $notes, bool $potw = false): void
{
    $allSeries = dtc_series();
    if ($series === '' && $allSeries) {
        $series = (string) $allSeries[0]['series'];
    }
    $players = $series !== '' ? dtc_print_players($series) : [];
    $odds = dtd_scan_odds(Db::pdo());
    $potwOdds = dtd_potw_odds(Db::pdo());
    render('cards/batch_new', compact('allSeries', 'series', 'players', 'copies', 'errors', 'name', 'qty', 'notes', 'odds', 'potw', 'potwOdds')
        + ['title' => $potw ? 'New Player of the Week batch' : 'New print batch']);
}

/** GET /cards/batches/new (?kind=potw: printed Player of the Week cards) */
function dreamteam_batch_new(): void
{
    dtc_require_admin();
    $potw = input('kind', '') === 'potw';
    dtc_batch_page(trim((string) input('series', '')), $potw ? DTC_POTW_COPIES : DTC_TIER_COPIES, [], '', [], '', $potw);
}

/**
 * Insert $n new unique codes for one card (or, with $pack, for packs; with $playerId, printed cards of a player whose version
 * is picked when scanned, and with $potw too, printed Player of the Week cards: a guaranteed Prime or Legend), in chunks.
 * A clash with an existing code is skipped and remade.
 */
function dtc_make_codes(int $batchId, ?int $designId, int $n, ?string $pack = null, ?int $playerId = null, bool $potw = false): void
{
    $left = $n;
    $stuck = 0;
    while ($left > 0) {
        $chunk = min($left, 500);
        $codes = [];
        while (count($codes) < $chunk) {
            $codes[dtc_random_code()] = true;
        }
        $rows = [];
        $p = [];
        foreach (array_keys($codes) as $c) {
            $rows[] = '(?, ?, ?, ?, ?, ?)';
            array_push($p, $c, $designId, $playerId, $potw && $playerId !== null ? 1 : 0, $pack, $batchId);
        }
        $made = Db::run('INSERT IGNORE INTO dt_codes (code, design_id, player_id, potw, pack, batch_id) VALUES ' . implode(', ', $rows), $p)->rowCount();
        if ($made === 0 && ++$stuck >= 3) {
            throw new RuntimeException('Could not make unique card codes');
        }
        $left -= $made;
    }
}

/**
 * POST /cards/batches/new — admin: make the codes for one print run: copies of each player, the version picked when scanned.
 * With kind=potw, printed Player of the Week cards (3 Dec 2026): a guaranteed Prime or Legend, so players with 1 version are left out.
 */
function dreamteam_batch_create(): void
{
    dtc_require_admin();
    $potw = input('kind', '') === 'potw';
    $series = trim((string) input('series', ''));
    $name = mb_substr(trim((string) input('name', '')), 0, 100);
    $notes = mb_substr(trim((string) input('notes', '')), 0, 500);
    $copies = [];
    foreach (($potw ? DTC_POTW_COPIES : DTC_TIER_COPIES) as $t => $default) {
        $raw = trim((string) input('copies_' . $t, (string) $default));
        $copies[$t] = $potw && $t === 1 ? 0 : max(0, min(5000, (int) $raw));
    }
    $qty = (array) ($_POST['qty'] ?? []);
    $plan = [];
    $total = 0;
    $players = $series !== '' ? dtc_print_players($series) : [];
    foreach ($players as $pl) {
        if ($potw && $pl['tier'] < 2) {
            continue; // one version: it can't be a guaranteed Prime or Legend
        }
        $raw = trim((string) ($qty[$pl['player_id']] ?? ''));
        $n = $raw === '' ? ($copies[$pl['tier']] ?? 0) : max(0, min(5000, (int) $raw));
        if ($n > 0) {
            $plan[] = [$pl['player_id'], $n];
            $total += $n;
        }
    }
    $errors = [];
    if ($name === '') {
        $errors['name'] = 'Give the batch a name, e.g. Series 1 first print.';
    } elseif (Db::value('SELECT 1 FROM dt_batches WHERE name = ?', [$name])) {
        $errors['name'] = 'There’s already a batch with that name.';
    }
    if (!$players) {
        $errors['qty'] = 'That series has no Draft or Live players to print.';
    } elseif ($total < 1) {
        $errors['qty'] = 'Nothing to print: every player is set to 0.';
    } elseif ($total > DTC_MAX_BATCH) {
        $errors['qty'] = 'That’s ' . number_format($total) . ' cards. The most in one batch is ' . number_format(DTC_MAX_BATCH) . '.';
    }
    if ($errors) {
        dtc_batch_page($series, $copies, $errors, $name, $qty, $notes, $potw);
        return;
    }

    @set_time_limit(120);
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $batchId = Db::insert('dt_batches', [
            'name' => $name, 'series' => $series, 'quantity' => $total,
            'notes' => $notes !== '' ? $notes : null, 'created_by' => Auth::id(),
        ]);
        // Players go in front-number order, so the printer file comes out in that order too
        foreach ($plan as [$playerId, $n]) {
            dtc_make_codes($batchId, null, $n, null, $playerId, $potw);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('dt_batch_created', null, null, ['batch' => $batchId, 'name' => $name, 'codes' => $total, 'potw' => $potw]);
    flash(number_format($total) . ($potw ? ' Player of the Week' : '') . ' card codes made. Download the printer file and send it to the printer.');
    redirect('/cards/batches/' . $batchId);
}

function dtc_pack_page(array $v, array $errors): void
{
    $allSeries = dtc_series();
    render('cards/pack_new', compact('allSeries', 'v', 'errors') + ['title' => 'New pack batch']);
}

/** GET /cards/packs/new — admin: codes for packs (e.g. camp prizes). */
function dreamteam_pack_new(): void
{
    dtc_require_admin();
    dtc_pack_page(['name' => '', 'packs' => '50', 'series' => '', 'slots' => DTC_PACK_DEFAULT, 'notes' => ''], []);
}

/** POST /cards/packs/new — admin: make pack codes. Each opens one card of each chosen rarity, picked when it's claimed. */
function dreamteam_pack_create(): void
{
    dtc_require_admin();
    $v = [
        'name' => mb_substr(trim((string) input('name', '')), 0, 100),
        'packs' => trim((string) input('packs', '')),
        'series' => trim((string) input('series', '')),
        'slots' => [],
        'notes' => mb_substr(trim((string) input('notes', '')), 0, 500),
    ];
    foreach ([1, 2, 3] as $i) {
        $v['slots'][] = (string) input('slot' . $i, '');
    }
    $errors = [];
    if ($v['name'] === '') {
        $errors['name'] = 'Give the batch a name, e.g. February camp prize packs.';
    } elseif (Db::value('SELECT 1 FROM dt_batches WHERE name = ?', [$v['name']])) {
        $errors['name'] = 'There’s already a batch with that name.';
    }
    $n = ctype_digit($v['packs']) ? (int) $v['packs'] : 0;
    if ($n < 1 || $n > DTC_MAX_PACKS) {
        $errors['packs'] = 'Make between 1 and ' . number_format(DTC_MAX_PACKS) . ' packs.';
    }
    if ($v['series'] !== '' && !in_array($v['series'], array_column(dtc_series(), 'series'), true)) {
        $v['series'] = '';
    }
    $slots = array_values(array_filter($v['slots'], fn($r) => isset(DTC_RARITY_COPIES[$r])));
    if (count($slots) !== 3) {
        $errors['slots'] = 'Choose the rarity of all three cards in the pack.';
    } else {
        // Every card in the pack needs a Live card to pick from, or the pack couldn't be opened
        foreach (array_unique($slots) as $r) {
            $sql = "SELECT COUNT(*) FROM dt_designs WHERE status = 'live' AND rarity = ?" . ($v['series'] !== '' ? ' AND series = ?' : '');
            if (!(int) Db::value($sql, $v['series'] !== '' ? [$r, $v['series']] : [$r])) {
                $errors['slots'] = dtc_series_label($v['series']) . ' has no Live ' . strtolower(DTC_RARITIES[$r]) . ' cards yet, so these packs couldn’t be opened. Make one Live first.';
                break;
            }
        }
    }
    if ($errors) {
        dtc_pack_page($v, $errors);
        return;
    }

    $pack = implode(',', $slots);
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        $batchId = Db::insert('dt_batches', [
            'name' => $v['name'], 'series' => $v['series'], 'quantity' => $n,
            'notes' => $v['notes'] !== '' ? $v['notes'] : null, 'created_by' => Auth::id(),
        ]);
        dtc_make_codes($batchId, null, $n, $pack);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('dt_batch_created', null, null, ['batch' => $batchId, 'name' => $v['name'], 'packs' => $n, 'contents' => $pack]);
    flash(number_format($n) . ' pack codes made. Download the printer file and send it to the printer.');
    redirect('/cards/batches/' . $batchId);
}

function dtc_batch_or_404(int $id): array
{
    return Db::one(
        'SELECT b.*, u.name AS created_by_name FROM dt_batches b LEFT JOIN users u ON u.id = b.created_by WHERE b.id = ?',
        [$id]
    ) ?? not_found();
}

/** GET /cards/batches/{id} */
function dreamteam_batch_show(int $id): void
{
    dtc_require();
    $b = dtc_batch_or_404($id);
    $rows = Db::all(
        "SELECT d.*, x.codes, x.claimed, x.voided
         FROM (SELECT design_id, COUNT(*) AS codes, SUM(status = 'claimed') AS claimed, SUM(status = 'void') AS voided
               FROM dt_codes WHERE batch_id = ? AND player_id IS NULL GROUP BY design_id) x
         JOIN dt_designs d ON d.id = x.design_id
         ORDER BY d.card_no",
        [$id]
    );
    // Printed cards by player (1 Dec 2026): how many of each, and which versions the claimed ones gave
    $players = [];
    $playerRows = Db::all(
        "SELECT player_id, COUNT(*) AS codes, SUM(status = 'claimed') AS claimed, SUM(status = 'void') AS voided
         FROM dt_codes WHERE batch_id = ? AND player_id IS NOT NULL GROUP BY player_id",
        [$id]
    );
    if ($playerRows) {
        $info = [];
        foreach (dtc_print_players((string) $b['series']) as $pl) {
            $info[$pl['player_id']] = $pl;
        }
        $gave = [];
        foreach (Db::all(
            "SELECT c.player_id, d.id, d.version, d.rarity, COUNT(*) AS n FROM dt_codes c JOIN dt_designs d ON d.id = c.design_id
             WHERE c.batch_id = ? AND c.player_id IS NOT NULL AND c.status = 'claimed' GROUP BY c.player_id, d.id, d.version, d.rarity
             ORDER BY FIELD(d.rarity, 'common', 'rare', 'elite', 'legend'), d.overall",
            [$id]
        ) as $g) {
            $gave[(int) $g['player_id']][] = $g;
        }
        foreach ($playerRows as $r) {
            $pid = (int) $r['player_id'];
            $pl = $info[$pid] ?? ['no' => 0, 'name' => (string) Db::value('SELECT name FROM dt_players WHERE id = ?', [$pid]), 'position' => '', 'versions' => [], 'base' => null];
            $players[] = $r + ['no' => $pl['no'], 'name' => $pl['name'], 'position' => $pl['position'], 'versions' => $pl['versions'], 'base' => $pl['base'], 'gave' => $gave[$pid] ?? []];
        }
        usort($players, fn ($a, $c) => [$a['no'] ?: 9999, $a['name']] <=> [$c['no'] ?: 9999, $c['name']]);
    }
    $packs = Db::all(
        "SELECT pack, COUNT(*) AS codes, SUM(status = 'claimed') AS claimed, SUM(status = 'void') AS voided
         FROM dt_codes WHERE batch_id = ? AND pack IS NOT NULL GROUP BY pack ORDER BY pack",
        [$id]
    );
    $sum = ['codes' => 0, 'claimed' => 0, 'voided' => 0];
    foreach (array_merge($rows, $packs, $players) as $r) {
        foreach ($sum as $k => $n) {
            $sum[$k] = $n + (int) $r[$k];
        }
    }
    $odds = dtd_scan_odds(Db::pdo());
    $potw = dtc_batch_is_potw($id);
    $potwOdds = dtd_potw_odds(Db::pdo());
    render('cards/batch_show', compact('b', 'rows', 'packs', 'players', 'sum', 'odds', 'potw', 'potwOdds') + ['title' => $b['name']]);
}

/** Whether a batch is printed Player of the Week cards (its codes have dt_codes.potw = 1). */
function dtc_batch_is_potw(int $batchId): bool
{
    return (bool) Db::value('SELECT 1 FROM dt_codes WHERE batch_id = ? AND potw = 1 LIMIT 1', [$batchId]);
}

/** A player's version names a printed card can give: "Base, Prime, Legend", or for a Player of the Week card "Prime, Legend". */
function dtc_print_version_names(array $pl, bool $potw): string
{
    $versions = $pl['versions'];
    return dtc_version_names($potw && count($versions) > 1 ? array_slice($versions, 1) : $versions);
}

/**
 * A batch's codes to print, in print-number order (the CSV and the print PDF both use it): printed player cards by front
 * number, single cards by card number, then by code. Each row has the code's columns, the card (d_*) for a single card, and
 * the player's print row (pp) for a printed player card. Cancelled codes are left out.
 */
function dtc_batch_print_rows(array $b): array
{
    $rows = Db::all(
        "SELECT c.id, c.code, c.pack, c.player_id, c.potw, c.design_id, d.card_no, d.name, d.position, d.overall, d.rarity, d.series
         FROM dt_codes c LEFT JOIN dt_designs d ON d.id = c.design_id AND c.player_id IS NULL
         WHERE c.batch_id = ? AND c.status <> 'void'
         ORDER BY d.card_no, c.id",
        [(int) $b['id']]
    );
    $pp = [];
    foreach ($rows as $r) {
        if ($r['player_id'] !== null && !$pp) {
            foreach (dtc_print_players((string) $b['series']) as $pl) {
                $pp[$pl['player_id']] = $pl;
            }
            break;
        }
    }
    if (!$pp) {
        return $rows;
    }
    foreach ($rows as &$r) {
        $r['pp'] = $r['player_id'] !== null ? ($pp[(int) $r['player_id']] ?? null) : null;
        $r['sort'] = $r['player_id'] !== null ? (int) ($r['pp']['no'] ?? 9999) : (int) $r['card_no'];
    }
    unset($r);
    usort($rows, fn ($a, $c) => [$a['sort'], (int) $a['id']] <=> [$c['sort'], (int) $c['id']]);
    return $rows;
}

/** "Base, Prime, Legend" for a player's versions. */
function dtc_version_names(array $versions): string
{
    return implode(', ', array_map(fn ($v) => (string) ($v['version'] ?? '') !== '' ? (string) $v['version'] : (DTC_RARITIES[$v['rarity']] ?? ''), $versions));
}

/** GET /cards/batches/{id}/export — admin: the printer file, one row per card to print, in print-number order. */
function dreamteam_batch_export(int $id): void
{
    dtc_require_admin();
    $b = dtc_batch_or_404($id);
    $rows = dtc_batch_print_rows($b);
    $byPlayer = (bool) array_filter($rows, fn ($r) => $r['player_id'] !== null);
    if (!$b['exported_at']) {
        Db::run('UPDATE dt_batches SET exported_at = NOW() WHERE id = ?', [$id]);
    }
    audit('dt_batch_exported', null, null, ['batch' => $id, 'rows' => count($rows)]);
    $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $b['name'])), '-');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="dream-team-' . ($slug !== '' ? $slug : 'batch-' . $id) . '.csv"');
    header('Cache-Control: no-store, private');
    $out = fopen('php://output', 'w');
    if ($byPlayer) {
        // Printed cards by player: the front number says which finished front goes on it; the version is picked when scanned.
        // Card: Normal, or Player of the Week (the same front with the Player of the Week band; never gives Base).
        fputcsv($out, ['Print no.', 'Code', 'QR link', 'Front no.', 'Card', 'Player', 'Position', 'Versions', 'Series', 'Batch']);
        foreach ($rows as $i => $r) {
            $pl = $r['pp'] ?? null;
            $isPotw = (int) ($r['potw'] ?? 0) === 1;
            fputcsv($out, [
                $i + 1, $r['code'], dtc_qr_url((string) $r['code']), $pl ? sprintf('%02d', $pl['no']) : '', $isPotw ? 'Player of the Week' : 'Normal',
                $pl ? $pl['name'] : '', $pl ? $pl['position'] : '',
                $pl ? dtc_print_version_names($pl, $isPotw) : '', dtc_series_label((string) $b['series']), $b['name'],
            ]);
        }
        fclose($out);
        exit;
    }
    fputcsv($out, ['Print no.', 'Code', 'QR link', 'Card no.', 'Player', 'Position', 'Overall', 'Rarity', 'Series', 'Batch']);
    foreach ($rows as $i => $r) {
        if ($r['pack'] !== null) {
            // A pack code: the cards inside are picked when it's opened
            fputcsv($out, [
                $i + 1, $r['code'], dtc_qr_url((string) $r['code']), '', 'Pack: ' . dtc_pack_label($r['pack']), '',
                '', 'Pack', dtc_series_label((string) $b['series']), $b['name'],
            ]);
            continue;
        }
        fputcsv($out, [
            $i + 1, $r['code'], dtc_qr_url((string) $r['code']), $r['card_no'], $r['name'], $r['position'],
            $r['overall'], DTC_RARITIES[$r['rarity']] ?? $r['rarity'], $r['series'], $b['name'],
        ]);
    }
    fclose($out);
    exit;
}

/** POST /cards/batches/{id}/delete — admin: delete a batch none of whose codes have been claimed. */
function dreamteam_batch_delete(int $id): void
{
    dtc_require_admin();
    $b = dtc_batch_or_404($id);
    if (Db::value("SELECT 1 FROM dt_codes WHERE batch_id = ? AND status = 'claimed' LIMIT 1", [$id])) {
        flash('Some cards in this batch have been claimed, so it can’t be deleted. Cancel single codes instead.', 'bad');
        redirect('/cards/batches/' . $id);
    }
    if ((string) input('confirm', '') !== '1') {
        flash('Tick the box to confirm you want to delete this batch.', 'bad');
        redirect('/cards/batches/' . $id);
    }
    $n = (int) Db::value('SELECT COUNT(*) FROM dt_codes WHERE batch_id = ?', [$id]);
    Db::run('DELETE FROM dt_batches WHERE id = ?', [$id]); // its codes go with it (ON DELETE CASCADE)
    audit('dt_batch_deleted', null, null, ['batch' => $id, 'name' => $b['name'], 'codes' => $n]);
    flash('Batch “' . $b['name'] . '” deleted, with its ' . number_format($n) . ' codes.');
    redirect('/cards/batches');
}

/** GET /cards/codes — check one code: which card, which batch, and who claimed it. */
function dreamteam_code_lookup(): void
{
    dtc_require();
    $raw = trim((string) input('code', ''));
    $code = $raw === '' ? '' : dtc_norm($raw);
    $c = $code !== '' ? Db::one(
        'SELECT c.*, b.name AS batch_name, ch.first_name, ch.last_name, ch.family_id
         FROM dt_codes c
         JOIN dt_batches b ON b.id = c.batch_id
         LEFT JOIN children ch ON ch.id = c.claimed_child_id
         WHERE c.code = ?',
        [$code]
    ) : null;
    $d = $c && $c['design_id'] ? Db::one('SELECT * FROM dt_designs WHERE id = ?', [$c['design_id']]) : null;
    // A printed player card (1 Dec 2026): the player, the versions it can give and their chances, and which one it gave
    $pl = $c && $c['player_id'] !== null ? dtc_print_player((int) $c['player_id']) : null;
    $plOdds = '';
    if ($pl) {
        [$live, $chances] = dtd_scan_table(Db::pdo(), (int) $c['player_id'], (int) $c['potw'] === 1);
        $plOdds = $live ? dtc_odds_words($live, $chances) : '';
    }
    // A pack: the cards it gave, once opened
    $packCards = $c && $c['pack'] !== null ? Db::all(
        'SELECT d.*, k.pack_slot, k.state, k.archived_level FROM dt_collection k JOIN dt_designs d ON d.id = k.design_id WHERE k.code_id = ? ORDER BY k.pack_slot',
        [$c['id']]
    ) : [];
    // Traded in for an upgrade, or archived at Prestige (18 Nov 2026): such cards can't be taken back
    $gone = $c ? Db::all("SELECT state, archived_level FROM dt_collection WHERE code_id = ? AND state <> 'team'", [$c['id']]) : [];
    // Bought with coins in the shop
    $shop = $c ? Db::one("SELECT * FROM dt_coins WHERE code_id = ? AND kind = 'shop'", [$c['id']]) : null;
    render('cards/code', compact('raw', 'code', 'c', 'd', 'packCards', 'shop', 'gone', 'pl', 'plOdds') + ['title' => 'Find a code']);
}

/** POST /cards/codes/{id}/takeback — admin: take a claimed card out of the child's collection so the code can be added again
 *  (e.g. a parent added it to the wrong child). */
function dreamteam_code_takeback(int $id): void
{
    dtc_require_admin();
    $c = Db::one('SELECT * FROM dt_codes WHERE id = ?', [$id]) ?? not_found();
    $back = url('/cards/codes', ['code' => $c['code']]);
    if ($c['status'] !== 'claimed') {
        flash('That code hasn’t been claimed.', 'bad');
        redirect($back);
    }
    if ((string) input('confirm', '') !== '1') {
        flash('Tick the box to confirm you want to take this ' . ($c['pack'] !== null ? 'pack' : 'card') . ' back.', 'bad');
        redirect($back);
    }
    if (Db::value("SELECT COUNT(*) FROM dt_collection WHERE code_id = ? AND state <> 'team'", [$id])) {
        flash('This ' . ($c['pack'] !== null ? 'pack has a card that was' : 'card was') . ' traded in for an upgrade or archived at Prestige, so it can’t be taken back.', 'bad');
        redirect($back);
    }
    $shop = Db::one("SELECT * FROM dt_coins WHERE code_id = ? AND kind = 'shop'", [$id]);
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        Db::run('DELETE FROM dt_collection WHERE code_id = ?', [$id]);
        if ($shop) {
            // A pack bought with coins: give the coins back and cancel the code (it was never printed)
            Db::run('DELETE FROM dt_coins WHERE id = ?', [$shop['id']]);
            Db::run("UPDATE dt_codes SET status = 'void', void_reason = 'Taken back in Ops, coins given back', claimed_child_id = NULL, claimed_at = NULL WHERE id = ?", [$id]);
        } else {
            Db::run("UPDATE dt_codes SET status = 'unclaimed', claimed_child_id = NULL, claimed_at = NULL WHERE id = ?", [$id]);
        }
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    audit('dt_code_taken_back', 'child', $c['claimed_child_id'] ? (int) $c['claimed_child_id'] : null, ['code' => $c['code'], 'refund' => $shop ? -(int) $shop['coins'] : 0]);
    if ($shop) {
        flash('Pack taken back, with the cards it gave, and its ' . number_format(-(int) $shop['coins']) . ' coins given back.');
        redirect($back);
    }
    flash($c['pack'] !== null
        ? 'Pack taken back, with the cards it gave. The code can be opened again (it will pick new cards).'
        : ($c['player_id'] !== null
            ? 'Card taken back. The code can be added to a team again, and it will give the same version.'
            : 'Card taken back. The code can be added to a team again.'));
    redirect($back);
}

/** POST /cards/codes/{id}/void — admin: cancel an unclaimed code (lost or misprinted), or bring a cancelled one back. */
function dreamteam_code_void(int $id): void
{
    dtc_require_admin();
    $c = Db::one('SELECT * FROM dt_codes WHERE id = ?', [$id]) ?? not_found();
    $back = url('/cards/codes', ['code' => $c['code']]);
    if ($c['status'] === 'claimed') {
        flash('This code has been claimed, so it can’t be cancelled.', 'bad');
        redirect($back);
    }
    if ($c['status'] === 'void') {
        Db::run("UPDATE dt_codes SET status = 'unclaimed', void_reason = NULL WHERE id = ? AND status = 'void'", [$id]);
        audit('dt_code_restored', null, null, ['code' => $c['code']]);
        flash('Code restored. It can be claimed again.');
    } else {
        $reason = mb_substr(trim((string) input('reason', '')), 0, 160);
        Db::run("UPDATE dt_codes SET status = 'void', void_reason = ? WHERE id = ? AND status = 'unclaimed'", [$reason !== '' ? $reason : null, $id]);
        audit('dt_code_cancelled', null, null, ['code' => $c['code'], 'reason' => $reason]);
        flash('Code cancelled. It won’t work in the cards app now.');
    }
    redirect($back);
}

/* ---------- Coins and the coin shop (Matt, 14 Nov 2026) ---------- */

/** The hidden batch that holds packs bought in the shop (migration 043). */
function dtc_shop_batch(): int
{
    return (int) setting('dt_shop_batch', '0');
}

function dtc_set(string $k, string $v): void
{
    Db::run('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]);
}

/** GET /cards/coins — coin amounts, pack prices and odds, find a child, and recent shop buys. */
function dreamteam_coins(array $errors = [], ?array $form = null): void
{
    dtc_require();
    $s = dtcoin_settings(Db::pdo());
    $q = mb_substr(trim((string) input('q', '')), 0, 60);
    $found = [];
    if ($q !== '') {
        $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
        $found = Db::all(
            "SELECT ch.id, ch.first_name, ch.last_name, f.name AS family_name FROM children ch LEFT JOIN families f ON f.id = ch.family_id
             WHERE CONCAT_WS(' ', ch.first_name, ch.last_name) LIKE ? ORDER BY ch.first_name, ch.last_name LIMIT 25",
            [$like]
        );
        foreach ($found as &$r) {
            $r['coins'] = dtcoin_balance(Db::pdo(), (int) $r['id'], $s);
        }
        unset($r);
    }
    $recent = Db::all(
        "SELECT k.*, ch.first_name, ch.last_name, c.code FROM dt_coins k JOIN children ch ON ch.id = k.child_id LEFT JOIN dt_codes c ON c.id = k.code_id
         WHERE k.kind = 'shop' ORDER BY k.id DESC LIMIT 15"
    );
    $totals = Db::one("SELECT COUNT(*) AS packs, COALESCE(-SUM(coins), 0) AS coins FROM dt_coins WHERE kind = 'shop'") ?? ['packs' => 0, 'coins' => 0];
    $live = dtcoin_live_rarities(Db::pdo());
    $scan = dtd_scan_odds(Db::pdo());
    $potwOdds = dtd_potw_odds(Db::pdo());
    // Coaches' packs (4 Dec 2026)
    $coachSet = dtco_settings(Db::pdo());
    try {
        $coaches = dtco_overview(Db::pdo());
    } catch (PDOException $e) {
        $coaches = null;          // migration 057 not applied yet
    }
    // Matches against the coaches' teams (5 Dec 2026)
    $matchSet = dtm_settings(Db::pdo());
    try {
        $matches = dtm_overview(Db::pdo());
    } catch (PDOException $e) {
        $matches = null;          // migration 058 not applied yet
    }
    // Daily challenges (7 Dec 2026)
    $gameSet = dtg_settings(Db::pdo());
    $gameTesters = dtg_testers(Db::pdo());
    $gameSet['testers'] = $gameTesters ? Db::all('SELECT ch.id, ch.first_name, ch.last_name FROM children ch WHERE ch.id IN (' . implode(',', $gameTesters) . ') ORDER BY ch.first_name') : [];
    try {
        $games = dtg_overview(Db::pdo());
    } catch (PDOException $e) {
        $games = null;            // migration 059 not applied yet
    }
    // The Catalan Champions Cup (17 Dec 2026)
    $cupSet = dtcup_settings(Db::pdo());
    try {
        $cup = dtcup_overview(Db::pdo());
    } catch (PDOException $e) {
        $cup = null;              // migration 061 not applied yet
    }
    render('cards/coins', compact('s', 'q', 'found', 'recent', 'totals', 'live', 'errors', 'form', 'scan', 'potwOdds', 'coachSet', 'coaches', 'matchSet', 'matches', 'gameSet', 'games', 'cupSet', 'cup') + ['title' => 'Coins']);
}

/** POST /cards/coins — admin: save the coin amounts, the start date, and each pack's price and odds. */
function dreamteam_coins_save(): void
{
    dtc_require_admin();
    $errors = [];
    $form = $_POST;
    $amounts = [];
    foreach (DTCOIN_DEFAULTS as $k => $default) {
        $v = trim((string) input($k, ''));
        if (!dtcoin_digits($v) || (int) $v > 100000) {
            $errors[$k] = 'A whole number of coins (0 to turn it off).';
        }
        $amounts[$k] = (int) $v;
    }
    $on = input('on', '') === '1';
    $from = trim((string) input('from', ''));
    $dt = DateTime::createFromFormat('Y-m-d', $from);
    if (!$dt || $dt->format('Y-m-d') !== $from) {
        $errors['from'] = 'Pick the date coins count from.';
    }
    $starter = trim((string) input('starter', ''));
    if (!dtcoin_digits($starter) || (int) $starter > 100000) {
        $errors['starter'] = 'A whole number of coins (0 for none).';
    }
    $packs = [];
    foreach (DTCOIN_PACKS as $type => $p) {
        $price = trim((string) input($type . '_price', ''));
        if (!dtcoin_digits($price) || (int) $price < 1 || (int) $price > 100000) {
            $errors[$type . '_price'] = 'A price in coins.';
        }
        $odds = [];
        foreach (array_keys($p['odds']) as $r) {
            $v = trim((string) input($type . '_' . $r, ''));
            if (!dtcoin_digits($v) || (int) $v > 100) {
                $errors[$type . '_odds'] = 'Each chance is a whole number from 0 to 100.';
            }
            $odds[$r] = (int) $v;
        }
        if (!isset($errors[$type . '_odds']) && array_sum($odds) !== 100) {
            $errors[$type . '_odds'] = 'The chances add up to ' . array_sum($odds) . '%. They need to add up to 100%.';
        }
        $packs[$type] = ['price' => (int) $price, 'odds' => $odds];
    }
    // Scan odds for printed cards (1 Dec 2026): the chance of each version, by how many versions a player has.
    // Not on the form (e.g. a page opened before they were added): kept as they are.
    $scan = [];
    $scanNow = dtd_scan_odds(Db::pdo());
    foreach (DTD_SCAN_ODDS as $n => $default) {
        $vals = [];
        foreach (array_keys($default) as $i) {
            $v = trim((string) input('scan' . $n . '_' . $i, (string) $scanNow[$n][$i]));
            if (!dtcoin_digits($v) || (int) $v > 100) {
                $errors['scan' . $n] = 'Each chance is a whole number from 0 to 100.';
            }
            $vals[] = (int) $v;
        }
        if (!isset($errors['scan' . $n]) && array_sum($vals) !== 100) {
            $errors['scan' . $n] = 'The chances add up to ' . array_sum($vals) . '%. They need to add up to 100%.';
        } elseif (!isset($errors['scan' . $n]) && $vals[0] < 1) {
            $errors['scan' . $n] = 'Base needs a chance of at least 1%.';
        }
        $scan[$n] = $vals;
    }
    // Printed Player of the Week cards (3 Dec 2026): Prime / Legend for players with 3 versions
    $potwNow = dtd_potw_odds(Db::pdo());
    $potwOdds = [];
    foreach ([0, 1] as $i) {
        $v = trim((string) input('scanpotw_' . $i, (string) $potwNow[$i]));
        if (!dtcoin_digits($v) || (int) $v > 100) {
            $errors['scanpotw'] = 'Each chance is a whole number from 0 to 100.';
        }
        $potwOdds[] = (int) $v;
    }
    if (!isset($errors['scanpotw']) && array_sum($potwOdds) !== 100) {
        $errors['scanpotw'] = 'The chances add up to ' . array_sum($potwOdds) . '%. They need to add up to 100%.';
    }
    // Coaches' packs (4 Dec 2026): only when the form has them (an older page leaves them as they are)
    $coachForm = input('coach_form', '') === '1';
    $coachDaily = trim((string) input('coach_daily', ''));
    if ($coachForm && (!dtcoin_digits($coachDaily) || (int) $coachDaily > 100000)) {
        $errors['coach_daily'] = 'A whole number of coins a day.';
    }
    // Saturday extra (5 Dec 2026): a page opened before the box existed doesn't send it, so leave the setting alone then
    $coachSatSent = $coachForm && isset($_POST['coach_saturday']);
    $coachSat = trim((string) input('coach_saturday', ''));
    if ($coachSatSent && (!dtcoin_digits($coachSat) || (int) $coachSat > 100000)) {
        $errors['coach_saturday'] = 'A whole number of coins (0 for no extra).';
    }
    // Matches (5 Dec 2026): only when the form has them (an older page leaves them as they are)
    $matchForm = input('match_form', '') === '1';
    $matchPer = trim((string) input('match_per_day', ''));
    if ($matchForm && (!dtcoin_digits($matchPer) || (int) $matchPer < 1 || (int) $matchPer > 10)) {
        $errors['match_per_day'] = 'A whole number from 1 to 10.';
    }
    $matchCoins = trim((string) input('match_win_coins', ''));
    if ($matchForm && (!dtcoin_digits($matchCoins) || (int) $matchCoins > 1000)) {
        $errors['match_win_coins'] = 'A whole number of coins from 0 to 1,000 (0 for none).';
    }
    // Daily challenges (7 Dec 2026): only when the form has them (an older page leaves them as they are)
    $gamesForm = input('games_form', '') === '1';
    $games = [];
    if ($gamesForm) {
        foreach (['daily', 'pens', 'predict', 'quiz'] as $g) {
            $v = trim((string) input($g . '_coins', ''));
            if (!dtcoin_digits($v) || (int) $v > 1000) {
                $errors[$g . '_coins'] = 'A whole number of coins from 0 to 1,000 (0 for none).';
            }
            $games[$g] = ['on' => input($g . '_on', '') === '1', 'coins' => (int) $v];
        }
        $odds = [];
        for ($i = 1; $i <= DTG_KICKS; $i++) {
            $v = trim((string) input('pens_odds_' . $i, ''));
            if (!dtcoin_digits($v) || (int) $v > 100) {
                $errors['pens_odds'] = 'Each chance is a whole number from 0 to 100.';
            }
            $odds[] = (int) $v;
        }
        $games['pens']['odds'] = $odds;
        $kickoff = trim((string) input('predict_kickoff', ''));
        if (!dtg_valid_time($kickoff)) {
            $errors['predict_kickoff'] = 'A time like 18:00.';
        }
        $games['predict']['kickoff'] = $kickoff;
        // Test children (7 Dec 2026): the games are on for these children even while switched off for everyone else
        $testersRaw = trim((string) input('games_testers', ''));
        $testers = [];
        foreach (preg_split('/[\s,]+/', $testersRaw, -1, PREG_SPLIT_NO_EMPTY) as $t) {
            if (!preg_match('/^\d{1,10}$/', $t)) {
                $errors['games_testers'] = 'Child numbers from Ops (the number in a child’s Cards page address), separated by commas.';
                break;
            }
            $testers[] = (int) $t;
        }
        $testers = array_values(array_unique($testers));
        if (!isset($errors['games_testers']) && $testers) {
            $found = array_map('intval', array_column(Db::all('SELECT id FROM children WHERE id IN (' . implode(',', $testers) . ')'), 'id'));
            $missing = array_diff($testers, $found);
            if ($missing) {
                $errors['games_testers'] = 'No child with number ' . implode(', ', $missing) . '.';
            }
        }
        $games['testers'] = $testers;
    }
    // The Champions Cup (17 Dec 2026): only when the form has it (an older page leaves it as it is)
    $cupForm = input('cup_form', '') === '1';
    $cup = null;
    if ($cupForm) {
        $cup = ['on' => input('cup_on', '') === '1'];
        foreach (['per_day' => [1, 10, 'A whole number from 1 to 10.'], 'win_coins' => [0, 1000, 'A whole number of coins from 0 to 1,000 (0 for none).'],
            'bonus' => [0, 5000, 'A whole number of coins from 0 to 5,000 (0 for none).']] as $k => [$lo, $hi, $msg]) {
            $v = trim((string) input('cup_' . $k, ''));
            if (!dtcoin_digits($v) || (int) $v < $lo || (int) $v > $hi) {
                $errors['cup_' . $k] = $msg;
            }
            $cup[$k] = (int) $v;
        }
        $namesRaw = (string) input('cup_names', '');
        $cup['names'] = trim($namesRaw) === '' ? null : dtcup_parse_names($namesRaw);
        if (trim($namesRaw) !== '' && $cup['names'] === null) {
            $errors['cup_names'] = 'At least 7 different team names, one on each line (2 to 30 characters each).';
        }
    }
    if ($errors) {
        flash('Nothing saved yet. Check the boxes marked in red.', 'bad');
        dreamteam_coins($errors, $form);
        return;
    }
    foreach ($amounts as $k => $v) {
        dtc_set('dt_coins_' . $k, (string) $v);
    }
    dtc_set('dt_coins_from', $from);
    dtc_set('dt_coins_on', $on ? '1' : '0');
    dtc_set('dt_coins_starter', (string) (int) $starter);
    dtc_set('dt_shop_open', input('open', '') === '1' ? '1' : '0');
    foreach ($packs as $type => $p) {
        dtc_set('dt_shop_' . $type . '_price', (string) $p['price']);
        dtc_set('dt_shop_' . $type . '_odds', dtcoin_odds_string($p['odds']));
    }
    foreach ($scan as $n => $vals) {
        dtc_set('dt_scan_odds_' . $n, implode(',', $vals));
    }
    dtc_set('dt_scan_odds_potw', implode(',', $potwOdds));
    $coach = null;
    if ($coachForm) {
        $coach = ['on' => input('coach_on', '') === '1', 'daily' => (int) $coachDaily];
        dtc_set('dt_coach_on', $coach['on'] ? '1' : '0');
        dtc_set('dt_coach_daily', (string) $coach['daily']);
        if ($coachSatSent) {
            $coach['saturday'] = (int) $coachSat;
            dtc_set('dt_coach_saturday', (string) $coach['saturday']);
        }
    }
    $match = null;
    if ($matchForm) {
        $match = ['on' => input('match_on', '') === '1', 'per_day' => (int) $matchPer, 'win_coins' => (int) $matchCoins];
        dtc_set('dt_match_on', $match['on'] ? '1' : '0');
        dtc_set('dt_match_per_day', (string) $match['per_day']);
        dtc_set('dt_match_win_coins', (string) $match['win_coins']);
    }
    if ($gamesForm) {
        foreach (array_keys(DTG_DEFAULTS) as $g) {
            $v = $games[$g];
            dtc_set('dt_' . $g . '_on', $v['on'] ? '1' : '0');
            dtc_set('dt_' . $g . '_coins', (string) $v['coins']);
        }
        dtc_set('dt_pens_odds', implode(',', $games['pens']['odds']));
        dtc_set('dt_predict_kickoff', $games['predict']['kickoff']);
        dtc_set('dt_games_testers', implode(',', $games['testers']));
    }
    if ($cupForm) {
        dtc_set('dt_cup_on', $cup['on'] ? '1' : '0');
        dtc_set('dt_cup_per_day', (string) $cup['per_day']);
        dtc_set('dt_cup_win_coins', (string) $cup['win_coins']);
        dtc_set('dt_cup_bonus', (string) $cup['bonus']);
        dtc_set('dt_cup_names', $cup['names'] === null || $cup['names'] === DTCUP_NAMES ? '' : implode("\n", $cup['names']));
    }
    audit('dt_coins_settings', null, null, ['amounts' => $amounts, 'on' => $on, 'from' => $from, 'starter' => (int) $starter, 'packs' => $packs, 'scan' => $scan, 'potw' => $potwOdds, 'coach' => $coach, 'match' => $match, 'games' => $gamesForm ? $games : null, 'cup' => $cup]);
    flash('Coin settings saved. The cards app uses them straight away.');
    redirect('/cards/coins');
}

function dtc_child_or_404(int $id): array
{
    return Db::one(
        'SELECT ch.id, ch.first_name, ch.last_name, ch.family_id, f.name AS family_name FROM children ch LEFT JOIN families f ON f.id = ch.family_id WHERE ch.id = ?',
        [$id]
    ) ?? not_found();
}

/** GET /cards/coins/child/{id} — one child's coins: what they earned, spent, and were given. */
function dreamteam_coins_child(int $id): void
{
    dtc_require();
    $child = dtc_child_or_404($id);
    $s = dtcoin_settings(Db::pdo());
    $account = dtcoin_account(Db::pdo(), $id, $s);
    $staffNames = [];
    foreach (Db::all("SELECT k.id, u.name FROM dt_coins k JOIN users u ON u.id = k.created_by WHERE k.child_id = ? AND k.kind = 'staff'", [$id]) as $r) {
        $staffNames[(int) $r['id']] = (string) $r['name'];
    }
    render('cards/coins_child', compact('child', 's', 'account', 'staffNames') + ['title' => 'Coins: ' . $child['first_name']]);
}

/** POST /cards/coins/child/{id} — admin: give coins (e.g. a prize) or take some off (e.g. a register mistake). */
function dreamteam_coins_adjust(int $id): void
{
    dtc_require_admin();
    $child = dtc_child_or_404($id);
    $raw = trim((string) input('coins', ''));
    $note = mb_substr(trim((string) input('note', '')), 0, 160);
    $n = preg_match('/^[+-]?\d{1,6}$/', $raw) ? (int) $raw : 0;
    if ($n === 0 || $note === '') {
        flash('Type the coins (use a minus to take coins off) and a reason the family will see.', 'bad');
        redirect('/cards/coins/child/' . $id);
    }
    Db::insert('dt_coins', ['child_id' => $id, 'coins' => $n, 'kind' => 'staff', 'note' => $note, 'created_by' => Auth::id()]);
    audit('dt_coins_adjusted', 'child', $id, ['coins' => $n, 'note' => $note]);
    flash(($n > 0 ? 'Gave ' . number_format($n) . ' coins to ' : 'Took ' . number_format(-$n) . ' coins off ') . $child['first_name'] . '.');
    redirect('/cards/coins/child/' . $id);
}
