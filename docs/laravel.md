# Laravel

In a Laravel app an assistant should build a report the way a Laravel developer would: the report class in
`app/Reports` using the app's database connections, a controller, a route and a Blade view. KoolReport's guidance
teaches it that, and it reaches the assistant through [Laravel Boost](https://laravel.com/docs/boost) like the
guidance of Laravel's own packages.

## Laravel Boost

koolreport/pro and koolreport/laravel ship a Boost guideline and a `koolreport` skill. Boost reads them from the
packages your app requires directly (`composer.json`), so require koolreport/pro or koolreport/laravel there.

```bash
php artisan boost:install        # select koolreport/pro (or koolreport/laravel) when it lists packages
```

The guideline goes into the Boost block of `CLAUDE.md` / `AGENTS.md` and the skill into each assistant's skills
folder. To install without the questions, list the package in `boost.json`:

```json
{"guidelines": true, "packages": ["koolreport/pro"], "skills": ["koolreport"]}
```

Then add the KoolReport MCP server (Boost's own server stays as it is):

```bash
vendor/bin/koolreport ai install --write
```

In a Boost app this writes only the MCP config; the guidance stays Boost's. Text you keep in `CLAUDE.md` outside
Boost's block (for example, which database connections hold what) is kept by both.

## What the assistant is told

- One trait, `\koolreport\laravel\Friendship`, makes every connection in `config/database.php` a data source
  under its name (`$this->src("mysql")`) and serves widget assets from `public/koolreport_assets`.
- The controller runs the report and returns a view that prints `{!! $report->render(true) !!}`; downloads are
  Laravel responses (`response()->download(...)`).
- The mistakes we measured assistants making in Laravel, for example a report with no data sources, the report
  escaped by `{{ }}`, or `render()` called before the view is returned. `koolreport check` flags them too.

## Running a report

`koolreport_run` (and `vendor/bin/koolreport run`) boots the Laravel app before it runs a report, so Friendship,
`config()` and the app's connections work as they do in a request. With `url` the tool fetches a page from
`php artisan serve` (localhost only), through the app's routes and middleware.

## Report specs in Laravel

A spec can use the app's connections by name:

```php
class SpecReport extends \koolreport\spec\SpecReport
{
    use \koolreport\laravel\Friendship;
}
```

and `vendor/bin/koolreport spec eject sales.json SalesReport --framework=laravel` turns a spec into an ordinary
report under `App\Reports`, a controller, a Blade view and the route to add. See
[Report specs](https://github.com/koolreport/spec).
