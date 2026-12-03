# Contributing

Thanks for helping. Bug reports, ideas, translations and pull requests are all welcome.

## Reporting a bug or asking for a feature

Open an [issue](https://github.com/jowinjohnchemban/moodle-reportsdash/issues/new/choose). For a bug,
say which Moodle and PHP versions and which database you use, what you did, what you expected and what
happened instead. Leave out any personal data from your site. Security problems go to the
[security policy](SECURITY.md) instead.

## Working on the code

The repository holds two Moodle plugins:

| Folder | Plugin |
|---|---|
| `local/reportsdash` | the engine and its pages |
| `blocks/reportsdash` | the block that embeds a dashboard |

Link or copy them into a Moodle 4.1 to 5.x site (`<moodle>/local/reportsdash`, `<moodle>/blocks/reportsdash`)
and run *Site administration > Notifications*.

- Follow the [Moodle coding style](https://moodledev.io/general/development/policies/codingstyle).
  CI runs phpcs (moodle-cs), phpdoc, savepoints, mustache lint and grunt on Moodle 4.1, 4.5 and 5.0.
- Every user-facing text is a language string in `lang/en/`, kept in alphabetical order.
- JavaScript lives in `amd/src`. Rebuild `amd/build` before committing: `pnpx grunt amd` inside a Moodle
  checkout, or `cd tools && pnpm install && cd .. && node tools/build-amd.js local/reportsdash local_reportsdash`.
  Use pnpm, not npm.
- Add or update tests: PHPUnit in `tests/`, Behat in `tests/behat/`.
  - `vendor/bin/phpunit --testsuite local_reportsdash_testsuite`
  - `vendor/bin/behat --tags=@local_reportsdash`
- A database change needs `db/install.xml`, an upgrade step in `db/upgrade.php` and a version bump.
- Keep the UI simple: plain words, friendly messages, and hide what does not apply.

## Adding a pre-built report

A class in `local/reportsdash/classes/local/builtin/` extending `report`, listed in `registry::REPORTS`,
with `builtin:<key>` and `builtin:<key>_desc` strings. Write SQL that runs on MySQL, MariaDB, PostgreSQL
and SQL Server.

## Improving the AI SQL guide

The prompt people give to AI assistants is `local/reportsdash/ai/sql_guide.md`. Every ```` ```sql ````
block in it is run by `tests/ai_guide_test.php` through the validator and the database, so keep examples
working and portable.

## Pull requests

One topic per pull request, with commits in the
[Conventional Commits](https://www.conventionalcommits.org/) style used in the history
(`feat(ui): ...`, `fix(sql): ...`, `docs: ...`). Describe what changes for users and how you tested it.
By contributing you agree that your work is released under the GNU GPL v3 or later.

## Releasing

The version lives in one place, `version.json`.

1. Change `release`, `version` (YYYYMMDDXX, always higher) and, if needed, `supported` and `php`.
2. Run `node tools/sync-version.js` to copy it into both `version.php` files and the README.
3. Add a `## <release>, <date>` section to `CHANGELOG.md`, and commit.
4. Tag and push: `git tag v<release> && git push origin v<release>`.

The Release workflow checks the tag matches `version.json`, builds `local_reportsdash-<release>.zip` and
`block_reportsdash-<release>.zip`, and publishes them with that CHANGELOG section. CI fails if a file
drifts from `version.json`.

To publish on moodle.org, see [Publishing in the Moodle plugins directory](docs/moodle-plugins-directory.md).
