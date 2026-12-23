<?php
declare(strict_types=1);

/*
 * Lapsing some classes but not all (10 Nov 2026). The lapse form lists each class place with a tick box.
 * All ticked = the whole account lapses as before (lapsing.php). Some unticked = only the ticked places lapse:
 *   - next term's places that haven't started are removed now (unpaid invoices with no payments voided), as before;
 *   - lapse today: the child leaves the ticked live class now;
 *   - lapse later: the ticked live place is marked Not renewing with its last session the day before, and the
 *     not-renewing job (notrenewing.php) takes them out of it the day after;
 *   - a child left with no class can go into the chosen Lapsed Members class; a child who keeps a class doesn't;
 *   - the account keeps its status (e.g. Active Member / Live DD), and no family lapse is booked.
 */

/** The places ticked on the lapse form when only some of them lapse, or null to lapse the whole account. */
function lapse_partial_pick(int $fid, array $places): ?array
{
    if ((string) input('places_form', '') !== '1' || !$places) {
        return null;
    }
    $picked = array_map('intval', (array) input('lapse_place', []));
    $chosen = array_values(array_filter($places, fn ($p) => in_array((int) $p['id'], $picked, true)));
    if (!$chosen) {
        flash('Tick the class (or classes) that are lapsing.', 'bad');
        redirect("/families/$fid/lapse");
    }
    if (count($chosen) === count($places)) {
        return null;
    }
    if (lapse_pending($fid)) {
        flash('A lapse of the whole account is already booked. Press “Renewing after all” on the family page to cancel it, then lapse just the one class.', 'bad');
        redirect("/families/$fid/lapse");
    }
    return $chosen;
}

/** Lapse just the chosen places; the account keeps its status. Redirects to the family page. */
function lapse_partial_save(int $fid, array $family, array $places, array $chosen, array $classes, string $on, string $reason, string $me): void
{
    if (function_exists('nr_ready')) {
        nr_ready();
    }
    $today = date('Y-m-d');
    $now = $on <= $today;
    $why = 'Lapsed' . ($reason !== '' ? ' — ' . $reason : '');
    $chosenIds = array_map(fn ($p) => (int) $p['id'], $chosen);
    $losing = [];
    $kept = [];
    $keeps = [];
    foreach ($places as $p) {
        if (in_array((int) $p['id'], $chosenIds, true)) {
            $losing[(int) $p['child_id']] = true;
        } else {
            $keeps[(int) $p['child_id']] = true;
            $kept[] = $p['first_name'] . ' keeps ' . $p['programme'];
        }
    }
    // Lapsed Members class only for a child with no class left
    $lapseTo = [];
    foreach ($classes as $cid => $pid) {
        if ((int) $pid > 0 && isset($losing[(int) $cid]) && !isset($keeps[(int) $cid])) {
            $lapseTo[(int) $cid] = (int) $pid;
        }
    }

    $lines = [];
    $voided = [];
    $leavingLater = [];
    $pdo = Db::pdo();
    $pdo->beginTransaction();
    try {
        foreach ($chosen as $p) {
            $notStarted = $p['programme_status'] === 'pending' && (!$p['starts_on'] || $p['starts_on'] > $today);
            if ($notStarted) {
                $voided = array_merge($voided, lapse_leave($p, $today, $why, true));
                $lines[] = $p['first_name'] . ' removed from ' . $p['programme'];
            } elseif ($now) {
                lapse_leave($p, $on, $why, false);
                $lines[] = $p['first_name'] . ' left ' . $p['programme'];
            } else {
                $until = date('Y-m-d', strtotime($on . ' -1 day'));
                if ($p['ends_on'] && $until >= $p['ends_on']) {
                    $until = null; // end of term
                }
                Db::run(
                    'UPDATE enrolments SET not_renewing = 1, not_renewing_reason = ?, not_renewing_on = ?, not_renewing_until = ?, not_renewing_to = ? WHERE id = ?',
                    [$reason !== '' ? $reason : 'Lapsing', $today, $until, $lapseTo[(int) $p['child_id']] ?? null, $p['id']]
                );
                $last = $until ? fdate($until) : 'the end of term';
                enrolment_note((int) $p['child_id'], 'Not renewing ' . $p['programme'] . ': lapsing this class only, last session ' . $last . ($reason !== '' ? ' (' . $reason . ')' : '') . '.');
                $lines[] = $p['first_name'] . ' stays in ' . $p['programme'] . ' until ' . $last . ', then leaves';
                $leavingLater[(int) $p['child_id']] = true;
            }
        }
        // Into the Lapsed Members class now, unless a class they're leaving later moves them across on the day
        foreach ($lapseTo as $cid => $pid) {
            if ($now || !isset($leavingLater[$cid])) {
                if ($n = lapse_enrol($cid, $fid, $pid)) {
                    $lines[] = Db::value('SELECT first_name FROM children WHERE id = ?', [$cid]) . ' into ' . $n;
                }
            }
        }
        $status = (string) $family['membership_status'];
        Db::insert('notes', ['related_type' => 'family', 'related_id' => $fid, 'user_id' => Auth::id(),
            'body' => "CLASS LAPSE by $me" . ($reason !== '' ? " ($reason)" : '') . ': ' . implode('; ', $lines) . '.'
                . ($kept ? ' ' . implode('; ', $kept) . '.' : '')
                . ' Status stays ' . ($status !== '' ? $status : 'as it was') . '.'
                . ($voided ? ' Unpaid invoice #' . implode(', #', $voided) . ' voided.' : '')]);
        $pdo->commit();
    } catch (Throwable $ex) {
        $pdo->rollBack();
        throw $ex;
    }
    if (function_exists('lr_after_partial_lapse')) {
        lr_after_partial_lapse($fid, $chosen, $reason, $on);
    }
    audit('family_class_lapse', 'family', $fid, ['places' => $chosenIds, 'on' => $on, 'reason' => $reason, 'lapse_to' => $lapseTo]);
    flash(implode('. ', $lines) . '. ' . implode('. ', $kept) . '. ' . $family['name'] . ' stays ' . ($family['membership_status'] ?: 'on their current status') . '.');
    redirect("/families/$fid");
}
