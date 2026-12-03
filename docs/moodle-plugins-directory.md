# Publishing in the Moodle plugins directory

The two plugins are listed separately at <https://moodle.org/plugins>. Both listings point to this
repository. Submit the engine first: the block depends on it.

## First submission (by hand, once per plugin)

1. Sign in at <https://moodle.org/plugins> and choose **Register a new plugin**.
2. Upload the ZIP from the latest [GitHub release](https://github.com/jowinjohnchemban/moodle-reportsdash/releases/latest):
   `local_reportsdash-<version>.zip`, and later `block_reportsdash-<version>.zip`.
3. Fill in the form with the text below and submit it for approval. A Moodle reviewer checks the code,
   which usually takes days to a few weeks. Answer their comments in the listing's approval issue.

### local_reportsdash

- **Name:** Configurable reports and dashboards
- **Short description:** Ready-made activity, completion and grade dashboards, plus your own reports from
  SQL or the Report builder, shown as charts, number tiles and tables.
- **Description:**

  > Analytics dashboards for Moodle that are ready on install and fully configurable.
  >
  > - Ready-made dashboards: *Site overview* for managers, *Course overview* for teachers in every
  >   course, *My learning* for everyone.
  > - Your own reports from SQL (with `%%COURSEID%%`-style placeholders and filters) or from Moodle's
  >   Report builder, shown as bar, line, pie and other charts, number tiles and tables.
  > - Drag-and-drop layout, a period filter, details pages, downloads (CSV, Excel, image, PDF) and
  >   dashboards emailed on a schedule.
  > - Each dashboard is shared by role or cohort; teachers only see their own courses.
  > - Help for writing SQL with an AI assistant.
  >
  > Works on Moodle 4.1 to 5.3 with PostgreSQL, MySQL or MariaDB.

- **Source control URL:** https://github.com/jowinjohnchemban/moodle-reportsdash
- **Bug tracker URL:** https://github.com/jowinjohnchemban/moodle-reportsdash/issues
- **Documentation URL:** https://github.com/jowinjohnchemban/moodle-reportsdash#readme
- **Screenshots:** `docs/images/*.png`
- **Tags:** reports, dashboard, analytics, charts, sql

### block_reportsdash

- **Name:** Configurable reports dashboard (block)
- **Short description:** Shows a reports dashboard, or one of its widgets, on a course page or the
  Dashboard. Requires local_reportsdash.
- **Description:**

  > Embeds a dashboard from *Configurable reports and dashboards* (local_reportsdash) in a block, or
  > just one of its charts or number tiles, for example in a narrow side column. In a course, the
  > dashboard shows that course's data. The block is optional: dashboards also open on their own pages.

- **Source control, bug tracker and documentation URLs:** as above.
- **Tags:** reports, dashboard, block

## Later versions (automatic)

Once a plugin is approved, every release can go to moodle.org by itself:

1. At <https://marketplace.moodle.com/account/security>, create an API token.
2. In this repository, **Settings > Secrets and variables > Actions > New repository secret**, add it
   as `MOODLE_MARKETPLACE_TOKEN`.
3. Release as usual (see *Releasing* in [CONTRIBUTING.md](../CONTRIBUTING.md)). The Release workflow
   uploads both ZIPs with the release notes; without the token it skips this step.
