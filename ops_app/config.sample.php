<?php
// Copy this file to config.php (same folder) and fill in the values. Keep passwords and keys out of the code: put them here.
// Optional: 'deploy_alert_to' => 'someone@catalansoccer.com' (who cron/deploy.php emails when a deploy fails; default inbox@).
// config.php must never be inside public_html.
return [
    'app_name' => 'Catalan Soccer Ops',
    'base_url' => 'https://ops.catalansoccer.com',
    'timezone' => 'Europe/London',

    // The new, empty database for Ops (created in cPanel → MySQL Databases)
    'db' => [
        'host' => 'localhost',
        'name' => 'catalans_ops',
        'user' => 'catalans_ops',
        'pass' => '',
    ],

    // Optional: the old CRM data to import from (same server). Leave 'name' empty to disable.
    'legacy_db' => [
        'host' => 'localhost',
        'name' => '',            // e.g. catalans_crmdata2019, or a fresh export from 6B
        'user' => 'catalans_ops',
        'pass' => '',
    ],

    // One-time code for the /setup page. Make it long and random, then delete it after setup.
    'setup_token' => '',

    // true only while testing on your own computer
    'debug' => false,
];
