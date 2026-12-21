<?php
declare(strict_types=1);

/*
 * New Members classes (20 Oct 2026). Every new member also goes into the term's "New Members" class.
 * Those classes came over from 6B as "complete", so they weren't in the Add to class lists. The two most
 * recent New Members classes can now be picked, and Log a sale adds a new member to the current one.
 */

/**
 * New Members classes that can be picked: this term's and any later term's (12 Nov 2026).
 * The term comes from the class name, e.g. "(Sept-Dec 26)", or its start date (class_term_range).
 * Before, it was "the newest by id + any not started yet", so once next term's class was set up by the
 * rollover, this term's dropped out and new members went into next term's class.
 */
function nm_term_of(array $p): string
{
    if (function_exists('class_term_range')) {
        return (string) class_term_range((string) ($p['starts_on'] ?? ''), (string) $p['name'])[0];
    }
    return (string) ($p['starts_on'] ?? '');
}

function nm_now_term(): string
{
    return function_exists('term_range') ? (string) term_range(date('Y-m-d'))[0] : date('Y-m-d');
}

function nm_class_ids(): array
{
    static $ids = null;
    if ($ids !== null) {
        return $ids;
    }
    $all = Db::all("SELECT id, name, starts_on FROM programmes WHERE archived = 0 AND name LIKE 'New Member%' ORDER BY id DESC");
    $now = nm_now_term();
    $ids = [];
    foreach ($all as $p) {
        if (nm_term_of($p) >= $now) {
            $ids[] = (int) $p['id'];
        }
    }
    if (!$ids && $all) {
        $ids = [(int) $all[0]['id']];
    }
    return $ids;
}

/** For SQL: "id1,id2" (or "0" when there are none). */
function nm_ids_sql(): string
{
    return implode(',', nm_class_ids() ?: [0]);
}

function nm_is(array $programme): bool
{
    return in_array((int) $programme['id'], nm_class_ids(), true);
}

/** This term's New Members class (by term, 12 Nov 2026), else the newest one that has started, else the newest. */
function nm_current(): ?array
{
    $ids = nm_class_ids();
    if (!$ids) {
        return null;
    }
    $in = implode(',', $ids);
    $rows = Db::all("SELECT * FROM programmes WHERE id IN ($in) ORDER BY id DESC");
    $now = nm_now_term();
    foreach ($rows as $p) {
        if (nm_term_of($p) === $now) {
            return $p;
        }
    }
    foreach ($rows as $p) {
        if (!$p['starts_on'] || $p['starts_on'] <= date('Y-m-d')) {
            return $p;
        }
    }
    return $rows[0] ?? null;
}

/**
 * The New Members class for a child joining a class (12 Nov 2026, Matt): it goes by the term of their FIRST class.
 * Joining a Sep–Dec class now → New Members (Sep–Dec); joining a Jan–Mar class → New Members (Jan–Mar).
 * The first class is in the joined class's term (from its name, or its start date), but never earlier than this term.
 */
function nm_first_term(?array $programme): string
{
    $now = nm_now_term();
    if (!$programme) {
        return $now;
    }
    $t = nm_term_of($programme);
    return $t > $now ? $t : $now;
}

/** The New Members class for a term (newest if there are two), or null if it hasn't been set up yet. */
function nm_for_term(string $term): ?array
{
    foreach (Db::all("SELECT * FROM programmes WHERE archived = 0 AND name LIKE 'New Member%' ORDER BY id DESC") as $p) {
        if (nm_term_of($p) === $term) {
            return $p;
        }
    }
    return null;
}

/** Put a child in the New Members class for the term of their first class (no invoice). Returns a message, or null if nothing was done. */
function nm_add_child(int $childId, ?int $familyId, ?array $programme = null): ?string
{
    if (!$childId) {
        return null;
    }
    $nm = nm_for_term(nm_first_term($programme));
    if (!$nm && !$programme) {
        $nm = nm_current();
    }
    if (!$nm) {
        $first = (string) Db::value('SELECT first_name FROM children WHERE id = ?', [$childId]);
        return 'There\'s no New Members class for that term yet, so ' . ($first ?: 'the child') . ' wasn\'t added to one.';
    }
    $existing = Db::one('SELECT * FROM enrolments WHERE programme_id = ? AND child_id = ?', [$nm['id'], $childId]);
    if ($existing && $existing['status'] === 'active') {
        return null;
    }
    if ($existing) {
        Db::run("UPDATE enrolments SET status = 'active', left_on = NULL, left_reason = NULL, moved_to = NULL, trial = 0, trial_on = NULL,
                 joined_on = ? WHERE id = ?", [date('Y-m-d'), $existing['id']]);
    } else {
        Db::insert('enrolments', ['programme_id' => $nm['id'], 'child_id' => $childId, 'family_id' => $familyId,
            'status' => 'active', 'joined_on' => date('Y-m-d'), 'trial' => 0]);
    }
    if (function_exists('enrolment_note')) {
        enrolment_note($childId, 'Added to ' . $nm['name'] . '.');
    }
    $first = (string) Db::value('SELECT first_name FROM children WHERE id = ?', [$childId]);
    return ($first ?: 'Child') . ' added to ' . $nm['name'] . '.';
}