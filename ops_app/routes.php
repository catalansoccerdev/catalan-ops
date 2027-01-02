<?php
declare(strict_types=1);

/** @var Router $router */

foreach (glob(APP_ROOT . '/controllers/*.php') as $file) {
    require_once $file;
}

// Login / setup (no login needed)
$router->get('/login', 'login_form');
$router->post('/login', 'login_submit');
$router->post('/logout', 'logout');
$router->get('/setup', 'setup_form');
$router->post('/setup', 'setup_submit');

// Dashboard
$router->get('/', 'dashboard');

// Families and children
$router->get('/families', 'families_index');
$router->get('/families/new', 'families_new');
$router->post('/families/new', 'families_create');
$router->get('/families/{id}', 'families_show');
$router->get('/families/{id}/payments', 'families_payments');
$router->post('/families/{id}/rc-day', 'families_rc_day');
$router->get('/families/{id}/dd-link', 'families_dd_link_form');
$router->post('/families/{id}/dd-link', 'families_dd_link');
$router->get('/enquiries/matches', 'enquiries_matches');
$router->post('/api/aircall', 'api_aircall');
$router->get('/calls', 'calls_index');
$router->get('/admin/aircall', 'admin_aircall');
$router->post('/admin/aircall', 'admin_aircall_save');
$router->get('/camps', 'camps_index');
$router->get('/camps/register', 'camps_register');
$router->get('/camps/{id}', 'camps_show');
$router->get('/camps/{id}/book', 'camps_book');
$router->get('/camps/{id}/staff', 'camps_staff');
$router->post('/camps/{id}/staff', 'camps_staff_save');
$router->post('/camps/{id}/day', 'camps_day_toggle'); // open / close a camp day (controllers/campclose.php)
$router->post('/camps/{id}/book', 'camps_book_save');
$router->post('/camps/{id}/book/family', 'camps_book_family');
$router->post('/camps/{id}/book/child', 'camps_book_child');
$router->post('/camps/bookings/{id}/arrival', 'camps_booking_arrival');
$router->post('/camps/bookings/{id}/lunch', 'camps_booking_lunch');
$router->post('/camps/bookings/{id}/addons', 'camps_booking_addons');
$router->post('/camps/bookings/{id}/cancel', 'camps_booking_cancel');
$router->post('/camps/bookings/{id}/add-days', 'camps_booking_add_days');
// Gift vouchers: free camp days with a code (controllers/giftvouchers.php)
$router->get('/camps/vouchers', 'gift_vouchers_index');
$router->get('/camps/vouchers/redeem', 'gift_vouchers_redeem');
$router->get('/camps/vouchers/export', 'gift_vouchers_export');
$router->post('/camps/vouchers/batch', 'gift_vouchers_batch');
$router->get('/camps/vouchers/{id}', 'gift_vouchers_show');
$router->post('/camps/vouchers/{id}', 'gift_vouchers_update');
$router->post('/camps/vouchers/{id}/redeem', 'gift_vouchers_redeem_save');
$router->post('/camps/vouchers/{id}/undo', 'gift_vouchers_undo');
$router->post('/camps/vouchers/{id}/cancel', 'gift_vouchers_cancel');
$router->get('/camps/vouchers/{id}/pdf', 'gift_voucher_pdf_download');
$router->post('/camps/vouchers/{id}/email', 'gift_voucher_email');
$router->get('/families/{id}/camps', 'families_camps');
$router->post('/families/{id}/camp-pay', 'families_camp_pay');
$router->post('/families/{id}/camp-credit', 'families_camp_credit');
$router->post('/families/{id}/camp-email', 'families_camp_email');
$router->get('/families/{id}/camp-receipt', 'families_camp_receipt');
$router->post('/families/{id}/camp-receipt', 'families_camp_receipt_email');
$router->get('/families/{id}/process-sale', 'families_process_sale');
$router->post('/families/{id}/process-sale', 'families_process_sale_save');
$router->get('/children/{id}/camp-book', 'children_camp_book');
$router->post('/children/{id}/camp-book', 'children_camp_book_save');
$router->get('/admin/camp-import', 'admin_camp_import');
$router->post('/admin/camp-import/run', 'admin_camp_import_run');
$router->post('/families/{id}/notes', 'families_add_note');
$router->post('/families/{id}/calls', 'families_log_call');
$router->post('/families/{id}/hot', 'families_toggle_hot');
$router->get('/families/{id}/merge', 'families_merge_form');
$router->post('/families/{id}/merge', 'families_merge');
$router->get('/families/{id}/edit', 'families_edit');
$router->post('/families/{id}', 'families_update');
$router->get('/families/{id}/children/new', 'children_new');
$router->post('/families/{id}/children', 'children_create');
$router->get('/children/{id}', 'children_show');
$router->post('/children/{id}/notes', 'children_add_note');
$router->get('/children/{id}/edit', 'children_edit');
$router->get('/children/{id}/remove', 'children_remove_form');
$router->post('/children/{id}/remove', 'children_remove');
$router->post('/children/{id}/enrol', 'children_enrol');
$router->post('/enrolments/{id}/not-renewing', 'enrolments_not_renewing');
$router->post('/families/{id}/not-renewing', 'families_not_renewing');
$router->get('/families/{id}/lapse', 'families_lapse');
$router->get('/admin/camp-check', 'admin_camp_check');
$router->get('/admin/dd-emails', 'admin_dd_emails');
$router->post('/admin/dd-emails', 'admin_dd_emails_run');
$router->post('/admin/dd-emails/apply', 'admin_dd_emails_apply');
$router->get('/admin/customer-emails', 'admin_customer_emails');
$router->get('/admin/camp-audience', 'admin_camp_audience');
$router->post('/admin/camp-audience', 'admin_camp_audience_add');
$router->post('/admin/customer-emails', 'admin_customer_emails_run');
$router->get('/admin/camp-emails', 'admin_camp_emails');
$router->post('/admin/camp-emails', 'admin_camp_emails_post');
$router->get('/admin/camp-spam', 'admin_camp_spam');
$router->post('/admin/camp-spam', 'admin_camp_spam_run');
$router->post('/families/{id}/lapse', 'families_lapse_save');
$router->post('/enrolments/{id}/remove', 'enrolments_remove');
$router->post('/enrolments/{id}/move', 'enrolments_move');
$router->post('/enrolments/{id}/rejoin', 'enrolments_rejoin');

// Website forms
$router->post('/api/web-enquiry', 'api_web_enquiry');
$router->get('/admin/web-enquiries', 'admin_web_enquiries');

// Invoices
$router->get('/invoices', 'invoices_index');
$router->get('/invoices/new', 'invoices_new');
$router->get('/invoices/dd-export', 'dd_export');
$router->post('/invoices/dd-export/skip', 'dd_skip_save');
$router->post('/invoices/dd-export/unskip', 'dd_skip_remove');
$router->post('/invoices/dd-export/bulk', 'dd_export_bulk');
$router->get('/invoices/bulk-pay', 'bulk_pay_page');
$router->post('/invoices/bulk-pay', 'bulk_pay_run');
$router->get('/invoices/smart-debit', 'sd_page');
$router->post('/invoices/smart-debit', 'sd_upload');
$router->post('/invoices/smart-debit/confirm', 'sd_confirm');
$router->get('/invoices/batches/{id}', 'bulk_batch_show');
$router->post('/invoices/batches/{id}/undo', 'bulk_batch_undo');
$router->post('/invoices', 'invoices_create');
$router->get('/invoices/{id}', 'invoices_show');
$router->get('/invoices/{id}/edit', 'invoices_edit');
$router->get('/invoices/{id}/pdf', 'invoices_pdf');
$router->post('/invoices/{id}/email', 'invoices_email');
$router->post('/invoices/{id}', 'invoices_update');
$router->post('/invoices/{id}/payments', 'invoices_add_payment');
$router->post('/invoices/{id}/payments/{pid}/remove', 'invoices_remove_payment');
$router->post('/invoices/{id}/void', 'invoices_void');
$router->post('/invoices/{id}/dd-failed', 'invoices_dd_failed');
$router->post('/invoices/{id}/card-schedule', 'invoices_card_schedule');
$router->post('/invoices/bulk-failed', 'bulk_dd_failed');
$router->post('/dd-failures/{id}/resolve', 'dd_failure_resolve');
$router->post('/invoices/{id}/restore', 'invoices_restore');
$router->post('/children/{id}', 'children_update');

// Classes, registers
$router->get('/classes', 'classes_index');
$router->get('/classes/new', 'classes_new');
$router->get('/classes/siblings', 'classes_siblings');
$router->get('/classes/rollover', 'rollover_page');
$router->post('/classes/rollover', 'rollover_run');
$router->post('/classes', 'classes_create');
$router->get('/classes/{id}/edit', 'classes_edit');
$router->post('/classes/archive', 'classes_archive');
$router->post('/classes/unarchive', 'classes_unarchive');
$router->get('/classes/genders', 'classes_genders'); // boys and girls (2 Nov 2026)
$router->get('/classes/text-day', 'classes_text_day'); // text everyone on a day (23 Nov 2026)
$router->get('/classes/{id}/text', 'classes_text');
$router->get('/classes/{id}', 'classes_show');
$router->post('/classes/{id}/notes', 'classes_add_note');
$router->get('/classes/{id}/register', 'register_form');
$router->post('/classes/{id}/register', 'register_save');
$router->post('/classes/{id}', 'classes_update');

// Tasks
$router->get('/tasks', 'tasks_index');
$router->post('/tasks', 'tasks_create');
$router->post('/tasks/types', 'tasks_types_save');
$router->post('/tasks/{id}', 'tasks_update');
$router->post('/tasks/{id}/done', 'tasks_done');
$router->post('/tasks/{id}/reopen', 'tasks_reopen');

// Staffing: staff, rota, wage bill
$router->get('/staffing/coach-activity', 'coach_activity_report');
$router->get('/staff', 'staff_index');
$router->get('/staff/new', 'staff_new');
$router->post('/staff', 'staff_create');
$router->get('/staff/import', 'rota_import_page');
$router->post('/staff/import', 'rota_import_upload');
$router->post('/staff/import/confirm', 'rota_import_confirm');
$router->get('/staff/{id}', 'staff_show');
$router->get('/staff/{id}/edit', 'staff_edit');
$router->post('/staff/{id}', 'staff_update');
$router->get('/rota', 'rota_week');
$router->post('/rota/shifts', 'rota_add');
$router->post('/rota/shifts/{id}/remove', 'rota_remove');
$router->post('/rota/shifts/{id}/absent', 'rota_toggle_absent');
$router->post('/rota/copy', 'rota_copy_week');
$router->get('/wages', 'wages_index');
$router->get('/wages/export', 'wages_export');
$router->post('/wages/settings', 'wages_settings_save');
$router->get('/wages/invoices', 'wages_invoices');
$router->post('/wages/invoices', 'wages_invoices_save');
$router->post('/rota/build', 'rota_build_week');
$router->post('/rota/publish', 'rota_publish');
$router->get('/rota/closed', 'closures_page');
$router->post('/rota/closed', 'closures_save');
$router->post('/rota/drop', 'rota_drop');
$router->post('/rota/undo', 'rota_undo');
$router->post('/rota/build-ahead', 'rota_build_ahead');
$router->post('/rota/publish-ahead', 'rota_publish_ahead');
$router->post('/rota/one-ok', 'rota_one_ok');
$router->post('/rota/offers/{id}', 'rota_offer_decide');
$router->post('/rota/shifts/{id}/cover', 'rota_cover');
$router->post('/staff/{id}/coach-pin', 'staff_coach_pin');
$router->post('/staff/{id}/extras', 'staff_extra_add');
$router->post('/staff/{id}/extras/{eid}/remove', 'staff_extra_remove');
$router->post('/staff/{id}/left', 'staff_left');

// Reports
$router->get('/reports/unpaid', 'report_unpaid');
$router->get('/reports/attendance', 'report_attendance');
$router->get('/reports/failed-dd', 'report_failed_dd');
$router->get('/reports/lapsed', 'report_lapsed');
$router->get('/reports/lapses', 'report_lapses');
$router->get('/reports/class-check', 'report_class_check');
$router->get('/reports/data-check', 'report_data_check'); // controllers/datacheck.php
$router->post('/reports/data-check/camp-account', 'report_data_check_camp_account');
$router->post('/reports/class-check', 'report_class_check_fix');
$router->get('/reports/sales-closedown', 'report_sales_closedown');
$router->post('/reports/sales-closedown', 'report_sales_closedown_send');
$router->get('/reports/payment-reminders', 'report_payment_reminders');
$router->post('/reports/payment-reminders', 'report_payment_reminders_post');
// Autopilot (16 Nov 2026): speed to lead, DD chase, status updates, Monday email, at risk, reconciliation, forecast
$router->get('/reports/autopilot', 'report_autopilot');
$router->post('/reports/autopilot', 'report_autopilot_post');
$router->get('/reports/at-risk', 'report_at_risk');
$router->get('/reports/reconcile', 'report_reconcile');
// Why families leave (23 Dec 2026, controllers/leavereasons.php)
$router->get('/reports/leavers', 'report_leavers');
$router->get('/reports/leavers/csv', 'report_leavers_csv');
$router->post('/reports/leavers/reason', 'report_leavers_reason');
// Sales funnel (23 Dec 2026, controllers/salesfunnel.php)
$router->get('/reports/funnel', 'report_funnel');
$router->get('/reports/recruitment', 'report_recruitment'); // 29 Dec 2026: a term's new members, trials and who stayed
$router->get('/reports/recruitment/csv', 'report_recruitment_csv');
$router->get('/reports/funnel/csv', 'report_funnel_csv');
// Stripe reconciliation (22 Dec 2026, controllers/stripecheck.php): read only, nothing changes in Stripe
$router->get('/reports/stripe', 'report_stripe');
$router->get('/reports/stripe/csv', 'report_stripe_csv');
$router->post('/reports/stripe/sync', 'report_stripe_sync');
$router->post('/reports/stripe/sort', 'report_stripe_sort');
// Breathe check (2 Jan 2027, controllers/breathecheck.php): Breathe card payments against invoices, Masterclass and camps
$router->get('/reports/breathe', 'report_breathe');
$router->post('/reports/breathe/check', 'report_breathe_check');
$router->post('/reports/breathe/sort', 'report_breathe_sort');
$router->post('/reports/reconcile', 'report_reconcile_save');
$router->get('/reports/forecast', 'report_forecast');
$router->get('/reports/pl', 'report_pl'); // profit and loss by month and area: Ben and Matt only (controllers/profitloss.php)
$router->get('/reports/pl/csv', 'report_pl_csv');
$router->post('/reports/pl/cost', 'report_pl_cost_add');
$router->post('/reports/pl/cost/{id}/delete', 'report_pl_cost_delete');
$router->post('/reports/pl/prices', 'report_pl_prices');
$router->post('/reports/forecast', 'report_forecast_save');

// Admin
$router->get('/admin/users', 'users_index');
$router->post('/admin/users', 'users_create');
$router->post('/admin/users/{id}/toggle', 'users_toggle');
$router->post('/admin/users/{id}/finance', 'users_toggle_finance');
$router->post('/admin/users/{id}/access', 'users_access'); // 23 Dec 2026: customer money, staff pay, coach invoices, day-to-day only
$router->get('/admin/import', 'import_page');
$router->post('/admin/import', 'import_step');
$router->get('/admin/import-csv', 'csv_import_page');
$router->post('/admin/import-csv', 'csv_import_upload');
$router->get('/account', 'account_form');
$router->post('/account', 'account_save');
$router->post('/account/theme', 'account_theme_save');

// Families and children lists: bulk actions, tags, CSV export
$router->get('/families/export', 'families_export');
$router->post('/families/bulk', 'families_bulk');
$router->get('/children', 'children_index');
$router->get('/children/export', 'children_export');
$router->post('/children/bulk', 'children_bulk');
$router->post('/families/{id}/tags', 'families_tag_add');
$router->post('/families/{id}/tags/{tid}/remove', 'families_tag_remove');
$router->post('/children/{id}/tags', 'children_tag_add');
$router->post('/children/{id}/tags/{tid}/remove', 'children_tag_remove');
$router->post('/children/{id}/gender', 'children_gender_set');
$router->get('/tags', 'tags_index');
$router->post('/tags/{id}', 'tags_rename');
$router->post('/tags/{id}/delete', 'tags_delete');
$router->post('/tags/{id}/kind', 'tags_set_kind');
$router->get('/admin/tag-clean', 'admin_tag_clean');
$router->post('/admin/tag-clean', 'admin_tag_clean_run');
$router->post('/families/{id}/payref', 'families_payref_add');

// Family credits
$router->get('/credits', 'credits_index');
$router->post('/credits/holding/{id}', 'credits_from_holding');
$router->post('/credits/holding-invoice/{id}', 'credits_from_holding_invoice');
$router->post('/families/{id}/credits', 'families_credit_add');
$router->post('/invoices/{id}/apply-credit', 'invoices_apply_credit');

// Kit and merchandise
$router->get('/kit', 'kit_index');
$router->get('/kit/stock', 'kit_stock');
$router->post('/kit/products', 'kit_product_create');
$router->post('/kit/products/{id}', 'kit_product_update');
$router->post('/kit/orders/{id}/status', 'kit_order_status');
$router->post('/families/{id}/kit', 'kit_order_create');
// Website shop orders into Ops (17 Nov 2026)
$router->get('/kit/shop', 'kit_shop');
$router->post('/kit/shop/{id}/match', 'kit_shop_match');
$router->get('/kit/shop/sync', 'kit_shop_sync');
$router->get('/kit/products/{id}/image', 'kit_product_image');

// Staff holidays and sickness
$router->get('/staff/leave', 'staff_leave_index');
$router->post('/staff/leave', 'staff_leave_add');
$router->get('/staff/leave/import', 'staff_leave_import_page');
$router->post('/staff/leave/import', 'staff_leave_import_preview');
$router->post('/staff/leave/import/confirm', 'staff_leave_import_confirm');
$router->post('/staff/leave/{id}/delete', 'staff_leave_delete');
$router->post('/staff/leave/requests/{id}/approve', 'staff_leave_request_approve');
$router->post('/staff/leave/requests/{id}/decline', 'staff_leave_request_decline');

// Sales (Maki and Olly's conversions)
$router->get('/sales', 'sales_index');
$router->get('/sales/new', 'sales_new');
$router->post('/sales', 'sales_create');
$router->get('/sales/import', 'sales_import_page');
$router->post('/sales/import', 'sales_import_preview');
$router->post('/sales/import/confirm', 'sales_import_confirm');
$router->get('/sales/{id}/edit', 'sales_edit');
$router->post('/sales/{id}', 'sales_update');
$router->post('/sales/{id}/paid', 'sales_mark_paid');
$router->post('/sales/{id}/delete', 'sales_delete');

// Staff dashboards (each person's own home page)
$router->get('/overview', 'dashboard_overview');
$router->get('/widget/summary', 'api_widget'); // totals for Matt's iPhone widget, no login (controllers/widgetfeed.php)
$router->get('/dashboard/customise', 'dashboard_customise');
$router->post('/dashboard/customise', 'dashboard_customise_save');
$router->post('/dashboard/hide', 'dashboard_hide_panel');

// Class swap requests
$router->get('/swaps', 'swaps_index');
$router->get('/swaps/{id}', 'swaps_show');
$router->post('/swaps/{id}', 'swaps_update');
$router->post('/enrolments/{id}/swap-request', 'swaps_create');
$router->get('/dashboard/staff/{id}', 'dashboard_staff');

// Online class booking (public pages, no login) and the Ops side
$router->get('/book', 'book_start');
$router->post('/book', 'book_start_save');
$router->get('/book/classes', 'book_classes');
$router->post('/book/classes', 'book_classes_save');
$router->get('/book/pay', 'book_pay');
$router->get('/book/done', 'book_done');
$router->post('/api/stripe', 'api_stripe');
$router->get('/bookings', 'bookings_index');
$router->post('/bookings/{id}/confirm', 'bookings_confirm');
$router->post('/bookings/{id}/cancel', 'bookings_cancel');
$router->post('/bookings/{id}/link', 'bookings_link');
$router->post('/bookings/{id}/balance-done', 'bookings_balance_done');
$router->post('/bookings/children/{id}/move', 'bookings_child_move');
$router->post('/bookings/children/{id}/remove', 'bookings_child_remove');
$router->get('/admin/booking', 'admin_booking');
$router->post('/admin/booking', 'admin_booking_save');
$router->get('/admin/cs-numbers', 'admin_cs_numbers');
$router->post('/admin/cs-numbers', 'admin_cs_numbers_save');
$router->post('/enrolments/{id}/convert', 'enrolments_convert');
$router->get('/api/meta-leads', 'api_meta_verify');
$router->post('/api/meta-leads', 'api_meta_leads');
$router->get('/admin/meta', 'admin_meta');
$router->post('/admin/meta', 'admin_meta_save');
$router->post('/api/6b-calls', 'api_calls6b');
$router->post('/api/6b-tasks', 'api_tasks6b');
$router->post('/api/6b-tags', 'api_tags6b');
$router->get('/admin/6b-calls', 'admin_calls6b');
$router->get('/admin/statuses', 'admin_statuses');
$router->get('/admin/sms', 'admin_sms');
$router->post('/admin/sms', 'admin_sms_save');
$router->post('/sms/tried', 'sms_tried_send');
$router->post('/sms/compose', 'sms_compose_post');
$router->post('/sms/send', 'sms_send_bulk');
$router->get('/sms/templates', 'sms_templates_page');
$router->post('/sms/templates', 'sms_templates_save');
$router->post('/admin/statuses', 'admin_statuses_save');
$router->post('/admin/users/{id}/password', 'users_reset_password');
$router->post('/families/{id}/side', 'families_side_save');
$router->post('/families/{id}/enrol', 'families_enrol');
$router->get('/admin/nm-classes', 'admin_nm_classes');
$router->post('/admin/nm-classes', 'admin_nm_classes');

// Session catalogue: staff edit under /sessions, coaches read under /coach (shared PIN)
$router->get('/plans', 'sessions_index');
$router->get('/plans/new', 'sessions_new');
$router->post('/plans', 'sessions_create');
$router->get('/plans/import', 'sessions_import_page');
$router->post('/plans/import', 'sessions_import_run');
$router->post('/plans/topics', 'sessions_topic_add');
$router->post('/plans/topics/{id}', 'sessions_topic_update');
$router->post('/plans/topics/{id}/delete', 'sessions_topic_delete');
$router->post('/plans/pin', 'sessions_pin_save');
$router->get('/plans/{id}/edit', 'sessions_edit');
$router->get('/plans/{id}/export', 'sessions_export');
$router->post('/plans/{id}/copy', 'sessions_copy');
$router->post('/plans/{id}/delete', 'sessions_delete');
$router->post('/plans/bulk', 'sessions_bulk');
$router->post('/plans/{id}', 'sessions_update');
$router->get('/coach', 'coach_home');
$router->post('/coach/unlock', 'coach_unlock');
$router->post('/coach/lock', 'coach_lock');
$router->get('/coach/rota', 'coach_rota');
$router->get('/coach/dreamteam', 'coach_dreamteam'); // coaches' own Dream Teams (4 Dec 2026, controllers/coachdream.php)
$router->get('/coach/me', 'coach_me_page');
$router->post('/coach/me', 'coach_me_login');
$router->post('/coach/me/out', 'coach_me_logout');
$router->post('/coach/me/checkin', 'coach_me_checkin');
$router->get('/coach/holiday', 'coach_holiday_page');
$router->post('/coach/holiday', 'coach_holiday_submit');
$router->post('/coach/holiday/{id}/withdraw', 'coach_holiday_withdraw');
$router->post('/coach/me/push', 'coach_me_push_save');
$router->post('/coach/me/push/off', 'coach_me_push_off');
$router->post('/coach/me/push/test', 'coach_me_push_test');
$router->post('/staff/{id}/checkin-exempt', 'staff_checkin_exempt');
$router->post('/coach/me/invoice', 'coach_invoice_pdf');
$router->get('/coach/topics/{id}', 'coach_topic');
$router->get('/coach/sessions/{id}/print', 'coach_session_print');
$router->get('/coach/sessions/{id}', 'coach_session');
$router->get('/plans/tcm-key', 'sessions_tcm_key');

// Programmes: ordered multi-week plans built from catalogue sessions (staff /plans/programmes, coaches /coach/programmes)
$router->get('/plans/programmes', 'programmes_index');
$router->post('/plans/programmes', 'programmes_create');
$router->get('/plans/programmes/{id}', 'programmes_edit');
$router->post('/plans/programmes/{id}', 'programmes_update');
$router->post('/plans/programmes/{id}/delete', 'programmes_delete');
$router->get('/coach/programmes', 'coach_programmes');
$router->get('/coach/programmes/{id}', 'coach_programme');
$router->post('/api/tcm-diagrams', 'api_tcm_diagrams');

// Coach registers (shared coach PIN) and register chasing in Ops
$router->get('/coach/registers', 'coach_registers');
$router->get('/coach/registers/{id}', 'coach_register');
$router->post('/coach/registers/{id}', 'coach_register_submit');
$router->get('/registers/missing', 'registers_missing_page');
$router->post('/registers/no-session', 'registers_no_session');
$router->get('/coach/technique', 'coach_technique');
$router->get('/coach/gaps', 'coach_gaps');
$router->post('/coach/offer', 'coach_offer');
$router->post('/coach/offer/{id}/withdraw', 'coach_offer_withdraw');

// 1-1 sessions (6 Nov 2026)
$router->get('/one2one', 'o2o_index');
$router->get('/one2one/book', 'o2o_book_find');
$router->post('/one2one/slots', 'o2o_slot_add');
$router->post('/one2one/slots/{id}', 'o2o_slot_update');
$router->post('/one2one/slots/{id}/remove', 'o2o_slot_remove');
$router->post('/one2one/slots/{id}/block', 'o2o_slot_block');
$router->get('/families/{id}/one2one/new', 'o2o_new');
$router->post('/families/{id}/one2one', 'o2o_create');
$router->get('/one2one/{id}/edit', 'o2o_edit');
$router->post('/one2one/{id}', 'o2o_update');
$router->post('/one2one/{id}/cancel', 'o2o_cancel');

// "Trying to contact you" email (6 Nov 2026)
$router->post('/families/{id}/contact-email', 'families_contact_email');

// Paris 2027 (6 Nov 2026)
$router->get('/paris', 'paris_index');
$router->post('/paris/settings', 'paris_settings_save');
$router->post('/paris/access', 'paris_access_save');
$router->post('/paris/groups', 'paris_group_save');
$router->post('/paris/groups/{id}/delete', 'paris_group_delete');
$router->post('/paris/coaches', 'paris_coach_save');
$router->post('/paris/coaches/{id}/delete', 'paris_coach_delete');
$router->post('/paris/sessions', 'paris_session_save');
$router->post('/paris/sessions/{id}/delete', 'paris_session_delete');
$router->post('/paris/costs', 'paris_cost_save');
$router->post('/paris/costs/{id}/delete', 'paris_cost_delete');
$router->get('/coach/paris', 'paris_coach_page');

// Ops Mail: email client on the server's mailboxes (13 Nov 2026, controllers/mail.php + mailcore.php)
$router->get('/mail', 'mail_index');
$router->get('/mail/compose', 'mail_compose');
$router->post('/mail/send', 'mail_send');
$router->post('/mail/sync', 'mail_sync_now');
$router->post('/mail/older', 'mail_search_older');
$router->get('/mail/settings', 'mail_settings');
$router->post('/mail/settings/add', 'mail_settings_add');
$router->post('/mail/settings/box/{id}', 'mail_settings_box');
$router->post('/mail/templates', 'mail_template_create');
$router->post('/mail/templates/{id}', 'mail_template_update');
$router->get('/mail/m/{id}', 'mail_show');
$router->get('/mail/m/{id}/body', 'mail_body');
$router->get('/mail/m/{id}/att/{n}', 'mail_attachment');
$router->post('/mail/m/{id}/flag', 'mail_flag');
$router->post('/mail/m/{id}/move', 'mail_move');
$router->post('/mail/m/{id}/assign', 'mail_assign');
$router->post('/mail/m/{id}/done', 'mail_done');
$router->post('/mail/m/{id}/reopen', 'mail_reopen');
$router->post('/mail/m/{id}/task', 'mail_task');
$router->post('/mail/m/{id}/family', 'mail_link_family');
$router->post('/mail/bulk', 'mail_bulk');
$router->post('/mail/undo', 'mail_undo');
$router->post('/mail/read-all', 'mail_read_all');
$router->get('/mail/lookup', 'mail_lookup');
// AI reply drafts (22 Dec 2026, controllers/maildraft.php): staff edit and send them; nothing is sent on its own
$router->post('/mail/m/{id}/draft', 'mail_ai_draft');
$router->post('/mail/ai/settings', 'mail_ai_settings_save');
$router->post('/mail/ai/terms', 'mail_ai_terms_refresh');
// Dream Team cards: card catalogue, print batches and codes (controllers/dtcards.php, 14 Nov 2026)
$router->get('/cards', 'dreamteam_index');
$router->get('/cards/new', 'dreamteam_design_new');
$router->post('/cards/new', 'dreamteam_design_create');
$router->get('/cards/batches', 'dreamteam_batches');
$router->get('/cards/batches/new', 'dreamteam_batch_new');
$router->post('/cards/batches/new', 'dreamteam_batch_create');
$router->get('/cards/packs/new', 'dreamteam_pack_new');
$router->post('/cards/packs/new', 'dreamteam_pack_create');
$router->get('/cards/batches/{id}', 'dreamteam_batch_show');
$router->get('/cards/batches/{id}/export', 'dreamteam_batch_export');
$router->post('/cards/batches/{id}/delete', 'dreamteam_batch_delete');
$router->get('/cards/codes', 'dreamteam_code_lookup');
$router->post('/cards/codes/{id}/void', 'dreamteam_code_void');
$router->post('/cards/codes/{id}/takeback', 'dreamteam_code_takeback');
// Coins and the coin shop (14 Nov 2026)
$router->get('/cards/coins', 'dreamteam_coins');
$router->post('/cards/coins', 'dreamteam_coins_save');
$router->get('/cards/coins/child/{id}', 'dreamteam_coins_child');
$router->post('/cards/coins/child/{id}', 'dreamteam_coins_adjust');
// Printing (14 Nov 2026, controllers/dtprint.php): print PDFs, the card rear, finished fronts. Before the '/cards/{id}' lines
$router->get('/cards/print', 'dreamteam_print');
$router->post('/cards/print', 'dreamteam_print_save');
$router->get('/cards/print/preview', 'dreamteam_print_preview');
$router->get('/cards/print/sample', 'dreamteam_print_sample');
$router->get('/cards/batches/{id}/print', 'dreamteam_print_batch');
$router->get('/cards/{id}/front', 'dreamteam_print_front');
$router->post('/cards/{id}/front', 'dreamteam_print_front_save');
$router->get('/cards/{id}/print', 'dreamteam_print_card');
// Children, rewards and bulk upload (18 Nov 2026, controllers/dtrewards.php and dtimport.php): before the '/cards/{id}' lines
$router->get('/cards/children', 'dreamteam_children');
$router->get('/cards/children/{id}', 'dreamteam_child');
$router->get('/cards/rewards', 'dreamteam_rewards');
$router->post('/cards/rewards', 'dreamteam_rewards_save');
$router->post('/cards/prestige', 'dreamteam_prestige_save'); // Prestige and upgrade settings (18 Nov 2026, controllers/dtrewards.php)
$router->get('/cards/rewards/export', 'dreamteam_rewards_export');
$router->post('/cards/rewards/{id}/collect', 'dreamteam_reward_collect');
$router->post('/cards/rewards/{id}/undo', 'dreamteam_reward_undo');
$router->get('/cards/import', 'dreamteam_import');
$router->post('/cards/import', 'dreamteam_import_check');
$router->get('/cards/import/template', 'dreamteam_import_template');
$router->post('/cards/import/save', 'dreamteam_import_save');
$router->get('/cards/{id}', 'dreamteam_design_edit');
$router->post('/cards/{id}', 'dreamteam_design_save');
$router->get('/cards/{id}/image', 'dreamteam_design_image');
$router->post('/cards/{id}/delete', 'dreamteam_design_delete');
$router->post('/cards/access', 'dreamteam_access_save');

// 6B archive (23 Nov 2026): controllers/archive6b.php
$router->post('/api/6b-archive', 'api_archive6b');
$router->get('/admin/6b-archive', 'admin_archive6b');
$router->get('/families/{id}/6b', 'family_archive6b');
$router->get('/families/{id}/6b-file/{fileId}', 'family_archive6b_file');

// Coach onboarding (24 Nov 2026): coach forms under /coach/onboarding, office review under /onboarding
$router->get('/coach/onboarding', 'onb_coach_home');
$router->get('/coach/onboarding/details', 'onb_coach_details');
$router->post('/coach/onboarding/details', 'onb_coach_details_submit');
$router->get('/coach/onboarding/safeguarding', 'onb_coach_safeguarding');
$router->post('/coach/onboarding/safeguarding', 'onb_coach_safeguarding_submit');
$router->get('/coach/onboarding/contract', 'onb_coach_contract');
$router->post('/coach/onboarding/contract', 'onb_coach_contract_submit');
$router->get('/coach/onboarding/conduct', 'onb_coach_conduct');
$router->post('/coach/onboarding/conduct', 'onb_coach_conduct_submit');
$router->get('/onboarding', 'onb_office_index');
$router->post('/onboarding/settings', 'onb_office_settings');
$router->get('/onboarding/{id}', 'onb_office_show');
$router->post('/onboarding/{id}', 'onb_office_update');

// Payment dates for the payment pills (25 Nov 2026, controllers/pills.php)
$router->get('/admin/payment-dates', 'admin_payment_dates');
$router->post('/admin/payment-dates', 'admin_payment_dates_save');

// Player reports: the Player Report Builder for a whole class, AI wording, checked, released (26 Nov 2026)
$router->get('/player-reports', 'prp_index');
$router->post('/player-reports/ai-settings', 'prp_ai_settings_save');
$router->get('/player-reports/crest.png', 'prp_crest');
$router->get('/player-reports/class/{id}', 'prp_class_open');
$router->post('/player-reports/class/{id}', 'prp_class_create');
$router->get('/player-reports/{id}', 'prp_batch_show');
$router->post('/player-reports/{id}/settings', 'prp_batch_settings');
$router->post('/player-reports/{id}/release', 'prp_batch_release');
$router->get('/player-reports/{id}/pdf', 'prp_batch_pdf');
$router->get('/player-reports/{id}/child/{cid}', 'prp_report_form');
$router->post('/player-reports/{id}/child/{cid}', 'prp_report_save');
$router->get('/player-reports/{id}/child/{cid}/report', 'prp_report_view');
$router->post('/player-reports/{id}/child/{cid}/ai', 'prp_report_ai');
$router->get('/player-reports/{id}/child/{cid}/text', 'prp_text_form');
$router->post('/player-reports/{id}/child/{cid}/text', 'prp_text_save');
$router->post('/player-reports/{id}/child/{cid}/check', 'prp_report_check');
$router->post('/player-reports/{id}/child/{cid}/release', 'prp_report_release');
$router->get('/player-reports/{id}/child/{cid}/pdf', 'prp_report_pdf');

// Retention grid: classes coloured by next-term health (30 Nov 2026)
$router->get('/retention', 'retg_page');
// Renewal chase list (21 Dec 2026, controllers/renewchase.php)
$router->get('/retention/chase', 'renew_chase_page');
$router->post('/retention/chase/{id}/text', 'renew_chase_text');
$router->post('/retention/chase/{id}/email', 'renew_chase_email');
$router->post('/retention/chase/{id}/result', 'renew_chase_result');
$router->post('/camps/bookings/{id}/price', 'camps_booking_price_save'); // change a camp day's price with a reason (controllers/campprice.php)
$router->post('/camps/bookings/{id}/toggle', 'camps_booking_toggle'); // one-tap Early KO / Extra Time / lunch / free day (controllers/campedit.php)

// Catalan Masterclass side project (8 Dec 2026, controllers/masterclass.php): players, payments, email timeline
$router->get('/masterclass', 'mc_index');
$router->post('/masterclass/settings', 'mc_settings_save');
$router->post('/masterclass/access', 'mc_access_save');
$router->post('/masterclass/add', 'mc_add');
$router->get('/masterclass/p/{id}', 'mc_entry');
$router->post('/masterclass/p/{id}', 'mc_entry_save');
$router->post('/masterclass/p/{id}/pay', 'mc_entry_pay');
$router->post('/masterclass/p/{id}/unpay', 'mc_entry_unpay');
$router->post('/masterclass/p/{id}/delete', 'mc_entry_delete');
$router->get('/masterclass/p/{id}/invoice', 'mc_entry_invoice');
$router->get('/masterclass/send', 'mc_send_preview');
$router->post('/masterclass/send/preview', 'mc_send_preview_post');
$router->post('/masterclass/send', 'mc_send_post');
$router->get('/masterclass/render', 'mc_render_frame');
$router->post('/masterclass/t/new', 'mc_template_create');
$router->get('/masterclass/t/{id}', 'mc_template_edit');
$router->post('/masterclass/t/{id}', 'mc_template_save');
$router->post('/masterclass/t/{id}/reset', 'mc_template_reset');
$router->post('/masterclass/payments/{id}', 'mc_payment_resolve');
$router->get('/masterclass/register', 'mc_register');
$router->get('/masterclass/export', 'mc_export');
$router->get('/masterclass/new', 'mc_new_form'); // more than one Masterclass (9 Dec 2026)
$router->post('/masterclass/new', 'mc_new_save');
$router->post('/masterclass/p/{id}/mark', 'mc_entry_mark'); // hot leads, held places, not interested (9 Dec 2026)
$router->post('/masterclass/mark', 'mc_mark_bulk');
$router->get('/masterclass/dashboard', 'mc_dashboard');
// WhatsApp group check (17 Dec 2026, controllers/whatsapp.php): parents missing from their class WhatsApp group, by day
$router->get('/whatsapp', 'wa_index');
$router->post('/whatsapp/tick', 'wa_tick');
$router->post('/whatsapp/access', 'wa_access_save');
$router->post('/whatsapp/import', 'wa_import');
$router->get('/coach/whatsapp', 'wa_coach_page');
$router->post('/coach/whatsapp/tick', 'wa_coach_tick');
// Parent requests: leaving, before-you-go offers and swaps from the parent account (18 Dec 2026, controllers/parentreq.php)
$router->get('/parent-requests', 'preq_index');
$router->get('/parent-requests/{id}', 'preq_show');
$router->post('/parent-requests/{id}', 'preq_save');

// Coach 1-1 requests (18 Dec 2026, controllers/o2oreq.php)
$router->get('/coach/one2one', 'coach_o2o_page');
$router->post('/coach/one2one', 'coach_o2o_submit');
$router->post('/coach/one2one/{id}/withdraw', 'coach_o2o_withdraw');
$router->get('/one2one/requests/{id}/approve', 'o2oreq_approve');
$router->post('/one2one/requests/{id}/decline', 'o2oreq_decline');

$router->get('/camps/register/export', 'camps_register_export'); // camp day CSV for the register (controllers/campexport.php)

$router->post('/families/{id}/camp-ledger/{lid}/method', 'families_camp_method'); // fix a camp payment's type (controllers/campmethod.php)

$router->get('/camps/register/money', 'camps_register_money'); // camp day / week money breakdown (controllers/campmoney.php)
$router->get('/camps/cashup', 'camps_cashup'); // end-of-day camp cash-up (controllers/campcashup.php)
$router->post('/camps/cashup', 'camps_cashup_save');
$router->get('/invoices/smart-debit/run', 'sd_run_latest'); // Smart Debit run review: lines to sort, still owing after the run (controllers/sdrecon.php)
$router->get('/invoices/smart-debit/run/{id}', 'sd_run_page');
$router->get('/invoices/smart-debit/run/{id}/owing.csv', 'sd_run_owing_csv');
$router->post('/invoices/smart-debit/run/{id}/respread', 'sd_run_respread'); // 28 Dec 2026: each child's instalment first
$router->post('/invoices/smart-debit/line/{id}/assign', 'sd_line_assign');
$router->post('/invoices/smart-debit/line/{id}/sorted', 'sd_line_sorted');
$router->get('/admin/parent-account', 'admin_parent_account'); // parent account payments switch and preview (controllers/portalpay.php)
$router->post('/admin/parent-account', 'admin_parent_account_save');
$router->get('/admin/parent-launch', 'plaunch_admin'); // parent account launch email (controllers/portallaunch.php)
$router->post('/admin/parent-launch', 'plaunch_admin_save');
$router->post('/admin/parent-launch/test', 'plaunch_admin_test');
$router->get('/admin/parent-launch/not-signed-in.csv', 'plaunch_admin_csv');
$router->get('/admin/birthday-email', 'bday_admin'); // birthday present email: switch, wording, preview, who's next (controllers/birthdaymail.php)
$router->post('/admin/birthday-email', 'bday_admin_save');
$router->post('/admin/birthday-email/test', 'bday_admin_test');
$router->post('/admin/birthday-email/stop', 'bday_admin_stop');
$router->get('/birthday-emails/stop/{fid}', 'bday_stop_page'); // public: "Stop these emails" link in the birthday email
$router->post('/birthday-emails/stop/{fid}', 'bday_stop_save');
$router->post('/families/{id}/camp-ledger/{lid}/amount', 'families_camp_amount'); // correct a camp payment's amount (controllers/campmethod.php)
