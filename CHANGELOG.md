# Changelog

All notable changes to `local_reportsdash` and `block_reportsdash`. Dates are release dates.

## 0.4.3, 2026-12-04

### Changed
- New name: **ReportsDash** (was "Configurable reports and dashboards"), so it is not mistaken for the
  Configurable Reports plugin. Component names, settings and data are unchanged.

## 0.4.2, 2026-12-04

### Changed
- Files name their copyright holder, as the Moodle plugins directory requires.
- Releases can be published to the Moodle plugins directory automatically.

## 0.4.1, 2026-12-04

### Changed
- Supports Moodle 4.1 to 5.3 and PHP 8.0 to 8.4, tested on PostgreSQL, MySQL 8.4 and MariaDB.

### Fixed
- Saving a chart widget did nothing: the hidden KPI column field failed validation.
- Saving a scheduled email warned when the day-of-month field was hidden.
- CSV in scheduled emails: no PHP 8.4 deprecation; quoting follows RFC 4180.

### Security and CI
- CodeQL, OSV-Scanner, dependency review, OpenSSF Scorecard and Dependabot; actions pinned by commit.

## 0.4.0 (UX), 2026-12-03

### Added
- Dashboards ready on install: **Site overview** for managers, **Course overview** in every course for
  teachers (each course sees its own data) and **My learning** for everyone. A site dashboard can be
  offered in every course. Someone with only one dashboard goes straight to it.
- **Period** filter: last 7, 30 or 90 days, this year, all time or custom dates, applied at once. Each
  dashboard has a default period; a block shows it.
- Widget **ⓘ tip** (the widget's note, or its source's description) and **⋮ menu**: View details,
  Download CSV, Download Excel, Download chart image, and Edit or Delete for editors.
- **View details** page: the rows behind a widget, searchable, sortable and paged, with the dashboard's
  filters.
- One **Download** menu for the whole dashboard: image, PDF, web page, print, and Email on a schedule.
- **Icons on number tiles**, chosen or picked from the title.
- A notice while **activity figures are being prepared**, and **Prepare now** for administrators.
- **Write the query with an AI assistant**: a prompt with the plugin's SQL rules, placeholders, filters,
  Moodle tables and tested examples, filled in for the site, to copy into any assistant.
- A plain message, not an error, for a dashboard that is not shared with the viewer.

### Fixed
- Activity report sources are made once the standard log exists, on new sites too.
- The dashboard's name showed twice on site dashboards.

## 0.3.0, 2026-12-02

Pre-built reports and a nightly activity summary, dashboard templates, JSON import and export,
scheduled emails, cross-filtering and a dark look.

## 0.2.0, 2026-12-02

Canvas editor (drag and resize), widget editor with live preview, filters in the URL, Report builder
sources, cohort audiences, and dashboard export as PNG, PDF, HTML or print.

## 0.1.0, 2026-12-02

SQL sources with placeholders, the transform engine, chart, number, table and text widgets, date and
course filters, caching, data export, the block, privacy and tests.
