# How Ops changes go live (pull-deploys, since 21 Dec 2026)

Push to `main` on GitHub (catalansoccerdev/catalan-ops). Within a minute the server deploys it. No cPanel login needed.

## What the server does (ops_app/cron/deploy.php, cron every minute)
1. Fetches GitHub. If `main` has commits the server copy hasn't got, it commits any edits made on the server first.
2. Checks every changed file and **refuses the whole deploy** (nothing on the server changes) if any of these apply:
   - it's outside ops_app/, public_html/ops/, public_html/account/ or public_html/cards/, or it's a config, secret or storage file;
   - it was also changed on the server since the two sides split (a **clash**);
   - the live file isn't the committed version (it was just edited on the server, or the secret filter blanked part of it in git);
   - it contains the secret filter's blank-out marker (RED-ACTED, without the hyphen), or anything the filter would blank
     (a key, password or token literal: put those in config.php);
   - a PHP syntax error (PHP 8.3; plus PHP 7.4 for the portal, cards app, megacards and playerreports code that runs on the website).
3. Renders the dashboard, key pages, the parent portal, the cards app and the pages the change touches, each in its own process,
   before and after copying the files in. Any page that worked before and fails after puts every backup back (**rollback**).
4. Records the deploy in git (a merge commit if the server had its own commits) and pushes, so GitHub and the server agree.
5. Logs to ops_app/storage/deploy.log, keeps ops_app/storage/deploy_status.json current, and emails inbox@ when a deploy is
   refused or rolled back (config.php `deploy_alert_to` changes who). A failed commit isn't retried until main moves on.

## Working in a chat
- Fetch `main` before editing: the server's autosave (every 15 minutes) pushes edits made on the server.
- Commit, push to main, then after a minute or two read the result from GitHub (no cPanel needed):
  `git fetch origin deploy-status && git show FETCH_HEAD:status.json` (also `deploy-log.txt`, and `check.json` for the
  latest health check). The server writes this branch after every deploy; never merge it.
- If a deploy is refused as a clash, the server's own copy is on the GitHub branch `server`: merge it, then push again.
- To undo a deploy: `git revert` the commit and push. It deploys like any other change.
- Put `[ops-health]` in a commit message to get an extra nightly check straight after that deploy (no email, the
  morning's baseline left alone), or `[ops-check]` for the deploy health check. Both land on the deploy-status branch.
- Database changes still go through numbered migrations and Ops > Admin > Database updates.
- Health check without a shell: create ops_app/storage/deploy_check.request; the next minute's run writes deploy_check.json
  and publishes it to the deploy-status branch as check.json.

## Nightly health check (cron/health.php)
deploy.php starts it once a day after 7am (config.php `health_hour`). It emails inbox@ (config.php `health_to`): new
errors in the PHP logs, scheduled jobs that are late or crashed (each job includes cron/_beat.php, which writes
storage/cron/<job>.json), deploys refused or rolled back, autosave push failures, the Data check counts and low disk.
The report is also on the deploy-status branch as health.json. By hand: `php cron/health.php --now`.

## Files the deploy will never write
config.php, storage/, *.key, *.pem, *.bak*, anything with "secret" in its name, and everything in .ops-git/info/exclude.

## The test copy (22 Dec 2026)

- **Where:** https://test.ops.catalansoccer.com, the GitHub branch `test`, checked out in /home/catalans/opstest (git dir /home/catalans/.ops-test-git) on the database catalans_opstest, with its own config.php (`'env' => 'test'`).
- **Nothing goes out from it.** src/helpers.php ops_is_test() makes emails (ops_mail, contact_email_send), texts (sms_send), coach notifications (wp_send), Stripe (stripe_api, pcamp_stripe), Meta and AI calls do nothing. What would have been sent is written to its storage/test_outbox.log instead. Ops Mail there uses an empty folder, not the live mailboxes. Every page shows a red TEST COPY banner, and titles start "TEST ·".
- **Its data** is a copy of live, scrubbed by cron/testcopy.php:
  - every email address and phone number becomes a made-up one, except staff logins (users), so staff sign in with their usual details;
  - keys, tokens and passwords in settings are blanked;
  - coach push subscriptions are removed.
- **To try a change on test first:** push to `test`. Its own deploy cron runs live's cron/deploy.php with OPS_DEPLOY_HOME=/home/catalans/opstest, OPS_DEPLOY_GIT_DIR=/home/catalans/.ops-test-git, OPS_DEPLOY_BRANCH=test, OPS_DEPLOY_STATUS_BRANCH=deploy-status-test, OPS_DEPLOY_SERVER_BRANCH=server-test, OPS_DEPLOY_NO_MAIL=1 and OPS_DEPLOY_NO_HEALTH=1. Check results with `git fetch origin deploy-status-test && git show FETCH_HEAD:status.json`. When it's right, merge into `main` for live.
- **Its web folder:** cPanel only allows subdomain folders inside public_html, so test.ops' folder /home/catalans/public_html/opstest/public_html/ops/public is a link to the checkout's public_html/ops/public. cron/testcopy.php makes the link on every run. The subdomain runs PHP 8.3 and has an AutoSSL certificate.
- **Fresh data from live:** put `[test-refresh]` in a commit message on main. Live's deploy then runs cron/testcopy.php --refresh, and the result is in testcopy.json on the deploy-status branch. `[test-setup]` makes or rebuilds the checkout and config too.
