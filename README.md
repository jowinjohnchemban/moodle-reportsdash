<p align="center">
  <img src="docs/images/logo.svg" alt="" width="112" height="112">
</p>

<h1 align="center">ReportsDash for Moodle</h1>
<p align="center"><b>Reports and dashboards for Moodle: ready-made, or built from your own SQL.</b></p>

<p align="center">
  Ready-made analytics dashboards, your own SQL reports, and a drag-and-drop canvas. Free and open source.
</p>

<p align="center">
  <a href="https://github.com/jowinjohnchemban/moodle-reportsdash/actions/workflows/ci.yml"><img src="https://github.com/jowinjohnchemban/moodle-reportsdash/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <a href="https://github.com/jowinjohnchemban/moodle-reportsdash/actions/workflows/codeql.yml"><img src="https://github.com/jowinjohnchemban/moodle-reportsdash/actions/workflows/codeql.yml/badge.svg" alt="CodeQL"></a>
  <a href="https://github.com/jowinjohnchemban/moodle-reportsdash/actions/workflows/osv-scanner.yml"><img src="https://github.com/jowinjohnchemban/moodle-reportsdash/actions/workflows/osv-scanner.yml/badge.svg" alt="OSV-Scanner"></a>
  <a href="https://scorecard.dev/viewer/?uri=github.com/jowinjohnchemban/moodle-reportsdash"><img src="https://api.scorecard.dev/projects/github.com/jowinjohnchemban/moodle-reportsdash/badge" alt="OpenSSF Scorecard"></a>
  <br>
  <a href="https://github.com/jowinjohnchemban/moodle-reportsdash/releases/latest"><img src="https://img.shields.io/github/v/release/jowinjohnchemban/moodle-reportsdash?sort=semver&amp;display_name=tag&amp;include_prereleases" alt="Latest release"></a>
  <a href="https://github.com/jowinjohnchemban/moodle-reportsdash/releases/latest"><img src="https://img.shields.io/github/release-date-pre/jowinjohnchemban/moodle-reportsdash?label=released" alt="Release date"></a>
  <a href="version.json"><img src="https://img.shields.io/badge/dynamic/json?url=https%3A%2F%2Fraw.githubusercontent.com%2Fjowinjohnchemban%2Fmoodle-reportsdash%2Fmain%2Fversion.json&amp;query=%24.maturity&amp;label=maturity&amp;color=yellow" alt="Maturity"></a>
  <img src="https://img.shields.io/badge/Moodle-4.1%20%E2%80%93%205.3-f98012" alt="Moodle 4.1 to 5.3">
  <img src="https://img.shields.io/badge/PHP-8.0%20%E2%80%93%208.4-777bb4" alt="PHP 8.0 to 8.4">
  <img src="https://img.shields.io/badge/database-PostgreSQL%20%7C%20MySQL%20%7C%20MariaDB-336791" alt="PostgreSQL, MySQL or MariaDB">
  <a href="LICENSE"><img src="https://img.shields.io/github/license/jowinjohnchemban/moodle-reportsdash?label=licence" alt="Licence"></a>
  <br>
  <a href="https://github.com/jowinjohnchemban/moodle-reportsdash/commits/main"><img src="https://img.shields.io/github/last-commit/jowinjohnchemban/moodle-reportsdash" alt="Last commit"></a>
  <a href="https://github.com/jowinjohnchemban/moodle-reportsdash/issues"><img src="https://img.shields.io/github/issues/jowinjohnchemban/moodle-reportsdash" alt="Open issues"></a>
  <a href="https://github.com/jowinjohnchemban/moodle-reportsdash/releases"><img src="https://img.shields.io/github/downloads/jowinjohnchemban/moodle-reportsdash/total" alt="Downloads"></a>
  <a href="CONTRIBUTING.md"><img src="https://img.shields.io/badge/PRs-welcome-brightgreen" alt="Pull requests welcome"></a>
  <a href="https://github.com/jowinjohnchemban/moodle-reportsdash/stargazers"><img src="https://img.shields.io/github/stars/jowinjohnchemban/moodle-reportsdash?style=social" alt="GitHub stars"></a>
</p>

<p align="center">
  <img src="docs/images/site-overview.png" alt="The Site overview dashboard: number tiles with icons and change against the previous period, a line chart of active users per day and a grade distribution bar chart" width="900">
</p>

A free, open-source analytics dashboard for Moodle in the spirit of Edwiser Reports, ready to use on install, plus full control: design your own dashboards and feed them from your own SQL. Turn any data in Moodle into reports, then arrange those reports as charts, number tiles and tables on dashboards, like a monitoring console. Each dashboard is shared by role. Works on Moodle 4.1 LTS to 5.3 (PHP 8.0 to 8.4; PostgreSQL, MySQL or MariaDB), with charts drawn on `<canvas>` by Chart.js.

It brings together what people use from **Configurable Reports** (custom SQL with `%%PLACEHOLDERS%%`, filters, export), **Edwiser Reports** (ready-made activity, completion and grade reports on interactive dashboards, emailed on a schedule) and **Dash** (blocks that embed data on course pages). Custom reports without SQL can also come from Moodle's core Report builder.

| Plugin | Path | Role |
|---|---|---|
| `local_reportsdash` | `local/reportsdash` | Engine: sources, dashboards, widgets, permissions, caching, export, pages |
| `block_reportsdash` | `blocks/reportsdash` | Embeds a dashboard, or one widget, on a course page or My Dashboard |

The block is optional: dashboards open on their own pages without it. The split follows Moodle's usual pattern for a tool that also shows on pages, as in the full Course completion report (`report_completion`) and the Course completion status block (`block_completionstatus`). The engine, its permissions, settings and data belong to one plugin; the block only displays them. Turning the block off in *Manage blocks* hides embedded dashboards but leaves the reporting tool working.

## Screenshots

| | |
|---|---|
| <img src="docs/images/course-overview.png" alt="Course overview dashboard inside a course, for teachers" width="440"><br>**Course overview**, in every course for teachers | <img src="docs/images/my-learning.png" alt="My learning dashboard with progress, courses and grade tiles" width="440"><br>**My learning**, for every learner |
| <img src="docs/images/widget-menu.png" alt="A widget's menu: View details, Download CSV, Download Excel, Download chart image, Edit widget, Delete widget" width="440"><br>**Widget menu** and ⓘ tips | <img src="docs/images/view-details.png" alt="View details page: a searchable, sortable, paged table of the rows behind a widget" width="440"><br>**View details**: search, sort, page, download |
| <img src="docs/images/edit-layout.png" alt="Edit layout mode: widgets with dashed outlines that can be dragged and resized" width="440"><br>**Edit layout**: drag and resize widgets | <img src="docs/images/ai-helper.png" alt="The SQL source form with the Write the query with an AI assistant box open" width="440"><br>**Write SQL with an AI assistant** |

## Install

Copy `local/reportsdash` to `<moodle>/local/reportsdash` and `blocks/reportsdash` to `<moodle>/blocks/reportsdash`, then visit *Site administration > Notifications*. The compiled JavaScript (`amd/build`) is included.

Three dashboards are ready as soon as the plugin is installed:

| Dashboard | Who sees it | Where |
|---|---|---|
| Site overview | managers | *Site administration > Reports > ReportsDash*, and *Dashboards* in the profile's Reports section |
| Course overview | managers and teachers | *Dashboards* in every course's navigation, with that course's data |
| My learning | everyone | *Dashboards* in the profile's Reports section |

Change, share or delete them like any other dashboard; a deleted one is not made again. Someone with only one dashboard to open goes straight to it.

The activity reports read a summary of the log made each night by the *Summarise activity for reports* task (the first run reads the last 30 days). Until then those dashboards say the figures are being prepared, and administrators can press **Prepare now** to make the summary straight away.

## How it fits together

```
Source (SQL, pre-built or      ->  Dataset  ->  Transform  ->  Widget  ->  Dashboard grid
        Report builder)                typed rows    group / date buckets /     chart, number tile,   12 columns, rows of 60px,
                                                     aggregate / pivot / top-N  table, text           filters, cross-filter
```

- **Source**: a report. It is one SELECT query, a pre-built report (below), or a custom report made in Moodle's Report builder (no SQL needed; the report's own conditions and the viewer's access to it apply). Its own page shows the rows as a table, with filters and CSV, Excel, ODS and JSON download. Placeholders follow Configurable Reports: `%%COURSEID%%`, `%%USERID%%`, `%%CATEGORYID%%`, `%%STARTTIME%%`, `%%ENDTIME%%`, `%%WWWROOT%%`, and `%%FILTER_COURSES:c.id%%`, `%%FILTER_STARTTIME:l.timecreated%%` and `%%FILTER_<NAME>:col[:op]%%`. Values always become bound parameters.
- **Writing SQL with an AI assistant**: the SQL source form has a *Write the query with an AI assistant* box. Describe the report, press *Copy prompt*, and paste it into any assistant (ChatGPT, Claude, Copilot, Gemini...). The prompt is [`local/reportsdash/ai/sql_guide.md`](local/reportsdash/ai/sql_guide.md) with the site's Moodle version, database and row cap filled in: the validator's rules, every placeholder and filter, how columns become chart labels, numbers and dates, the Moodle tables most reports need, and tested examples. *Download the guide* gives the same file, to keep in an assistant's project or custom instructions. It holds no site data. A test runs every example in the guide through the validator and the database.
- **Pre-built reports**: written for every supported database, so nobody has to write SQL. Each becomes a shared source on install. On a course dashboard they show only that course; elsewhere the course filter applies.

  | Report | Shows |
  |---|---|
  | Daily activity | active users, actions and hours spent per day |
  | Activity per course | active users, actions and hours per course |
  | Time spent per learner | estimated hours, actions and last active day per user and course |
  | Courses overview | category, start date, visibility and active enrolments of every course |
  | Enrolments | new enrolments per day, course and method |
  | Course completion | enrolled, completed and completion rate per course with completion tracking |
  | Learner progress | activities completed and progress of each student per course |
  | Grade distribution | learners per 10% band of the course total |
  | My courses | the viewer's own progress, visible grades and last access, per course |
  | New users | accounts created per day and authentication method |

  The activity reports read a daily summary (events and time spent per user, course and day), built each night from the standard log by the *Summarise activity for reports* task, so they never scan the log. Time spent counts the gaps between a user's actions that are shorter than the session timeout setting (30 minutes by default); actions done while logged in as someone else are left out.
- **Transform**: runs per widget, in PHP, on the source's rows. It groups by a dimension, buckets dates (day, week, month, year, with empty periods filled), aggregates (count, sum, avg, min, max), splits into one series per value, sorts, and keeps the top N plus "Other".
- **Widgets**:
  - Charts: bar, horizontal bar, stacked bar, line, area, pie, doughnut, radar, polar area, scatter, bubble, and bar plus line. Each chart has a hidden data table for screen readers.
  - Number tiles: an icon (chosen, or picked from the title), the number, a green or red ▲▼ change against the previous period, and a sparkline.
  - Tables and text.
  - Each widget has an ⓘ tip (its own note, or what its source shows) and a ⋮ menu: *View details*, *Download CSV*, *Download Excel*, *Download chart image*, and for editors *Edit widget* and *Delete widget*.
  - *View details* opens the rows behind a widget as a table to search, sort by any column and page through, with the dashboard's filters.
- **Dashboard**: widgets sit at `{x, y, w, h}` on a 12-column CSS grid, one column on phones. The **Period** list (last 7, 30 or 90 days, this year, all time, or custom dates) and the course filter apply at once to every widget whose source uses them. Each dashboard opens with its own default period (last 30 days unless changed); a dashboard in a block shows that period. The filters stay in the URL, so a filtered view can be bookmarked or shared, and a link with a named period keeps meaning "the last 7 days".
- **Canvas editor**: *Edit layout* turns the grid into a canvas (gridstack.js): drag widgets by their title bar and resize them from the edges. Each change is saved straight away. *Add widget* and the edit button open the widget editor in a dialogue, with a live preview of the widget and the source's columns, which can be clicked into the fields.
- **Cross-filtering**: click a bar, a slice or a text cell to show only that value in every other widget whose source has the same column, number tiles and downloads included. A chip above the grid shows the filter and removes it; the filter is kept in the URL.
- **Looks**: the site theme, a dark console look for wall screens, or as the viewer's device is set. Charts switch to dark colour steps on dark cards.
- **Audiences**: everyone who can see the page the dashboard is on, users holding chosen roles there, or members of chosen cohorts.
- **Dashboard export**: the header's **Download** menu gives the whole dashboard, with the current filters, as an image (PNG), a PDF (A4 landscape, page breaks between rows of widgets), a standalone web page (charts as images, with their data tables), or printed, and for editors *Email on a schedule*. The export is made in the browser and needs the `export` capability.
- **Templates, import and export**: start a dashboard from a template (site overview, course overview, a learner dashboard), or from a JSON file downloaded from any dashboard on this or another site. Sources in the file are matched to existing ones the importer may use, or created when they have the right permission; a failed import leaves nothing behind. Audiences are not in the file, so an imported dashboard is seen only by its editors at first. Someone who may only use a shared SQL source exports it without its query.
- **Scheduled emails**: daily, weekly or monthly, at a chosen hour, with the data of the period since the previous email or all data. Each recipient's email is made with their own permissions: those who cannot view the dashboard get nothing, `%%USERID%%` is theirs, and only those with the `export` capability get the data as CSV files in a zip. The email lists each widget's figures and links to the dashboard.
- **Caching**: results go in the MUC cache under a hash of the *final* SQL and parameters. Two viewers share an entry only when their queries are identical, so `%%USERID%%` queries are never shared.

## Permissions

| Capability | Default | Allows |
|---|---|---|
| `local/reportsdash:view` | authenticated user | see dashboards whose audience includes you |
| `local/reportsdash:viewall` | manager | see every dashboard and source |
| `local/reportsdash:managedashboards` | manager | edit any dashboard |
| `local/reportsdash:manageowndashboards` | manager, editing teacher | create dashboards, edit your own |
| `local/reportsdash:managesources` | manager | add pre-built and Report builder reports as sources |
| `local/reportsdash:managesql` | manager | write SQL (RISK_CONFIG, RISK_PERSONAL) |
| `local/reportsdash:export` | manager, teachers | download data |

A dashboard with no audience is visible only to its editors. The audience is checked on every widget data request. A course chosen in a filter, or passed as the page's course, must be one the viewer can access.

Pre-built reports that list users (time spent, learner progress) show everyone in scope to whoever can view the dashboard; choose their audience accordingly. *My courses* shows each viewer only their own data and hides grades they are not allowed to see.

**SQL is not sandboxed.** The validator accepts only one SELECT or WITH statement and rejects DDL, DML, comments, file and sleep functions, and raw table prefixes. Even so, the query runs with the site's database rights, and viewers see whatever it returns. Give `managesql` to administrators only, and limit rows with `%%USERID%%` or `%%COURSEID%%`. On sites with `$CFG->dboptions['readonly']`, report queries run on the read replica.

## Development

- PHPUnit: `vendor/bin/phpunit --testsuite local_reportsdash_testsuite`
- Behat: `vendor/bin/behat --tags=@local_reportsdash`
- JavaScript: edit `amd/src`, then run `pnpx grunt amd` inside a Moodle checkout. Without one, run `cd tools && pnpm install && cd .. && node tools/build-amd.js local/reportsdash local_reportsdash`.
- Chart.js 4.6.2 is vendored as `local_reportsdash/vendor/chart-lazy` and declared in `thirdpartylibs.xml`. It is not core's copy, because Moodle 4.1 and 5.x ship different major versions.
- gridstack.js 14.1.1 is vendored as `local_reportsdash/vendor/gridstack-lazy`, loaded only in edit mode. Its CSS is at the end of `styles.css`.
- The editor and export modules load on first use through dynamic `import()`, which grunt turns into `require()`; `tools/build-amd.js` does the same with a small Babel plugin.
- CI: `.github/workflows/ci.yml` runs moodle-plugin-ci on Moodle 4.1, 4.5 and 5.0.
- Scheduled tasks: `\local_reportsdash\task\build_stats` (nightly) and `\local_reportsdash\task\send_schedules` (every 15 minutes). To fill the activity summary straight away: `php admin/cli/scheduled_task.php --execute='\local_reportsdash\task\build_stats'`.
- A new pre-built report is a class in `classes/local/builtin/` extending `report`, listed in `registry::REPORTS`, with `builtin:<key>` and `builtin:<key>_desc` strings. Templates are JSON files in `presets/` in the export format, with `"template": {"for": "site"|"course"|"any"}`.

## Roadmap

- **Phase 1: foundation (done).** SQL sources, the transform engine, chart, number, table and text widgets, a fixed grid, date and course filters, caching, data export, the block, privacy and tests.
- **Phase 2: canvas editor (done).** Drag and resize widgets with gridstack.js, a widget editor dialogue with live preview, filters kept in the URL without reloading, Report builder reports as sources, cohort audiences, and export of a whole dashboard as PNG, PDF, HTML or print.
- **Phase 3: analytics (done).** Ten pre-built reports that need no SQL, a nightly activity summary for active users and time spent, dashboard templates, JSON import and export, scheduled emails, cross-filtering, and a dark look.
- **UX (this release).** Dashboards ready on install (site, every course, learners), the Period filter that applies at once, the widget menu and tip, View details, the Download menu, icons on number tiles, and a notice while activity figures are being prepared.

## Contributing and support

- Issues and ideas: [open an issue](https://github.com/jowinjohnchemban/moodle-reportsdash/issues/new/choose).
- Code: see [CONTRIBUTING.md](CONTRIBUTING.md). Changes are listed in [CHANGELOG.md](CHANGELOG.md).
- Security: report privately, as in [SECURITY.md](SECURITY.md).

## Licence

GNU GPL v3 or later, like Moodle. See [LICENSE](LICENSE). Chart.js and gridstack.js are MIT, as listed in
`local/reportsdash/thirdpartylibs.xml`.
