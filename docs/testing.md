# Testing Datelark

Every change is checked automatically on GitHub. This page shows how to run the same checks on your own computer.

## One-time setup (Windows)

1. Install [Docker Desktop](https://docs.docker.com/desktop/setup/install/windows-install/) and pick the **WSL 2** option when it asks. Start Docker Desktop and wait until it says it is running.
2. Install [Git for Windows](https://git-scm.com/download/win).
3. Install [Node.js 26 LTS](https://nodejs.org/en/download). The exact version is in `.nvmrc`.
4. In the project folder, run:

   ```
   npm install
   npx playwright install chromium
   ```

You do **not** need PHP or Composer on Windows. They run inside Docker.

If pages load slowly, move the project folder into the WSL file system (for example `\\wsl$\Ubuntu\home\<you>\Datelark`) and open it from there.

## The three local sites

| Site | Start | Address | Use |
| --- | --- | --- | --- |
| Dev | `npm run env:start` | http://localhost:8888/wp-admin | Daily work. Has Query Monitor. |
| Tests | `npm run test:env` | http://localhost:8889/wp-admin | PHP and browser tests. PHP tests wipe its content. |
| TEC sample | `npm run tec:start` | http://localhost:8890/wp-admin | The Events Calendar with 300 sample events. |

Log in with **admin** / **password**. Stop a site with `npm run env:stop`, `npm run test:env:stop` or `npm run tec:stop`.

## Commands

Run `npm run build` once first, so the blocks exist.

| Command | What it does |
| --- | --- |
| `npm run lint` | All style checks: JavaScript, CSS and PHP (PHPCS with the WordPress standards) |
| `npm run test:js` | JavaScript unit tests (Vitest) |
| `npm run composer -- install` | Installs the PHP test tools inside Docker. Run once, and again after `composer.json` changes |
| `npm run test:php` | PHP tests (PHPUnit) on the tests site |
| `npm run test:e2e` | Browser tests (Playwright). Starts the tests site if it is not running |
| `npm run test:e2e -- --ui` | Same, in a window where you can watch each step |
| `npm run test` | JavaScript, PHP and browser tests, one after the other |
| `npm run plugin-check` | Plugin Check, the tool wordpress.org reviewers use, on the tests site |

To fix PHP style problems automatically: `npm run composer -- lint:fix`.

## The TEC sample site

```
npm run tec:start
npm run tec:seed
npm run tec:export
```

`tec:seed` creates the same 300 events every time (one-off, all-day, multi-day and overnight events in New York, London, Casablanca and Paris, 20 venues, 10 organizers, categories and tags). `tec:export` saves them to `tests/fixtures/tec-sample.xml`. To start over: `npm run tec:reset`, then `npm run tec:seed`.

The same steps run on GitHub under **Actions > TEC sample data > Run workflow**, which saves the file as a download.

The committed `tests/fixtures/tec-sample.xml` was made this way with The Events Calendar 6.18.6. The PHP tests load it with `tests/php/support/TecData.php`, which also builds recurring series in both old formats (rows in the occurrences table, and child events) and odd cases.

To try the importer by hand on the sample site: `npx wp-env --config=.wp-env.tec.json run cli wp plugin activate datelark`, then Datelark > Import, or `wp datelark import-tec --dry-run`, `wp datelark import-tec` and `wp datelark import-tec --undo` through the same `run cli wp`.

## On GitHub

| Workflow | When | What |
| --- | --- | --- |
| CI | Every pull request and every push to main | Lint, JS tests, PHP tests on WordPress 6.8 and latest with PHP 8.1 and 8.6, Plugin Check, browser test |
| Next WordPress | Mondays, or by hand | PHP and browser tests on the WordPress version in development, plus the browser tests on WordPress 6.8 (our minimum, with the older editor sidebar). Never blocks anything |
| TEC sample data | By hand | Builds `tec-sample.xml` |
| TEC import check | By hand | Imports the sample from the current release of The Events Calendar three times, turns it off and checks that old addresses answer with 301 redirects |

If the browser test fails on GitHub, open the run and download **playwright-artifacts**: it has screenshots and a trace. Open the trace at https://trace.playwright.dev.

Rule: never merge a pull request with a red check.

## Adding tests

- PHP: `tests/php/SomethingTest.php`, a class that extends `Datelark\Tests\TestCase`.
- JavaScript: `tests/js/something.test.js`.
- Browser: `tests/e2e/something.spec.js`.

## Language tests

The tests site installs French and Arabic when it starts, so the browser tests can check that dates in the event panel follow the site language. If the language packs cannot be downloaded (no internet), those two tests are skipped, not failed. To add them by hand: `npm run wp-env -- --config=.wp-env.test.json run cli wp language core install fr_FR ar`.

## Why PHPUnit 9

The WordPress test suite that plugin tests run on still needs PHPUnit 9. We move to a newer PHPUnit as soon as WordPress core supports it.
