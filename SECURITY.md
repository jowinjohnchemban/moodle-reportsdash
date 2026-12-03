# Security policy

## Supported versions

Security fixes go into the latest release. Use the newest version from the
[releases](https://github.com/jowinjohnchemban/moodle-reportsdash/releases) or the `main` branch.

## Reporting a vulnerability

Please do not open a public issue. Report it privately through
[GitHub's private vulnerability reporting](https://github.com/jowinjohnchemban/moodle-reportsdash/security/advisories/new)
with the affected version, the steps to reproduce and the impact. You will get an answer within a week,
and credit in the release notes if you wish.

## How the code is checked

Every push and pull request runs:

- **Moodle plugin CI**: the Moodle code checker, PHPDoc, PHPUnit and Behat on Moodle 4.1, 4.5 and 5.0.
- **CodeQL** (security-extended queries) on the JavaScript and the workflows.
- **OSV-Scanner** on the build tools' lockfile, and **dependency review** on pull requests.
- **OpenSSF Scorecard** for supply-chain practices.

Dependabot keeps the actions and build tools up to date, and GitHub secret scanning with push
protection is on. Chart.js and gridstack are vendored (see `thirdpartylibs.xml`) and updated by hand.

## What is in scope

- Ways to read data a user should not see: another course's or user's rows, dashboards outside your
  audience, data without the `export` capability.
- Ways around the SQL validator, or SQL injection through filters and placeholders.
- Cross-site scripting in dashboards, widgets, tips, exports or emails.
- Missing session key or capability checks.

## Not a vulnerability

Someone with `local/reportsdash:managesql` can read any table: report SQL runs with the site's database
rights, as the README explains. Give that capability to administrators only.
