<?php
/**
 * Player reports for the parent account (26 Nov 2026). PHP 7.4 like the rest of playerreports/.
 * Builds a report exactly as Ops does (prp_settings + prp_player + prp_model in controllers/preports.php),
 * so parents see the wording staff checked. The portal does its own database reads.
 */

declare(strict_types=1);

require_once __DIR__ . '/ai.php';

/** The class settings for a batch row (same as prp_settings). */
function rp_parent_settings(array $b): array
{
    $topics = json_decode((string) $b['topics'], true);
    return rp_clean_class([
        'cls' => (string) $b['label'],
        'style' => (string) $b['style'],
        'topics' => is_array($topics) ? $topics : RP_TOPICS_DEFAULT,
        'date' => (string) $b['report_date'],
    ]);
}

/** Age on the report date (same as prp_age). */
function rp_parent_age(?string $dob, string $on): int
{
    if (!$dob || strpos($dob, '0000') === 0) {
        return 0;
    }
    try {
        return (new DateTime($dob))->diff(new DateTime($on))->y;
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * The report as parents get it. $child needs first_name, last_name, date_of_birth;
 * $report is the player_reports row; $batch the player_report_batches row.
 */
function rp_parent_model(array $child, array $report, array $batch): array
{
    $settings = rp_parent_settings($batch);
    $pl = rp_clean_player((array) json_decode((string) $report['data'], true));
    $pl['profile']['fname'] = (string) $child['first_name'];
    $pl['profile']['lname'] = (string) $child['last_name'];
    $age = rp_parent_age(isset($child['date_of_birth']) ? (string) $child['date_of_birth'] : null, $settings['date']);
    if ($age > 0) {
        $pl['profile']['age'] = (string) $age;
    }
    $m = rp_model($pl, $settings);
    $text = $report['text'] ? json_decode((string) $report['text'], true) : null;
    $m = rp_apply_text($m, is_array($text) ? $text : null);
    $m['pdfName'] = rp_pdf_name($m, $settings['date']);
    return $m;
}

/** Band number 1–4 for colours (Developing, Working on it, Good, Excellent). */
function rp_parent_band(array $b): int
{
    $map = ['Developing' => 1, 'Working on it' => 2, 'Good' => 3, 'Excellent' => 4];
    return isset($map[$b['l']]) ? $map[$b['l']] : 3;
}
