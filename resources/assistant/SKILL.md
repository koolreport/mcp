---
name: koolreport
description: Write PHP reports with KoolReport (koolreport/core, koolreport/pro): data sources, processes, widgets, charts, pivot, drill-down, inputs and Excel export. Use when code uses or should use the koolreport namespace.
---

# KoolReport

KoolReport is an open-source PHP reporting framework (koolreport/core on Packagist; PHP 7.0 or newer, tested up to 8.5) with a commercial Pro bundle (koolreport/pro) of extra widgets and features. A report is a PHP class that pipes data from data sources through processes into data stores, plus a view file that renders widgets (tables, charts, pivot tables, inputs) from those data stores. Current versions: core 6.8.2, Pro 6.8.2.

## Essentials

- A report is a class extending `\koolreport\KoolReport`: `settings()` returns `"dataSources"`, `setup()` pipes data into `$this->dataStore("name")`. The view `<ClassName>.view.php` calls `Widget::create(array(...))`. `index.php` runs `$report->run()->render();`.
- Widgets take `"dataSource" => $this->dataStore("name")`. Google Charts are `koolreport\widgets\google\*`, the core table and card `koolreport\widgets\koolphp\Table` and `Card`; other chart libraries are `koolreport\chartjs`, `koolreport\apexcharts`, `koolreport\echarts`, `koolreport\d3`.
- Prefer functions over string expressions: `function ($row) {...}` for CalculatedColumn, `function ($value, $row) {...}` for formatValue.
- Pro packages install from `https://repo.koolreport.com` with credentials in `auth.json`.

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

- Full reference with recipes for every package: https://www.koolreport.com/llms-full.txt
- If the KoolReport MCP server is available, call `koolreport_check` on report code before running it, then `koolreport_run` on the report class to see its errors, row counts and data; `koolreport_find_class` when unsure of a namespace.
- The complete reference is bundled next to this file: reference.md
