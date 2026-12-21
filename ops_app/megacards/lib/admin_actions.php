<?php
declare(strict_types=1);

/** Handles every admin form post, then redirects back. */
function mc_admin_handle(PDO $db, array $user): void
{
    $back = mc_post('back', '?p=orders');
    if (!preg_match('/^\?p=[a-z]+[A-Za-z0-9=&_%+.@\-]*(#[a-z0-9\-]+)?$/', $back)) {
        $back = '?p=orders';
    }
    if (!mc_csrf_ok()) {
        mc_flash('That page had been open a while, so nothing was saved. Please try again.', 'err');
        mc_redirect($back);
    }

    $id = (int)mc_post('id');
    $do = mc_post('do');
    try {
        switch ($do) {
            /* ----- cards ----- */
            case 'card_save':
                $card = mc_card($db, $id);
                if (!$card) {
                    break;
                }
                $sid = (int)mc_post('section_id');
                $data = ['name' => mc_clip(mc_post('name'), 120), 'subtitle' => mc_clip(mc_post('subtitle'), 120), 'team' => mc_clip(mc_post('team'), 80), 'section_id' => $sid > 0 ? $sid : null];
                if ($data['section_id'] !== ($card['section_id'] === null ? null : (int)$card['section_id'])) {
                    $data['sort_order'] = mc_next_sort($db, $data['section_id']);
                }
                $files = mc_files('photo');
                if ($files) {
                    $data['image'] = mc_save_card_image($files[0], $id);
                }
                mc_update_card($db, $id, $data);
                if (!empty($data['image'])) {
                    mc_delete_card_image($card['image']);
                }
                $updated = mc_card($db, $id);
                $gap = mc_card_gap($updated);
                mc_flash(($updated['name'] !== '' ? $updated['name'] : 'Card') . ' saved.' . ($gap ? ' ' . $gap . ' before it shows on the shop.' : ' It is on the shop.'));
                $back = '?p=cards#card-' . $id;
                break;
            case 'card_toggle':
                $card = mc_card($db, $id);
                if ($card) {
                    mc_update_card($db, $id, ['is_active' => (int)$card['is_active'] === 1 ? 0 : 1]);
                    mc_flash((int)$card['is_active'] === 1 ? 'Card hidden from the shop.' : 'Card shown on the shop again.');
                }
                $back = '?p=cards#card-' . $id;
                break;
            case 'card_feature':
                $card = mc_card($db, $id);
                if ($card) {
                    mc_update_card($db, $id, ['is_featured' => (int)$card['is_featured'] === 1 ? 0 : 1]);
                    mc_flash((int)$card['is_featured'] === 1 ? 'Taken off the top of the shop.' : 'Added to the top of the shop (the first 3 featured cards show there).');
                }
                $back = '?p=cards#card-' . $id;
                break;
            case 'card_up':
            case 'card_down':
                mc_move_card($db, $id, $do === 'card_up' ? -1 : 1);
                $back = '?p=cards#card-' . $id;
                break;
            case 'card_delete':
                mc_delete_card($db, $id);
                mc_flash('Card deleted.');
                $back = '?p=cards';
                break;
            case 'photos_add':
                $sid = (int)mc_post('section_id');
                $sid = $sid > 0 ? $sid : null;
                $useNames = mc_post('use_names') === '1';
                $files = mc_files('photos');
                if (!$files) {
                    mc_flash('Choose one or more photos first.', 'err');
                    break;
                }
                $ok = 0;
                $bad = [];
                foreach ($files as $f) {
                    $cid = mc_insert_card($db, $sid, $useNames ? mc_name_from_filename((string)$f['name']) : '');
                    try {
                        mc_update_card($db, $cid, ['image' => mc_save_card_image($f, $cid)]);
                        $ok++;
                    } catch (RuntimeException $ex) {
                        $db->prepare('DELETE FROM mega_cards WHERE id = ?')->execute([$cid]);
                        $bad[] = $f['name'] . ' (' . $ex->getMessage() . ')';
                    }
                }
                if ($ok) {
                    mc_flash($ok . ' card' . ($ok === 1 ? '' : 's') . ' added.' . ($useNames ? ' Check the names, they came from the file names.' : ' Type a name under each one to put it on the shop.'));
                }
                if ($bad) {
                    mc_flash('Not added: ' . implode('; ', $bad), 'err');
                }
                $back = '?p=cards';
                break;
            case 'slots_add':
                $n = max(1, min(50, (int)mc_post('count')));
                $sid = (int)mc_post('section_id');
                for ($i = 0; $i < $n; $i++) {
                    mc_insert_card($db, $sid > 0 ? $sid : null);
                }
                mc_flash($n . ' empty slot' . ($n === 1 ? '' : 's') . ' added.');
                $back = '?p=cards';
                break;

            /* ----- sections ----- */
            case 'section_save':
                if (mc_post('name') === '') {
                    mc_flash('Give the section a name.', 'err');
                    break;
                }
                mc_save_section($db, $id ?: null, mc_post('name'));
                mc_flash($id ? 'Section renamed.' : 'Section added.');
                $back = '?p=cards';
                break;
            case 'section_up':
            case 'section_down':
                mc_move_section($db, $id, $do === 'section_up' ? -1 : 1);
                $back = '?p=cards';
                break;
            case 'section_delete':
                mc_delete_section($db, $id);
                mc_flash('Section deleted. Its cards are now under "No section".');
                $back = '?p=cards';
                break;

            /* ----- settings ----- */
            case 'settings_save':
                $priceIn = str_replace(['£', ',', ' '], '', mc_post('price'));
                $current = mc_settings($db);
                if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $priceIn) || (float)$priceIn < 1) {
                    mc_flash('The price needs to be a number like 25 or 25.00. It was not changed.', 'err');
                    $priceIn = number_format((int)$current['price_pence'] / 100, 2, '.', '');
                }
                $price = (float)$priceIn;
                $date = mc_post('deadline_date');
                if ($date !== '' && !DateTimeImmutable::createFromFormat('!Y-m-d', $date)) {
                    $date = '';
                }
                $link = mc_post('stripe_payment_link');
                if ($link !== '' && !preg_match('#^https://(buy\.stripe\.com|checkout\.stripe\.com)/#', $link)) {
                    mc_flash('The payment link must be a Stripe link (https://buy.stripe.com/...). It was not saved.', 'err');
                    $link = $current['stripe_payment_link'];
                }
                $code = mc_clip(mc_post('access_code'), 40);
                if ($code !== '' && (!preg_match('/^[A-Za-z0-9 \-]+$/', $code) || strlen(mc_code_norm($code)) < 4)) {
                    mc_flash("The members' code needs at least 4 letters or numbers (no other symbols). It was not changed.", 'err');
                    $code = $current['access_code'];
                }
                $notify = mc_post('notify_email');
                mc_save_settings($db, [
                    'shop_open' => mc_post('shop_open') === '1' ? '1' : '0',
                    'price_pence' => (string)max(100, (int)round($price * 100)),
                    'deadline_date' => $date,
                    'deadline_label' => mc_clip(mc_post('deadline_label'), 40),
                    'hero_title' => mc_clip(mc_post('hero_title'), 120) ?: MC_DEFAULT_SETTINGS['hero_title'],
                    'hero_text' => mc_clip(mc_post('hero_text'), 400),
                    'collection_text' => mc_clip(mc_post('collection_text'), 300),
                    'card_size' => mc_clip(mc_post('card_size'), 200),
                    'closed_text' => mc_clip(mc_post('closed_text'), 300),
                    'stripe_payment_link' => $link,
                    'access_code' => $code,
                    'notify_email' => filter_var($notify, FILTER_VALIDATE_EMAIL) ? $notify : MC_DEFAULT_SETTINGS['notify_email'],
                ]);
                mc_flash('Settings saved.');
                $back = '?p=settings';
                break;

            /* ----- orders ----- */
            case 'status_bulk':
                $ids = array_map('intval', (array)($_POST['ids'] ?? []));
                $status = mc_post('status');
                $n = mc_set_status($db, $ids, $status);
                mc_flash($n ? $n . ' order' . ($n === 1 ? '' : 's') . ' marked ' . strtolower(MC_STATUSES[$status] ?? '') . '.' : 'Tick at least one order first.', $n ? 'ok' : 'err');
                break;
            case 'order_status':
                $status = mc_post('status');
                $order = mc_order($db, $id);
                if ($order && isset(MC_STATUSES[$status])) {
                    $wasAwaiting = $order['status'] === 'awaiting_payment';
                    mc_set_status($db, [$id], $status);
                    if ($status === 'paid' && $wasAwaiting && mc_post('send_email') === '1') {
                        mc_send_paid_emails(mc_order($db, $id), mc_settings($db));
                    }
                    mc_flash('Order ' . $order['ref'] . ' marked ' . strtolower(MC_STATUSES[$status]) . '.');
                }
                $back = '?p=order&id=' . $id;
                break;
            case 'order_check':
                $order = mc_order($db, $id);
                if ($order) {
                    $r = mc_stripe_sync($db, $order);
                    $msg = ['paid' => 'Stripe says this order is paid.', 'unpaid' => 'Stripe has no payment for this order yet.', 'no-session' => 'This order has no Stripe checkout to check.'][$r];
                    mc_flash($msg, $r === 'paid' ? 'ok' : 'err');
                }
                $back = '?p=order&id=' . $id;
                break;
            /* ----- unfinished checkouts ----- */
            case 'unfinished_remind':
                $back = '?p=unfinished';
                $order = mc_order($db, $id);
                $row = $order && mc_resumable($order) ? mc_unfinished_for($db, $order) : null;
                $settings = mc_settings($db);
                if (!$row) {
                    mc_flash('That family has paid or the order was cancelled, so no reminder was sent.', 'err');
                    break;
                }
                $back = '?p=unfinished#u-' . (int)$row['id'];
                if (!mc_shop_open($settings)) {
                    mc_flash('The shop is closed, so no reminder was sent. Open it in Settings first.', 'err');
                    break;
                }
                if ($row['in_progress']) {
                    mc_flash($row['parent_name'] . ' started less than an hour ago and may still be paying, so no reminder was sent yet.', 'err');
                    break;
                }
                // always remind about their latest attempt, whichever row was clicked
                $latest = mc_order($db, (int)$row['id']);
                if (!$latest || !mc_send_reminder($latest, $settings)) {
                    mc_flash('The reminder could not be sent to ' . $row['email'] . '. Check the address on the order.', 'err');
                    break;
                }
                mc_mark_reminded($db, $latest, (string)($user['name'] ?? $user['email'] ?? ''));
                mc_flash('Reminder sent to ' . $row['parent_name'] . ' (' . $row['email'] . ').');
                break;
            case 'unfinished_check':
                [$checked, $paid, $failed] = mc_stripe_check_unfinished($db);
                if ($checked === 0 && $failed === 0) {
                    mc_flash('There was nothing to check with Stripe.', 'err');
                } else {
                    mc_flash('Checked ' . $checked . ' with Stripe. ' . ($paid ? $paid . ' had actually paid and ' . ($paid === 1 ? 'is' : 'are') . ' now under Paid, with their confirmation emailed.' : 'None of them had paid.')
                        . ($failed ? ' ' . $failed . ' could not be checked just now, so please try again later.' : ''), $failed ? 'err' : 'ok');
                }
                $back = '?p=unfinished';
                break;
            case 'order_note':
                mc_save_note($db, $id, mc_post('note'));
                mc_flash('Note saved.');
                $back = '?p=order&id=' . $id;
                break;
            case 'print_done':
                $ids = array_map('intval', explode(',', mc_post('ids')));
                $n = mc_set_status($db, $ids, 'printed');
                mc_flash($n . ' order' . ($n === 1 ? '' : 's') . ' marked printed. They are now on the hand-out list.');
                $back = '?p=print';
                break;
            case 'collected':
                mc_set_status($db, [$id], 'collected');
                mc_flash('Marked as handed out.');
                $back = '?p=handout';
                break;
            default:
                mc_flash('Nothing to do.', 'err');
        }
    } catch (RuntimeException $ex) {
        mc_flash($ex->getMessage(), 'err');
    }
    mc_redirect($back);
}
