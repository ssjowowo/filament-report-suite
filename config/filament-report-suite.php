<?php

use Ssjowowo\FilamentReportSuite\Exports\Pdf\DompdfRenderer;
use Ssjowowo\FilamentReportSuite\Policies\DashboardPolicy;
use Ssjowowo\FilamentReportSuite\Policies\ReportPolicy;
use Ssjowowo\FilamentReportSuite\Policies\SchedulePolicy;

return [

    /*
    |--------------------------------------------------------------------------
    | Table prefix
    |--------------------------------------------------------------------------
    |
    | Prefix for the package's tables (reports, shares, schedules, runs and
    | dashboards), so they don't clash with tables in your application.
    |
    */

    'table_prefix' => 'report_suite_',

    /*
    |--------------------------------------------------------------------------
    | Source discovery
    |--------------------------------------------------------------------------
    |
    | Report sources are discovered from the panel's resources. A model's
    | `$hidden` attributes and `encrypted` casts are never exposed. Columns
    | matching these patterns are excluded too (`*` is a wildcard).
    |
    */

    'discovery' => [
        'excluded_models' => [],

        // How many relationships deep reports can reach, e.g. 2 allows `seminar.instructor.name`.
        'max_relation_depth' => 2,

        'excluded_columns' => [
            'password',
            'remember_token',
            '*token*',
            '*secret*',
            'two_factor_*',
            'api_key*',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Authorization
    |--------------------------------------------------------------------------
    |
    | Policies for saved reports and dashboards. By default users see their
    | own, global and shared ones; only owners can share or delete them.
    |
    */

    'policies' => [
        'report' => ReportPolicy::class,
        'dashboard' => DashboardPolicy::class,
        'schedule' => SchedulePolicy::class,
    ],

    /*
    |--------------------------------------------------------------------------
    | Sharing
    |--------------------------------------------------------------------------
    |
    | Reports and dashboards can be shared with users and, when your user
    | model has a roles relationship, with roles. The user model defaults to
    | the panel's auth provider model. `role_model` is detected for
    | spatie/laravel-permission when set to 'auto'; set it to null to turn
    | off sharing with roles.
    |
    */

    'sharing' => [
        'user_model' => null,
        'user_search_columns' => ['name', 'email'],
        'role_model' => 'auto',
        'role_relationship' => 'roles',
        'role_label_attribute' => 'name',
    ],

    /*
    |--------------------------------------------------------------------------
    | Preview
    |--------------------------------------------------------------------------
    |
    | Number of rows shown in the report builder's preview.
    |
    */

    'preview_rows' => 10,

    /*
    |--------------------------------------------------------------------------
    | Formats
    |--------------------------------------------------------------------------
    |
    | PHP date formats for date and date-time values in report results and
    | exports. Numbers are formatted for the current locale.
    |
    */

    'formats' => [
        'date' => 'j M Y',
        'datetime' => 'j M Y H:i',
    ],

    /*
    |--------------------------------------------------------------------------
    | Pivot reports
    |--------------------------------------------------------------------------
    |
    | Most distinct values a pivot report may turn into columns.
    |
    */

    'pivot' => [
        'max_columns' => 50,
    ],

    /*
    |--------------------------------------------------------------------------
    | PDF exports
    |--------------------------------------------------------------------------
    |
    | The class that renders PDFs. The default uses dompdf, so PDF exports are
    | offered only once you `composer require dompdf/dompdf`. Implement
    | `Ssjowowo\FilamentReportSuite\Exports\Pdf\PdfRenderer` to use another
    | library. PDFs are built in memory, so they hold at most `max_rows` rows;
    | CSV and XLSX exports are streamed and always hold every row.
    |
    */

    'pdf' => [
        'renderer' => DompdfRenderer::class,
        'max_rows' => 2000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Scheduled reports
    |--------------------------------------------------------------------------
    |
    | Schedules run with their owner's access and are queued by the
    | `report-suite:run-schedules` command, which is added to your app's task
    | schedule every minute (set `register_tasks` to false to schedule it
    | yourself). Run files are kept on `disk` for `retention_days` days.
    |
    | Scheduled reports can always be emailed to registered users. Other
    | addresses are allowed only if their domain is in `allowed_email_domains`,
    | for example ['example.com', '*.example.org'].
    |
    | Webhook and Slack URLs must use HTTPS and can't point at private or
    | reserved network addresses, unless you allow it below.
    |
    */

    'scheduling' => [
        'register_tasks' => true,
        'queue' => null,
        'timeout' => 600,
        'disk' => 'local',
        'directory' => 'report-suite/runs',
        'retention_days' => 90,
        'allowed_email_domains' => [],
        'user_email_attribute' => 'email',
        'user_locale_attribute' => 'locale',
        'notifications_table' => 'notifications',
        'webhooks' => [
            'allow_http' => false,
            'allow_private_hosts' => false,
        ],
    ],

];
