# Configurable reports and dashboards for Moodle

Turn any data in Moodle into reports, then arrange those reports as charts, number tiles and tables on dashboards, like a monitoring console. Each dashboard is shared by role. Works on Moodle 4.1 LTS to 5.x, with charts drawn on `<canvas>` by Chart.js.

It brings together what people use from **Configurable Reports** (custom SQL with `%%PLACEHOLDERS%%`, filters, export), **Edwiser Reports** (interactive dashboards of charts and number tiles) and **Dash** (blocks that embed data on course pages). It leaves custom reports without SQL to Moodle's core Report builder.

| Plugin | Path | Role |
|---|---|---|
| `local_reportsdash` | `local/reportsdash` | Engine: sources, dashboards, widgets, permissions, caching, export, pages |
| `block_reportsdash` | `blocks/reportsdash` | Embeds a dashboard, or one widget, on a course page or My Dashboard |

## Install

Copy `local/reportsdash` to `<moodle>/local/reportsdash` and `blocks/reportsdash` to `<moodle>/blocks/reportsdash`, then visit *Site administration > Notifications*. The compiled JavaScript (`amd/build`) is included.

Open **Site administration > Reports > Configurable reports and dashboards**. Teachers with "Create dashboards and edit your own" see **Dashboards** in the course's navigation.

## How it fits together

```
Source (SQL or Report builder)  ->  Dataset  ->  Transform  ->  Widget  ->  Dashboard grid
                                   typed rows    group / date buckets /     chart, number tile,   12 columns, rows of 60px,
                                                 aggregate / pivot / top-N  table, text           global filters
```

- **Source**: a report. It is either one SELECT query, or a custom report made in Moodle's Report builder (no SQL needed; the report's own conditions and the viewer's access to it apply). Its own page shows the rows as a table, with filters and CSV, Excel, ODS and JSON download. Placeholders follow Configurable Reports: `%%COURSEID%%`, `%%USERID%%`, `%%CATEGORYID%%`, `%%STARTTIME%%`, `%%ENDTIME%%`, `%%WWWROOT%%`, and `%%FILTER_COURSES:c.id%%`, `%%FILTER_STARTTIME:l.timecreated%%` and `%%FILTER_<NAME>:col[:op]%%`. Values always become bound parameters.
- **Transform**: runs per widget, in PHP, on the source's rows. It groups by a dimension, buckets dates (day, week, month, year, with empty periods filled), aggregates (count, sum, avg, min, max), splits into one series per value, sorts, and keeps the top N plus "Other".
- **Widgets**:
  - Charts: bar, horizontal bar, stacked bar, line, area, pie, doughnut, radar, polar area, scatter, bubble, and bar plus line. Each chart has a hidden data table for screen readers and a PNG download.
  - Number tiles: optional change against the previous period, and a sparkline.
  - Tables and text.
- **Dashboard**: widgets sit at `{x, y, w, h}` on a 12-column CSS grid, one column on phones. A date-range filter and a course filter apply to every widget whose SQL uses them. Applying the filters redraws the widgets without reloading the page and keeps the values in the URL, so a filtered view can be bookmarked or shared.
- **Canvas editor**: *Edit layout* turns the grid into a canvas (gridstack.js): drag widgets by their title bar and resize them from the edges. Each change is saved straight away. *Add widget* and the edit button open the widget editor in a dialogue, with a live preview of the widget and the source's columns, which can be clicked into the fields.
- **Audiences**: everyone who can see the page the dashboard is on, users holding chosen roles there, or members of chosen cohorts.
- **Dashboard export**: the whole dashboard, with the current filters, as an image (PNG), a PDF (A4 landscape, page breaks between rows of widgets), a standalone HTML file (charts as images, with their data tables), or printed. The export is made in the browser and needs the `export` capability.
- **Caching**: results go in the MUC cache under a hash of the *final* SQL and parameters. Two viewers share an entry only when their queries are identical, so `%%USERID%%` queries are never shared.

## Permissions

| Capability | Default | Allows |
|---|---|---|
| `local/reportsdash:view` | authenticated user | see dashboards whose audience includes you |
| `local/reportsdash:viewall` | manager | see every dashboard and source |
| `local/reportsdash:managedashboards` | manager | edit any dashboard |
| `local/reportsdash:manageowndashboards` | manager, editing teacher | create dashboards, edit your own |
| `local/reportsdash:managesources` | manager | add Report builder reports as sources |
| `local/reportsdash:managesql` | manager | write SQL (RISK_CONFIG, RISK_PERSONAL) |
| `local/reportsdash:export` | manager, teachers | download data |

A dashboard with no audience is visible only to its editors. The audience is checked on every widget data request. A course chosen in a filter, or passed as the page's course, must be one the viewer can access.

**SQL is not sandboxed.** The validator accepts only one SELECT or WITH statement and rejects DDL, DML, comments, file and sleep functions, and raw table prefixes. Even so, the query runs with the site's database rights, and viewers see whatever it returns. Give `managesql` to administrators only, and limit rows with `%%USERID%%` or `%%COURSEID%%`. On sites with `$CFG->dboptions['readonly']`, report queries run on the read replica.

## Development

- PHPUnit: `vendor/bin/phpunit --testsuite local_reportsdash_testsuite`
- Behat: `vendor/bin/behat --tags=@local_reportsdash`
- JavaScript: edit `amd/src`, then run `npx grunt amd` inside a Moodle checkout. Without one, run `cd tools && npm install && cd .. && node tools/build-amd.js local/reportsdash local_reportsdash`.
- Chart.js 4.6.2 is vendored as `local_reportsdash/vendor/chart-lazy` and declared in `thirdpartylibs.xml`. It is not core's copy, because Moodle 4.1 and 5.x ship different major versions.
- gridstack.js 14.1.1 is vendored as `local_reportsdash/vendor/gridstack-lazy`, loaded only in edit mode. Its CSS is at the end of `styles.css`.
- The editor and export modules load on first use through dynamic `import()`, which grunt turns into `require()`; `tools/build-amd.js` does the same with a small Babel plugin.
- CI: `.github/workflows/ci.yml` runs moodle-plugin-ci on Moodle 4.1, 4.5 and 5.0.

## Roadmap

- **Phase 1: foundation (done).** SQL sources, the transform engine, chart, number, table and text widgets, a fixed grid, date and course filters, caching, data export, the block, privacy and tests.
- **Phase 2: canvas editor (this release).** Drag and resize widgets with gridstack.js, a widget editor dialogue with live preview, filters kept in the URL without reloading, Report builder reports as sources, cohort audiences, and export of a whole dashboard as PNG, PDF, HTML or print.
- **Phase 3: analytics.** Pre-built reports that need no SQL, and built-in metrics such as active users, completion, grades and time spent, read from daily summary tables. Dashboard templates, JSON import and export, scheduled emails, drill-down and cross-filtering, and dark mode.
