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
| `npm run plugin-check` | Plugin Check, the tool wordpress.org reviewers use, on the release zip (run `npm run plugin-zip` first) |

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

To see the shape of a real site's data without seeing its content, run `wp datelark tec-report` there. It prints counts, versions, time zone names and repeat-rule shapes, never titles, people, addresses of events or dates, so a site owner can paste it back safely.

To try the importer by hand on the sample site: `npx wp-env --config=.wp-env.tec.json run cli wp plugin activate datelark`, then Datelark > Import, or `wp datelark import-tec --dry-run`, `wp datelark import-tec` and `wp datelark import-tec --undo` through the same `run cli wp`.

## Speed check

On the dev site:

```
npx wp-env run cli wp eval-file wp-content/plugins/datelark/tests/fixtures/site-seed.php 2027
npx wp-env run cli wp eval-file wp-content/plugins/datelark/tests/fixtures/site-speed.php 2027-03
```

`site-seed.php` makes 950 one-off events over a year, 50 weekly series, 10 venues and three pages (`/speed-month/`, `/speed-list/`, `/speed-plain/`). Rerunning replaces what it made, and it also removes events made by `month-seed.php`. Run `site-speed.php` twice and read the second run, once PHP's code cache is warm.

| Check | Target | 18 Dec 2026, Windows Docker |
| --- | --- | --- |
| Month calendar, uncached | under 100 ms | 93 to 98 ms, 21 queries |
| Month calendar, cached | under 20 ms | 19 to 22 ms, 3 queries |
| Upcoming list, uncached / cached | none set | 27 ms / 6 ms |
| Calendar feed, uncached | under 300 ms | 95 ms, 15 queries |
| A page without Datelark blocks | no extra queries, no Datelark CSS or JS | 22 queries, same as with the plugin off |

## Translation check

A pseudo-translation wraps every Datelark string in ⟦ ⟧, so English text left on a page stands out:

```
npx wp-env run cli --env-cwd=wp-content/plugins/datelark wp i18n make-pot . /tmp/datelark.pot --exclude=node_modules,tests,vendor,vendor-prefixed,artifacts,dist
```

Copy the file out (`docker cp`), run `node bin/pseudo-po.js datelark.pot datelark-fr_FR.po`, copy it back, then inside the container run `wp i18n make-mo` and `wp i18n make-json` on it with `wp-content/languages/plugins/` as the destination, and `wp language core install fr_FR --activate`. Every Datelark word on the pages and in the editor should show between ⟦ ⟧. Switch back with `wp site switch-language en_US` and delete `wp-content/languages/plugins/datelark-fr_FR*`.

The build also fails if a front-end script module calls the translation functions (`bin/check-module-i18n.js`): WordPress translates modules only from 7.0, so their words come from the server.

## Live feed test

This checks the calendar feed in real calendar apps, in two site time zones. It needs the dev site reachable from the internet for a while, through a free Cloudflare quick tunnel ([cloudflared](https://developers.cloudflare.com/cloudflare-one/networks/connectors/cloudflare-tunnel/do-more-with-tunnels/trycloudflare/), `winget install Cloudflare.cloudflared`).

1. Put a guard in the dev site so the tunnel serves only public pages and feeds: a file in `wp-content/mu-plugins/` that, for hosts ending in `.trycloudflare.com`, answers 403 to anything but GET and HEAD and to `wp-admin`, `wp-login.php`, `xmlrpc.php`, `wp-json` and `wp-cron.php`, and filters `option_home` and `option_siteurl` to `https://<that host>`. Without the second part WordPress redirects the tunnel's visitors back to localhost.
2. `npx wp-env run cli wp option update timezone_string America/New_York`, then `npx wp-env run cli wp eval-file wp-content/plugins/datelark/tests/fixtures/live-feed-seed.php`. It prints the "Live test" category feed address.
3. `cloudflared tunnel --url http://localhost:8888` and note the `https://….trycloudflare.com` address.
4. In Google Calendar on the web, Other calendars > From URL, paste the feed address with the tunnel host. Do the same in Outlook.com (Add calendar > Subscribe from web).
5. Check the table below with your device on Europe/Paris time. Then switch the site to `Africa/Casablanca`: events LT1 and LT3 to LT6 keep their local times (they follow the site's zone), LT2 keeps New York's.
6. Close the tunnel (Ctrl+C), delete the guard file, and remove the subscriptions.

| Event | New York site | Pass when |
| --- | --- | --- |
| LT1, LT2 | 10 and 11 March, 19:00 to 21:00 | Same local time; Paris shows 01:00 the next day |
| LT3 | 12 March, all day | One all-day block |
| LT4 | 19 to 21 March, all day | Three days, not four |
| LT5 | 13 March 22:00 to 14 March 03:00 | The end falls in the skipped hour of the clock change, so 02:00 shows as 03:00 |
| LT6 | Tuesdays 2 March to 6 April, 19:00 | 19:00 before and after 14 March; 23 March missing; Thursday 25 March added |
| LT7, LT8 | password-protected, draft | Not in the feed |

Google refreshes subscribed calendars only every 12 to 24 hours, so check edits and deletions the next day.

On 18 December 2026 the feed passed this table in both zones when read with Mozilla's ical.js parser (the icalendar.org validator was down). The Google and Outlook subscriptions were not run.

## On GitHub

| Workflow | When | What |
| --- | --- | --- |
| CI | Every pull request and every push to main | Lint, JS tests, PHP tests on WordPress 6.9 and latest with PHP 8.1 and 8.6, Plugin Check, browser tests on WordPress 6.9 and latest |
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

For the release steps (version, zip, GitHub release, WordPress.org SVN), see [release.md](release.md).
