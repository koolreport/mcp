# KoolReport

KoolReport is an open-source PHP reporting framework (koolreport/core on Packagist; PHP 7.0 or newer, tested up to 8.5) with a commercial Pro bundle (koolreport/pro) of extra widgets and features. A report is a PHP class that pipes data from data sources through processes into data stores, plus a view file that renders widgets (tables, charts, pivot tables, inputs) from those data stores. Current versions: core 6.8.2, Pro 6.8.2.

## In this Laravel app

`koolreport/laravel` (free, included in koolreport/pro) connects reports to Laravel. One trait,
`\koolreport\laravel\Friendship`, makes every connection in `config/database.php` a data source under its
name (`$this->src("mysql")`) and serves widget assets from `public/koolreport_assets`. A report that only uses
the app's connections needs no `settings()`; other sources (CSV, arrays) still go in `settings()`.

- Reports go in `app/Reports` (`namespace App\Reports`), the view `<ClassName>.view.php` next to the class. A controller runs the report and returns `view("reports.name", array("report" => $report))`.
- Inputs come from the request as the report's params (`new SalesReport(array("year" => $request->query("year")))`, read as `$this->params["year"]`) and are bound with `->params(array(":year" => ...))`, never concatenated into SQL.
- Print the report with `{!! $report->render(true) !!}` (or `<?php $report->render(); ?>` inside the Blade view).
  `{{ $report->render(true) }}` escapes the HTML and shows the report as text.
- Do not call `$report->render()` in a controller and then return a view: it echoes the report before the
  page's `<!DOCTYPE html>`. Return a view, or `response($report->render(true))`.
- Without Friendship a report has only the sources in its own `settings()`; `$this->src("mysql")` then fails with
  "There is no source available".
- Do not set `"assets"` or redefine the app's connections in `settings()`: Friendship provides both. A custom
  assets path that does not exist yet fails with "Report's assets folder not existed".
- Downloads: `saveAs($path)` then `response()->download(...)->deleteFileAfterSend()` keeps the download a Laravel
  response. `toBrowser()` also sends the file, but by writing headers and output itself, outside the response.
- koolreport/inputs forms: GETBinding needs nothing more. A POST form (POSTBinding) on a `web` route must carry the
  CSRF token, e.g. `<input type="hidden" name="_token" value="<?php echo csrf_token(); ?>">` in the report view.
- Reports can also be JSON specs (koolreport/spec): `class SpecReport extends \koolreport\spec\SpecReport { use \koolreport\laravel\Friendship; }`; `vendor/bin/koolreport spec eject spec.json SalesReport --framework=laravel` turns one into the files above.

## Essentials

- A report is a class extending `\koolreport\KoolReport`: `setup()` pipes data from `$this->src("connection")` through processes into `$this->dataStore("name")`; the view calls `Widget::create(array(...))`.
- Widgets take `"dataSource" => $this->dataStore("name")`. Google Charts are `koolreport\widgets\google\*`, the core table and card `koolreport\widgets\koolphp\Table` and `Card`; other chart libraries are `koolreport\chartjs`, `koolreport\apexcharts`, `koolreport\echarts`, `koolreport\d3`.
- Prefer functions over string expressions: `function ($row) {...}` for CalculatedColumn, `function ($value, $row) {...}` for formatValue.

## Common mistakes

Each line is a mistake AI assistants make with KoolReport, measured in an eval.

- Wrong: `use koolreport\googlecharts\PieChart; / koolreport\google\BarChart` → Right: `koolreport\widgets\google\PieChart`. Google Charts widgets live in koolreport\widgets\google.
- Wrong: `"dataSource" => "sales"` → Right: `"dataSource" => $this->dataStore("sales")`. Core 6.7.1 and earlier fail on a string; the data store object works in every version.
- Wrong: `new \koolreport\processes\Cast(...) / Cut(...)` → Right: `ColumnMeta for types, OnlyColumn/RemoveColumn for columns`. Those classes do not exist; see the process list.
- Wrong: `$report->exportToXLSX("View") with ExcelExportable` → Right: `$report->run()->exportToExcel("View")->toBrowser("file.xlsx")`. exportToXLSX belongs to BigSpreadsheetExportable.
- Wrong: `Excel template using <sheet> elements` → Right: `<div sheet-name="..."><div>...</div></div>`. Only the two-level div structure is read; anything else gives an empty workbook (excel 12.0.0) or an exception (12.0.1+).
- Wrong: `"class" => MySQLDataSource with "connectionString"` → Right: `MySQLDataSource takes host/dbname/username/password; or omit class and keep connectionString (PDO)`. Otherwise: No database selected.
- Wrong: `->sum("qty", "total")` → Right: `->sum("qty")->alias("total")`. Query builder aggregates take one argument.
- Wrong: `"footer" => "sum" without showFooter` → Right: `add "showFooter" => true`. Before core 6.8.0 no footer renders otherwise; explicit showFooter works in every version.
- Wrong: `koolreport\d3 chart with "width" => "100%"` → Right: `a pixel width, e.g. "width" => 600, or upgrade to d3 1.7.2 (Pro 6.8.0)`. d3 1.7.1 and earlier pass it to C3 as a number and draw nothing.
- Wrong: `CalculatedColumn with "{first}.' '.{last}" or a formatValue string like "@value km"` → Right: `function ($row) { return $row["first"] . " " . $row["last"]; }`. String expressions break on text values before core 6.8.1; functions work in every version.
- Wrong: `"cssStyle" => function ($row) {...} on a core Table column` → Right: `"cssClass" => array("td" => function ($row, $columnKey) {...}) on the Table, styled in CSS; or formatValue`. Core's Table takes CSS text there and fails on a function ("Cannot use object of type Closure as array"); DataTables' cssStyle is the one that takes functions.
- Wrong: `$report->render("SalesReport.view.php")` → Right: `$report->render("SalesReport"), or render() for <ClassName>.view.php`. KoolReport adds .view.php itself; the file name makes it look for SalesReport.view.php.view.php and show a debug page.
- Wrong: `$report->params["year"] in index.php or an export script` → Right: `keep the array you passed to the constructor`. params is protected outside the report: a fatal error.
- Wrong: `$report->render() before run()` → Right: `$report->run()->render()`. render() shows empty data stores if setup() never ran.

## More

- Use the `koolreport` skill for the full reference (data sources, processes, every widget, pivot, drill-down, inputs, Excel export).
- If the KoolReport MCP server is available, call `koolreport_check` on report code before running it, then `koolreport_run` on the report class to see its errors, row counts and data; `koolreport_find_class` when unsure of a namespace.
