<?php
declare(strict_types=1);

/**
 * Reads the weekly rota grid from Operations Master (File > Download > CSV or TSV of one grid tab).
 *
 * The grid is laid out as week blocks that start with a "WC - 7th September" cell. Inside a week,
 * each day is a block: a header cell (MON, TUE … SAT) followed by pitch numbers to its right, then
 * a time cell (4.30pm) in the header's column. The names on the time row are the lead coaches;
 * names in the rows underneath (until the next time) are assistants on the same pitch.
 */
final class RotaImport
{
    public const DAYS = ['MON' => 0, 'TUE' => 1, 'WED' => 2, 'THU' => 3, 'FRI' => 4, 'SAT' => 5, 'SUN' => 6];
    public const DAY_NAMES = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];

    /** @return string[][] rows of cells */
    public static function readFile(string $path): array
    {
        $raw = (string) file_get_contents($path);
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);
        $firstLines = implode("\n", array_slice(explode("\n", $raw), 0, 20));
        $delim = substr_count($firstLines, "\t") > substr_count($firstLines, ',') ? "\t" : ',';
        $rows = [];
        $fh = fopen('php://memory', 'w+');
        fwrite($fh, $raw);
        rewind($fh);
        while (($r = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
            $rows[] = array_map(fn($c) => trim((string) $c), $r);
        }
        fclose($fh);
        return $rows;
    }

    /**
     * @return array{weeks: array<string,int>, slots: list<array{date:string,week:string,time:string,pitch:string,role:string,raw:string,name:string,trial:bool}>}
     */
    public static function parse(array $rows, int $year): array
    {
        $slots = [];
        $weeks = [];
        $week = null;          // Monday of the current week (Y-m-d)
        $seenDays = [];        // day labels already used in this week
        $blocks = [];          // active day blocks

        $n = count($rows);
        for ($i = 0; $i < $n; $i++) {
            $row = $rows[$i];
            // New week?
            foreach ($row as $cell) {
                if (preg_match('/^W\/?C\b\s*[-–:]?\s*(.+)$/i', $cell, $m)) {
                    $monday = self::weekStart($m[1], $year);
                    if ($monday) {
                        $week = $monday;
                        $weeks[$week] = $weeks[$week] ?? 0;
                        $seenDays = [];
                        $blocks = [];
                    }
                    break;
                }
            }
            if ($week === null) {
                continue;
            }

            // New day blocks on this row?
            $cols = count($row);
            for ($c = 0; $c < $cols; $c++) {
                $label = strtoupper(substr($row[$c], 0, 3));
                $isLabel = isset(self::DAYS[$label]) && preg_match('/^[A-Za-z]{3,9}$/', $row[$c]);
                $unlabelled = $row[$c] === '' && ($row[$c + 1] ?? '') === '1' && self::time($rows[$i + 1][$c] ?? '') !== null;
                if (!$isLabel && !$unlabelled) {
                    continue;
                }
                $pitches = [];
                for ($p = $c + 1; $p < $cols && preg_match('/^\d{1,3}$/', $row[$p]); $p++) {
                    $pitches[$p] = $row[$p];
                }
                if (!$pitches) {
                    continue;
                }
                // A day that already appeared this week, or an unlabelled block, is the Sunday block.
                $day = $isLabel ? self::DAYS[$label] : 6;
                if ($isLabel && in_array($day, $seenDays, true) && $day === 5) {
                    $day = 6;
                } elseif (!$isLabel && !in_array(5, $seenDays, true)) {
                    $day = 5;
                }
                $seenDays[] = $day;
                $lo = $c;
                $hi = max(array_keys($pitches));
                // Close any block that overlaps these columns.
                $blocks = array_values(array_filter($blocks, fn($b) => $b['hi'] < $lo || $b['lo'] > $hi));
                $blocks[] = ['col' => $c, 'lo' => $lo, 'hi' => $hi, 'pitches' => $pitches, 'day' => $day, 'time' => null, 'header' => $i];
                $c = $hi;
            }

            // Names for each active block
            foreach ($blocks as &$b) {
                if ($b['header'] === $i) {
                    continue;
                }
                $t = self::time($row[$b['col']] ?? '');
                if ($t !== null) {
                    $b['time'] = $t;
                    $role = 'lead';
                } elseif (($row[$b['col']] ?? '') === '' && $b['time'] !== null) {
                    $role = 'assistant';
                } else {
                    continue;
                }
                foreach ($b['pitches'] as $col => $pitch) {
                    $raw = $row[$col] ?? '';
                    if ($raw === '') {
                        continue;
                    }
                    [$name, $trial] = self::cleanName($raw);
                    if ($name === '') {
                        continue;
                    }
                    $date = date('Y-m-d', strtotime($week . ' +' . $b['day'] . ' days'));
                    $slots[] = ['date' => $date, 'week' => $week, 'time' => $b['time'], 'pitch' => $pitch,
                        'role' => $role, 'raw' => $raw, 'name' => $name, 'trial' => $trial];
                    $weeks[$week]++;
                }
            }
            unset($b);
        }
        return ['weeks' => $weeks, 'slots' => $slots];
    }

    /** "7th September" → Monday of that week. */
    public static function weekStart(string $text, int $year): ?string
    {
        $text = trim(preg_replace('/(\d+)(st|nd|rd|th)\b/i', '$1', $text));
        if (!preg_match('/^(\d{1,2})\s+([A-Za-z]{3,9})(?:\s+(\d{4}))?/', $text, $m)) {
            return null;
        }
        $t = strtotime($m[1] . ' ' . $m[2] . ' ' . ($m[3] ?? $year));
        if (!$t) {
            return null;
        }
        $dow = (int) date('N', $t);
        return date('Y-m-d', strtotime('-' . ($dow - 1) . ' days', $t));
    }

    /** "4.30pm", "9.30am", "12.00pm", "1.30PM", "16:30" → "16:30:00". */
    public static function time(string $s): ?string
    {
        if (!preg_match('/^(\d{1,2})[.:](\d{2})\s*(am|pm)?$/i', trim($s), $m)) {
            return null;
        }
        $h = (int) $m[1];
        $min = (int) $m[2];
        $ap = strtolower($m[3] ?? '');
        if ($ap === 'pm' && $h < 12) {
            $h += 12;
        } elseif ($ap === 'am' && $h === 12) {
            $h = 0;
        } elseif ($ap === '' && $h >= 1 && $h <= 7) {
            $h += 12; // afternoon classes written without pm
        }
        if ($h > 23 || $min > 59) {
            return null;
        }
        return sprintf('%02d:%02d:00', $h, $min);
    }

    /** Strip notes like "(Samis old class)", "Ben3s old class" and "TRIAL" from a grid cell. */
    public static function cleanName(string $raw): array
    {
        $s = preg_replace('/\(.*?\)/', ' ', $raw);
        $s = preg_replace('/\b[\w\']+\s+old\s+class\b/i', ' ', $s);
        $trial = (bool) preg_match('/\btrial\b/i', $s);
        $s = preg_replace('/\btrial\b/i', ' ', $s);
        $s = trim(preg_replace('/\s+/', ' ', $s), " -.,");
        return [$s, $trial];
    }

    /** A person's name plus the other names they go by on the sheet. */
    public static function namesFor(array $staff): array
    {
        return array_values(array_filter(array_map('trim', array_merge([$staff['name']], explode(',', (string) ($staff['aliases'] ?? ''))))));
    }

    public static function key(string $name): string
    {
        return strtolower(preg_replace('/\s+/', ' ', trim($name)));
    }

    /** name/alias (lower case) → staff id */
    public static function staffIndex(): array
    {
        $idx = [];
        foreach (Db::all('SELECT id, name, aliases FROM staff') as $s) {
            $idx[self::key($s['name'])] = (int) $s['id'];
            foreach (explode(',', (string) $s['aliases']) as $a) {
                if (trim($a) !== '') {
                    $idx[self::key($a)] = $idx[self::key($a)] ?? (int) $s['id'];
                }
            }
        }
        return $idx;
    }

    /** Find the class running at this day, time and pitch, e.g. "M1. 4.30 Monday (Sep-Dec 2026) Ollie2 P1 MINI". */
    public static function matchClass(string $date, string $time, string $pitch, ?array &$cache = null, array $names = []): ?int
    {
        $day = self::DAY_NAMES[(int) date('N', strtotime($date)) - 1];
        if (!isset($cache[$day])) {
            $cache[$day] = Db::all(
                "SELECT id, name, starts_on, ends_on FROM programmes
                 WHERE archived = 0 AND type = 'class' AND status IN ('live','pending') AND (day_of_week = ? OR name LIKE ?)",
                [$day, '%' . $day . '%']
            );
        }
        $h = (int) substr($time, 0, 2);
        $m = substr($time, 3, 2);
        $h12 = $h > 12 ? $h - 12 : $h;
        $timeRe = '/(?<!\d)' . $h12 . '[.:]' . $m . '(?!\d)/';
        $pitchRe = '/\bP' . preg_quote($pitch, '/') . '\b/i';
        // Two classes can share a pitch and time (e.g. a NINO and a SUPER group coached together), so collect
        // every match and prefer the one named after this coach.
        $current = [];
        $other = [];
        foreach ($cache[$day] as $p) {
            if (!preg_match($timeRe, $p['name']) || !preg_match($pitchRe, $p['name'])) {
                continue;
            }
            $inDates = (!$p['starts_on'] || $p['starts_on'] <= $date) && (!$p['ends_on'] || $p['ends_on'] >= $date);
            if ($inDates) {
                $current[] = $p;
            } else {
                $other[] = $p;
            }
        }
        $found = $current ?: $other;
        foreach ($found as $p) {
            foreach ($names as $n) {
                $n = trim((string) $n);
                if ($n !== '' && preg_match('/(?<![A-Za-z])' . preg_quote($n, '/') . '(?![A-Za-z])/i', $p['name'])) {
                    return (int) $p['id'];
                }
            }
        }
        return $found ? (int) $found[0]['id'] : null;
    }
}
