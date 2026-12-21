<?php
declare(strict_types=1);

/*
 * Attendance this term at the top of the family page (26 Nov 2026, Matt).
 * One line per child per class this term: sessions attended out of registers taken, %, and missed in a row.
 * Same counting as the retention chips (controllers/retention.php): a register mark of 0 = missed, 1 = attended,
 * blank marks are ignored. Classes = real class names (e.g. "S9. ...") the child was registered in or is enrolled in this term.
 */
function fam_term_attendance(int $fid): array
{
    [$from, $to, $label] = term_range(date('Y-m-d'));
    $upto = min($to, date('Y-m-d'));
    $re = '^[A-Za-z]{1,3}[0-9]+[.]';
    $kids = Db::all('SELECT id, first_name, last_name FROM children WHERE family_id = ? ORDER BY first_name', [$fid]);
    $rows = [];
    foreach ($kids as $c) {
        $cid = (int) $c['id'];
        $progs = [];
        foreach (Db::all("SELECT DISTINCT p.id, p.name FROM attendance a JOIN sessions s ON s.id = a.session_id JOIN programmes p ON p.id = s.programme_id
            WHERE a.child_id = ? AND s.session_date BETWEEN ? AND ? AND p.name REGEXP ?", [$cid, $from, $upto, $re]) as $p) {
            $progs[(int) $p['id']] = $p['name'];
        }
        foreach (Db::all("SELECT p.id, p.name FROM enrolments e JOIN programmes p ON p.id = e.programme_id
            WHERE e.child_id = ? AND e.status = 'active' AND p.name REGEXP ? AND (p.starts_on IS NULL OR p.starts_on <= ?) AND (p.ends_on IS NULL OR p.ends_on >= ?)",
            [$cid, $re, $to, $from]) as $p) {
            $progs[(int) $p['id']] = $p['name'];
        }
        foreach ($progs as $pid => $pname) {
            $marks = array_map(fn ($r) => (int) $r['attended'], Db::all(
                'SELECT a.attended FROM attendance a JOIN sessions s ON s.id = a.session_id
                 WHERE a.child_id = ? AND s.programme_id = ? AND s.session_date BETWEEN ? AND ? AND a.attended IS NOT NULL
                 ORDER BY s.session_date DESC, s.id DESC', [$cid, $pid, $from, $upto]));
            $regs = count($marks);
            $went = count(array_filter($marks, fn ($a) => $a !== 0));
            $streak = 0;
            foreach ($marks as $a) {
                if ($a !== 0) {
                    break;
                }
                $streak++;
            }
            $e = Db::one('SELECT status, not_renewing, trial FROM enrolments WHERE child_id = ? AND programme_id = ? ORDER BY id DESC LIMIT 1', [$cid, $pid]);
            $pct = $regs ? (int) round(100 * $went / $regs) : null;
            $rows[] = ['child' => trim($c['first_name'] . ' ' . (string) $c['last_name']), 'first' => $c['first_name'], 'class' => $pname, 'class_id' => $pid,
                'regs' => $regs, 'went' => $went, 'pct' => $pct, 'streak' => $streak,
                'left' => $e && $e['status'] !== 'active', 'nr' => $e && (int) $e['not_renewing'] === 1, 'trial' => $e && (int) $e['trial'] === 1,
                'level' => $regs === 0 ? 'none' : ($streak >= 2 || $pct < 75 ? 'warn' : 'good')];
        }
    }
    return ['label' => $label, 'rows' => $rows];
}