# Filament Report Suite

A report builder for [Filament](https://filamentphp.com) 5. Users build reports from your panel's resources on a single page, with a live preview beside the settings. They can save them, chart them, put them on dashboards, share them and schedule them, and they only ever see the records and fields their own permissions allow.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/ssjowowo/filament-report-suite/main/art/builder-dark.png">
  <img alt="The report builder: settings on the left, a live preview on the right" src="https://raw.githubusercontent.com/ssjowowo/filament-report-suite/main/art/builder.png">
</picture>

## Features

- **Report builder:** every setting on one page: details, layout, filters, sorting, calculated fields and presentation, with a live preview beside them that updates as you go.
- **Four kinds of report:**
  - **Tables:** lists of records, with optional column totals.
  - **Summaries:** grouped results with counts, sums, averages, minimums and maximums. Dates can be grouped by day, week, month, quarter or year.
  - **Pivot tables:** one field's values become columns, with row and column totals.
  - **Charts:** bar, line, pie and doughnut charts of any summary or pivot.
- **Automatic sources:** every resource on the panel is a report source. Columns and single-record relationships (belongs-to, has-one) are discovered from the model and its table. Reports can reach fields up to two relationships away (configurable).
- **Calculated fields:** a small, safe expression language that compiles to SQL for MySQL/MariaDB, PostgreSQL, SQLite and SQL Server.
- **Filters:** conditions for text, numbers, dates, yes/no and enum fields, combined with all/any and nested groups. Date filters accept relative periods such as "last 30 days" or "this quarter".
- **Runtime parameters:** any filter value can be left for the user to fill in when the report runs.
- **Conditional formatting:** values are coloured when they meet a condition. Number columns can have decimals, a prefix and a suffix.
- **Exports:** CSV and XLSX for every report, streamed in chunks. PDF is available when dompdf is installed.
- **Dashboards:** reports shown as charts, tables or totals.
- **Sharing:** reports and dashboards are private by default. Owners can share them with users and roles, with or without edit rights. Selected users can make reports global.
- **System reports:** reports defined in code that every permitted user can run and copy, but no one can change.
- **Scheduled reports:**
  - Delivery by email attachment, in-app notification, webhook or Slack, hourly, daily, on weekdays, weekly, monthly or on a cron expression, in any timezone.
  - Optional alerts, so a report is sent only when its row count or a total meets a condition.
  - Every run is archived for download.
- **Translations:** English, Bulgarian, Czech, Dutch, French, German, Greek, Italian, Polish, Portuguese (Brazil), Romanian, Russian, Spanish and Ukrainian. Field labels go through your app's JSON translations.

## Screenshots

| | |
|---|---|
| **Charts:** any summary or pivot as a bar, line, pie or doughnut chart. ![A bar chart of monthly revenue](https://raw.githubusercontent.com/ssjowowo/filament-report-suite/main/art/chart.png) | **Pivot tables:** one field's values become columns, with totals. ![Revenue by country and quarter](https://raw.githubusercontent.com/ssjowowo/filament-report-suite/main/art/pivot.png) |
| **Tables:** calculated fields, number formats, totals and conditional colours. ![Discounted orders with calculated discount rates](https://raw.githubusercontent.com/ssjowowo/filament-report-suite/main/art/table.png) | **Formula editor:** fields by name, ready-made formulas and live sample values. ![Editing a calculated field](https://raw.githubusercontent.com/ssjowowo/filament-report-suite/main/art/formula.png) |
| **Dashboards:** reports as charts, tables or totals. ![A sales dashboard](https://raw.githubusercontent.com/ssjowowo/filament-report-suite/main/art/dashboard.png) | **Schedules:** deliver a report by email, notification, webhook or Slack. ![Editing a schedule](https://raw.githubusercontent.com/ssjowowo/filament-report-suite/main/art/schedule.png) |

The screenshots use fake data from the demo app in `workbench/`. See [Testing](#testing) to run it.

## Requirements

- PHP 8.3+
- Laravel 12 or 13
- Filament 5
- A queue worker and the Laravel scheduler, if you use scheduled reports

## Installation

Filament Report Suite is a paid plugin. When you buy a license, you get access to a private Composer repository. The customer portal shows these steps with your own email address and license key filled in.

Add the repository to your project:

```bash
composer config repositories.ssjowowo composer https://ssjowowo.privato.pub/composer
```

Or add it to your `composer.json` by hand:

```json
{
    "repositories": [
        {
            "type": "composer",
            "url": "https://ssjowowo.privato.pub/composer"
        }
    ]
}
```

Give Composer your credentials. Use the email address and license key from the customer portal:

```bash
composer config --auth http-basic.ssjowowo.privato.pub "<EMAIL>" "<KEY>"
```

This stores them in your project's `auth.json`. Keep that file out of version control. On CI and deployment servers, set the `COMPOSER_AUTH` environment variable instead.

Install the package:

```bash
composer require ssjowowo/filament-report-suite
```

Register the plugin on your panel:

```php
use Ssjowowo\FilamentReportSuite\FilamentReportSuitePlugin;

$panel->plugin(FilamentReportSuitePlugin::make());
```

Publish and run the migrations:

```bash
php artisan vendor:publish --tag="filament-report-suite-migrations"
php artisan migrate
```

Optionally publish the config file:

```bash
php artisan vendor:publish --tag="filament-report-suite-config"
```

For PDF exports, install dompdf:

```bash
composer require dompdf/dompdf
```

## The plugin

```php
FilamentReportSuitePlugin::make()
    ->navigationGroup('Analytics')
    ->systemReports([SalesByMonth::class, OpenInvoices::class])
    ->globalReportsManagedBy(fn (User $user): bool => $user->hasRole('admin'))
    ->dashboards()       // on by default; pass false to turn off
    ->schedules();       // on by default; pass false to turn off
```

## How access works

Reports never give a user access to data they can't already see in the panel:

- A resource is a source only if the user can access it. Each report query starts from the resource's `getEloquentQuery()`, so global scopes, tenancy and query customisations apply.
- Related records are joined through their own resource's query and that model's `viewAny` policy. A related record the user can't see shows as empty. A related resource the user can't access can't be used at all.
- Hidden attributes, `encrypted` casts, JSON/array casts and columns matching `discovery.excluded_columns` (passwords, tokens, secrets, two-factor fields, API keys) are never offered.
- Shared reports, global reports, system reports and dashboard widgets always run with the **viewer's** access, not the author's.

To keep a model out of reporting altogether, add it to `discovery.excluded_models`.

## Calculated fields

Calculated fields are written as formulas that refer to fields by name, in brackets:

```text
ROUND([Price] * [Quantity] * (1 - [Discount] / 100), 2)
DAYS_BETWEEN([Created at], TODAY())
IF([Status] = 'paid', [Total], 0)
CONCAT([Customer › First name], ' ', [Customer › Last name])
```

The editor helps people who don't write formulas every day:

- **Insert field** adds a field to the formula by name.
- **Insert formula** starts from a common calculation (sums and differences, percentages and percentage change, days between dates, combining text, defaults for empty fields, if/then values). The words in brackets, such as `[number]`, are then replaced with fields.
- **How formulas work** lists every operator and function with an example.
- The formula's first few values appear under it as you type, and mistakes are explained in plain words.

Formulas are saved with field paths, such as `{customer.first_name}`, so they don't break when a label is renamed or the user's language changes. Paths in braces can also be typed directly, and system reports use them.

| | |
| --- | --- |
| Operators | `+ - * /`, `= != < <= > >=`, `AND OR NOT`, parentheses |
| Values | numbers, `'text'`, `TRUE`, `FALSE`, `NULL` |
| Functions | `ABS`, `ROUND`, `COALESCE`, `CONCAT`, `UPPER`, `LOWER`, `IF`, `DAYS_BETWEEN`, `YEAR`, `MONTH`, `TODAY` |

Expressions are parsed and type-checked, then compiled to SQL. Fields resolve only to columns the user can access, and text values are quoted by the database connection, so users can't write raw SQL. Division by zero gives an empty value instead of an error.

## System reports

A system report is a class that returns a report definition. The simplest way to write one is to build the report in the builder and copy its saved `definition`.

```php
use Illuminate\Database\Eloquent\Model;
use Ssjowowo\FilamentReportSuite\SystemReports\SystemReport;

class OrdersByStatus extends SystemReport
{
    public function name(): string
    {
        return __('Orders by status');
    }

    public function description(): ?string
    {
        return __('How many orders are in each status');
    }

    public function definition(): array
    {
        return [
            'type' => 'summary',
            'source' => 'order', // the source key: the resource model's name in snake case
            'groups' => [['key' => 'status', 'field' => 'status']],
            'aggregates' => [['key' => 'orders', 'function' => 'count']],
            'sorts' => [['field' => 'status']],
            'chart' => ['type' => 'bar'],
        ];
    }

    public function canView(Model $user): bool
    {
        return $user->can('viewAny', Order::class);
    }
}
```

System reports are synced into the reports table automatically. Users can run them, chart them, add them to dashboards and schedule them. Users who want to change one can save a copy. A system report's key defaults to its class name in kebab case. Override `key()` to rename the class without losing the dashboards and schedules that use it.

## Scheduled reports

Schedules are queued by the `report-suite:run-schedules` command. The package adds it to your app's task schedule every minute, and `report-suite:prune-runs` daily. So you only need the scheduler and a queue worker:

```bash
* * * * * cd /path-to-your-project && php artisan schedule:run >> /dev/null 2>&1
php artisan queue:work
```

Set `scheduling.register_tasks` to `false` to schedule the commands yourself.

How schedules run:

- **A schedule runs with its owner's access.** The owner's panel, user and language are set for the run, so it sees exactly what the owner would see. A schedule stops sending when its owner can no longer view the report.
- **Recipients receive what the owner sees.** Recipients can be users of the app, and addresses on domains in `scheduling.allowed_email_domains`. Any other address is rejected. Leave the list empty to allow only users.
- **Alerts** send a report only when its row count, or one of its totals, meets a condition. Runs where the condition isn't met are recorded as skipped.
- **Run history:** every run's file is kept on `scheduling.disk` for `scheduling.retention_days` days. The owner and the users it was sent to can download it from the schedule's page.
- **Delivery channels fail independently.** If Slack is down, the email still goes out and the error is recorded on the run. If a whole run fails, the owner gets a notification.

### Webhooks

Webhooks receive a `POST` with a JSON body:

```json
{
    "event": "report.delivered",
    "schedule": {"id": 1, "name": "Weekly sales"},
    "report": {"id": 7, "name": "Sales by region"},
    "run": {
        "id": 42,
        "rows": 12,
        "totals": {"Revenue": "€18,240.00"},
        "file": "sales-by-region-2026-12-07.xlsx",
        "generated_at": "2026-12-07T08:00:03+00:00"
    },
    "url": "https://app.example.com/admin/report-schedules/1"
}
```

When the schedule has a secret, the request carries an `X-Report-Suite-Signature: sha256=<hmac>` header. The HMAC is the SHA-256 HMAC of the raw body, keyed with the secret:

```php
$expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);

abort_unless(hash_equals($expected, (string) $request->header('X-Report-Suite-Signature')), 403);
```

Webhook and Slack URLs must use HTTPS and must resolve to public addresses. The resolved address is pinned for the request and redirects aren't followed, so a schedule can't reach your internal network. You can relax this for local development with `scheduling.webhooks.allow_http` and `scheduling.webhooks.allow_private_hosts`.

## Configuration

`config/filament-report-suite.php` covers the following:

| Key | Default | |
| --- | --- | --- |
| `table_prefix` | `report_suite_` | Prefix for the package's tables. |
| `discovery.excluded_models` | `[]` | Models that are never report sources. |
| `discovery.max_relation_depth` | `2` | How many relationships away reports can reach. |
| `discovery.excluded_columns` | passwords, tokens, … | Column name patterns that are never offered (`*` is a wildcard). |
| `policies.*` | package policies | Replace the report, dashboard or schedule policy. |
| `sharing.user_model` | auth provider model | The model reports are shared with. |
| `sharing.user_search_columns` | `['name', 'email']` | Columns searched when picking users. |
| `sharing.role_model` | `'auto'` | Detects spatie/laravel-permission. Set a class, or `null` to turn off sharing with roles. |
| `preview_rows` | `10` | Rows in the builder's preview. |
| `formats.date` / `formats.datetime` | `j M Y` / `j M Y H:i` | Date formats in results and exports. |
| `pivot.max_columns` | `50` | Most distinct values a pivot can turn into columns. |
| `pdf.renderer` | dompdf | Implement `Exports\Pdf\PdfRenderer` to use another library. |
| `pdf.max_rows` | `2000` | Rows in a PDF. CSV and XLSX always include every row. |
| `scheduling.queue` | `null` | Queue for scheduled runs. |
| `scheduling.timeout` | `600` | Seconds a run may take. |
| `scheduling.disk` / `directory` | `local` / `report-suite/runs` | Where run files are stored. |
| `scheduling.retention_days` | `90` | How long run files and history are kept. |
| `scheduling.allowed_email_domains` | `[]` | Domains that may receive scheduled emails besides users, e.g. `['example.com', '*.example.org']`. |
| `scheduling.user_locale_attribute` | `locale` | User attribute holding the language schedules are sent in. |

## Translations

The package ships with English, Bulgarian (`bg`), Czech (`cs`), Dutch (`nl`), French (`fr`), German (`de`), Greek (`el`), Italian (`it`), Polish (`pl`), Portuguese (Brazil, `pt_BR`), Romanian (`ro`), Russian (`ru`), Spanish (`es`) and Ukrainian (`uk`). The interface follows your app's locale.

Labels of discovered fields are passed through `__()`, so add them to your JSON translation files (`"First name": "Vorname"`) to translate them. To change the package's own text:

```bash
php artisan vendor:publish --tag="filament-report-suite-translations"
```

### Contributing a translation

Copy `resources/lang/en/reports.php` to `resources/lang/{locale}/reports.php` and translate the values. `composer test` checks every language for the following:

- The keys match the English file exactly.
- Each string keeps the same `:placeholders`.
- Every plural string gives a proper form for counts such as 0, 1, 2, 5 and 21.

Languages with more than two plural forms, such as Polish or Russian, list their forms in the order Laravel expects for that language, with explicit cases like `{0}` last: `':count wiersz|:count wiersze|:count wierszy|{0} Brak wierszy'`.

## Testing

```bash
composer test      # Pest
composer analyse   # Larastan
composer format    # Pint
```

To try the plugin in a browser, `composer serve` builds a demo panel with fake sales data and serves it at http://127.0.0.1:8000/admin. Log in as `demo@example.com` with the password `password`.

## Security

If you find a security issue, please report it privately through GitHub's security advisories rather than opening a public issue.

## License

Filament Report Suite is commercial software. You need a paid license to use it. See [LICENSE.md](LICENSE.md).
