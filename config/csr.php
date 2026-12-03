<?php

return [

    /*
    |--------------------------------------------------------------------------
    | CSR Documents email settings
    |--------------------------------------------------------------------------
    |
    | Every value can be overridden in .env. If you use "php artisan config:cache",
    | run "php artisan config:clear" after editing this file.
    |
    */

    // ON by default: emails are written to storage/logs/laravel.log instead of being sent.
    // Set CSR_MAIL_TEST_MODE=false in .env to really send them.
    'mail_test_mode' => env('CSR_MAIL_TEST_MODE', true),

    // Link button in every email (previously hardcoded in mail/csr_mail.blade.php)
    'mail_link' => env('CSR_MAIL_LINK', 'http://rapidx/CSR/csr_documents'),

    // Always CC'd on every email (previously hardcoded in sendCSRMail). Several addresses: separate with commas.
    'mail_always_cc' => env('CSR_MAIL_ALWAYS_CC', 'cdcasuyon@pricon.ph'),

    // Daily overdue emails (php artisan csr:notify-overdue): extra CC, empty by default. CSR_MAIL_ALWAYS_CC is NOT added to them.
    // Several addresses: separate with commas.
    'overdue_cc' => env('CSR_OVERDUE_CC', ''),

    /*
    |--------------------------------------------------------------------------
    | Business processes
    |--------------------------------------------------------------------------
    |
    | The only list of Business Process / Section values: the options of the CSR form's
    | multi-select and the values the server accepts on save. A CSR may have several.
    | Stored in csr_documents.business_process as a comma-separated list without spaces,
    | in this order, each value once (e.g. "TS,CN"). SQL lookups use FIND_IN_SET, never LIKE.
    | A value must not contain a comma.
    |
    */

    'business_processes' => ['TS', 'CN', 'PPD', 'YF'],

    /*
    |--------------------------------------------------------------------------
    | Section groups (who gets the "for review" email)
    |--------------------------------------------------------------------------
    |
    | Each of a CSR's business process values is looked up in each group's 'csr_values';
    | several values give the union of their groups (each user once).
    | Every active user whose users.section is in that group's 'user_values' is notified.
    | Case and surrounding spaces are ignored. A user section may be listed in several groups.
    | A CSR value that is in no group is not guessed: a warning is written to laravel.log, and
    | when none of the CSR's values is in a group the email is skipped.
    |
    | Fill this in from your real data:
    |   SELECT DISTINCT business_process FROM csr_documents ORDER BY business_process;
    |   SELECT DISTINCT section FROM users ORDER BY section;
    |
    | The QAS Head step does NOT use this list (it stays section = 'QAD' AND position = 3).
    |
    */

    'section_groups' => [

        // Given by the module owner
        'PPS' => [
            'csr_values'  => ['PPS', 'PPD'],
            'user_values' => ['PPS', 'PPD', 'PPD-TS', 'PPS-CN', 'PPS-TS'],
        ],

        // Same name in the CSR form's Business Process dropdown and in the old section list
        // (public/js/main/backup/User.js). VERIFY against the queries above before going live.
        'TS' => [
            'csr_values'  => ['TS'],
            'user_values' => ['TS'],
        ],

        'CN' => [
            'csr_values'  => ['CN'],
            'user_values' => ['CN'],
        ],

        'YF' => [
            'csr_values'  => ['YF'],
            'user_values' => ['YF'],
        ],

        // TODO: add any other group found in your query results, in the same shape:
        // 'GROUP_NAME' => [
        //     'csr_values'  => ['...'],
        //     'user_values' => ['...'],
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | YEC section groups (who can be picked as a CSR's YEC Email Recipient)
    |--------------------------------------------------------------------------
    |
    | Separate from 'section_groups' (that one maps users.section; this one maps
    | yec_email_recipients.section, a free-text field of the YEC Email Recipients module).
    | Each of a CSR's business process values is looked up in each group's 'csr_values';
    | several values give the union of their groups (each recipient once).
    | Every ACTIVE YEC recipient whose section is in that group's 'recipient_values' can be picked.
    | Case and surrounding spaces are ignored. A CSR value that is in no group matches nothing
    | (a warning is written to laravel.log); nothing is guessed.
    |
    | Used by the CSR form's Email Recipients dropdown AND the server check on save, so both agree.
    | Fill this in from your real data:
    |   SELECT section, COUNT(*) AS n, SUM(status = 0) AS active
    |   FROM yec_email_recipients GROUP BY section ORDER BY section;
    |
    */

    'yec_section_groups' => [

        // Starting values only: VERIFY against the query above before going live.
        'PPS' => [
            'csr_values'       => ['PPS', 'PPD'],
            'recipient_values' => ['PPS', 'PPD'],
        ],

        'TS' => [
            'csr_values'       => ['TS'],
            'recipient_values' => ['TS'],
        ],

        'CN' => [
            'csr_values'       => ['CN'],
            'recipient_values' => ['CN'],
        ],

        'YF' => [
            'csr_values'       => ['YF'],
            'recipient_values' => ['YF'],
        ],

        // Add any other group found in your query results, in the same shape:
        // 'GROUP_NAME' => [
        //     'csr_values'       => ['...'],
        //     'recipient_values' => ['...'],
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User positions (users.position)
    |--------------------------------------------------------------------------
    |
    | The only place position numbers are turned into labels: users table badges,
    | the Add/Edit user form, and the approver names in the CSR emails.
    | Stored values are not changed by editing a label here.
    |
    */

    // 4: QAS Staff (Step 3, QAS Review; was labelled "QAS Validator"). 5: SCM Approver (Step 4).
    // Which positions may act at each step: constants at the top of CsrDocumentController.
    'positions' => [
        0 => ['label' => 'Admin',         'badge' => 'bg-primary'],
        1 => ['label' => 'QAS DCC',       'badge' => 'bg-info'],
        2 => ['label' => 'Review Staff',  'badge' => 'bg-warning'],
        3 => ['label' => 'Section Head',  'badge' => 'bg-secondary'],
        4 => ['label' => 'QAS Staff',     'badge' => 'bg-dark'],
        5 => ['label' => 'SCM Approver',  'badge' => 'bg-success'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Dashboard monitoring table (annual review)
    |--------------------------------------------------------------------------
    |
    | A row turns red when its Next Annual Review Date is this many days away or fewer,
    | and red with an "Overdue" label once the date has passed.
    |
    */

    'annual_review_warning_days' => (int) env('CSR_ANNUAL_REVIEW_WARNING_DAYS', 30),
];
