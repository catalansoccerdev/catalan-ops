<?php
declare(strict_types=1);

/*
 * Tags vs payment references (20 Oct 2026). In 6B the Tags box held two different things:
 *  - real tags: the customer's place in the system (META, hot lead, NR, camp lists …)
 *  - payment references: recurring card ("RC 1/M £45"), one-off payments ("OO 29/10 £70"),
 *    standing orders ("SO …") and Direct Debit references for Smart Debit (CS12345, BCS…, CCS…, DCS…).
 * Every tag now has a kind. Only kind 'tag' shows in the tag lists, filters and chips; the others show as
 * "Payment references" in the family sidebar and have their own filter. RC tags keep driving card schedules.
 */

const TAG_KINDS = [
    'tag' => 'Tag',
    'rc' => 'Recurring card',
    'oo' => 'One-off payment',
    'dd' => 'Direct Debit ref',
    'so' => 'Standing order',
    'pay' => 'Cash / other payment',
    'split' => '3-way split (Option 3)',
    'full' => 'Full term payer',
];
const TAG_KIND_SHORT = ['tag' => 'Tag', 'rc' => 'RC', 'oo' => 'One-off', 'dd' => 'DD ref', 'so' => 'SO', 'pay' => 'Pay', 'split' => 'Option 3', 'full' => 'Full term'];

/** What a tag name is, from how it's written. */
function tag_kind_of(string $name): string
{
    $s = trim($name);
    // Pays the whole term in one go (billed a different amount)
    if (preg_match('/^(FULL\s*TERM(\s*PAYER)?|FTP)$/i', $s)) {
        return 'full';
    }
    // "Option 3": the term paid in three instalments
    if (preg_match('/^OPT\w*\s*3$/i', $s)) {
        return 'split';
    }
    if (preg_match('/^[A-H]?CS\s?C?\d{4,6}$/i', $s)) {
        return 'dd';
    }
    if (preg_match('/^(TERMLY\s+)?R[CT]\b/i', $s) || preg_match('/\bRC\b/i', $s)) {
        return 'rc';
    }
    if (preg_match('/^(OO|PAYING)\b/i', $s)) {
        return 'oo';
    }
    if (preg_match('/^SO\b/i', $s)) {
        return 'so';
    }
    // Anything carrying a CS number (CS, BCS, CCS, DCS, CSC, BSC …) or a CAT151 reference is a payment reference
    if (preg_match('/CAT151/i', $s) || preg_match('/\b(?=[A-Z]*C)(?=[A-Z]*S)[A-Z]{2,5}\s?\d{4,6}\b/i', $s) || preg_match('/\bC\d{5}\b/i', $s)) {
        return 'dd';
    }
    // Cash payers, childcare vouchers (CCV), annual plans and anything with a £ amount: how they pay, not a tag
    if (preg_match('/\b(CASH|ANNUAL|CCV)\b|£/iu', $s)) {
        return 'pay';
    }
    return 'tag';
}

/** Adds tags.kind the first time it's needed and sorts every existing tag. */
function tag_kinds_ready(): void
{
    static $ready = false;
    if ($ready) {
        return;
    }
    $ready = true;
    if (Db::one("SHOW COLUMNS FROM tags LIKE 'kind'")) {
        return;
    }
    Db::run("ALTER TABLE tags ADD COLUMN kind VARCHAR(8) NOT NULL DEFAULT 'tag', ADD INDEX idx_tag_kind (kind)");
    foreach (Db::all('SELECT id, name FROM tags') as $t) {
        $k = tag_kind_of((string) $t['name']);
        if ($k !== 'tag') {
            Db::run('UPDATE tags SET kind = ? WHERE id = ?', [$k, $t['id']]);
        }
    }
}

/** POST /families/{id}/payref — add a payment reference (RC / one-off / DD ref / SO). */
function families_payref_add(int $id): void
{
    Auth::require();
    tag_kinds_ready();
    Db::one('SELECT id FROM families WHERE id = ?', [$id]) ?? not_found();
    $kind = (string) input('kind', '');
    $ref = tag_clean((string) input('ref', ''));
    $back = "/families/$id#side";
    // 10 Nov 2026: DD references (what the Smart Debit run uses) are kept apart from payment methods
    // (Option 3, full term, RC …). A CS/BCS-style reference is always saved as a DD reference.
    // 11 Dec 2026: Smart Debit references can also look like CAT151-DEF6M3XAS1 (already used on several Live DD accounts)
    $isDdRef = (bool) preg_match('/^[A-H]?CS\s?C?\d{4,6}$/i', $ref) || (bool) preg_match('/^CAT\d{2,4}-[A-Z0-9]{6,16}$/i', $ref);
    if ($kind === 'dd' && !$isDdRef) {
        flash('That doesn\'t look like a Direct Debit reference. It should look like CS12345, BCS12345 or CAT151-DEF6M3XAS1.', 'bad');
        redirect($back);
    }
    if (in_array($kind, ['split', 'full'], true)) {
        // Option 3 / full term are payment methods with one shared label each; a DD reference typed in goes on separately
        if ($isDdRef) {
            $ddRef = strtoupper(preg_replace('/\s+/', '', $ref));
            $ddTid = tag_id($ddRef);
            Db::run("UPDATE tags SET kind = 'dd' WHERE id = ?", [$ddTid]);
            if (tag_add('family', $id, $ddRef)) {
                Db::insert('notes', ['related_type' => 'family', 'related_id' => $id, 'user_id' => Auth::id(), 'body' => 'Direct Debit reference added: ' . $ddRef]);
            }
        }
        $ref = $kind === 'full' ? 'Full term payer' : '3-way split';
    } elseif ($kind !== 'dd' && $isDdRef) {
        $kind = 'dd';
    }
    if ($ref === '' || !isset(TAG_KINDS[$kind]) || $kind === 'tag') {
        flash('Type the payment reference and pick what it is.', 'bad');
        redirect($back);
    }
    $tid = tag_id($ref);
    Db::run('UPDATE tags SET kind = ? WHERE id = ?', [$kind, $tid]);
    if (tag_add('family', $id, $ref)) {
        Db::insert('notes', ['related_type' => 'family', 'related_id' => $id, 'user_id' => Auth::id(),
            'body' => TAG_KINDS[$kind] . ' reference added: ' . $ref]);
        audit('payref_added', 'family', $id, ['kind' => $kind, 'ref' => $ref]);
        flash(TAG_KINDS[$kind] . ' reference added: ' . $ref);
    } else {
        flash('That reference is already on the account.');
    }
    redirect($back);
}

/** POST /tags/{id}/kind — move a tag to a different kind (e.g. a tag that is really a DD reference). */
function tags_set_kind(int $id): void
{
    Auth::require();
    tag_kinds_ready();
    $tag = Db::one('SELECT * FROM tags WHERE id = ?', [$id]) ?? not_found();
    $kind = (string) input('kind', 'tag');
    if (!isset(TAG_KINDS[$kind])) {
        $kind = 'tag';
    }
    Db::run('UPDATE tags SET kind = ? WHERE id = ?', [$kind, $id]);
    audit('tag_kind', null, null, ['tag' => $tag['name'], 'kind' => $kind]);
    flash('“' . $tag['name'] . '” is now: ' . TAG_KINDS[$kind] . '.');
    $back = (string) input('back', '/tags');
    redirect(str_starts_with($back, '/tags') ? $back : '/tags');
}