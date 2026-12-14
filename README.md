# Datelark

A light, block-editor-first events calendar for WordPress. This is the starter code: the plugin scaffold, the event, venue and organizer post types, the event category taxonomy, the occurrences table for recurring events, and the **Event Calendar (Month)** and **Upcoming Events** blocks.

Licensed GPL-2.0-or-later. "Datelark", its name and logo are trademarks of the author and are not covered by the code license.

## What you need (Windows)

| Tool | Version | Get it |
|---|---|---|
| Node.js | 26 LTS (see `.nvmrc`) | https://nodejs.org (Windows installer), or `nvm-windows` |
| Docker Desktop | latest, with the **WSL 2 backend** turned on | https://www.docker.com/products/docker-desktop/ |
| Git for Windows | latest | https://git-scm.com/download/win |
| Composer (optional, for PHP linting) | latest | https://getcomposer.org/download/ |

The local site runs WordPress 7.2 (latest) on PHP 8.6 (latest) inside Docker, through `@wordpress/env`. You do **not** need PHP or MySQL installed on Windows itself.

Tip: keep the project in a short path without spaces, such as `C:\dev\datelark`. Use PowerShell or Windows Terminal for the commands below.

## First run

```powershell
cd C:\dev\datelark
npm install
npm run build
npm run env:start
```

The first `env:start` downloads the Docker images and takes a few minutes. Then open:

- Site: http://localhost:8888
- Dashboard: http://localhost:8888/wp-admin (user `admin`, password `password`)

Datelark and Query Monitor are already active. You'll find **Datelark** in the admin menu.

## Day to day

| Command | What it does |
|---|---|
| `npm start` | Rebuilds the blocks and editor script on every save. Refresh the editor to see changes. |
| `npm run build` | Production build into `build/` |
| `npm run lint:js` / `npm run lint:css` | Lint JavaScript and SCSS |
| `npm run format` | Format JavaScript |
| `npm run env:stop` | Stop the local site |
| `npm run env:clean` | Reset the local database |
| `npm run env:cli -- option get timezone_string` | Run any WP-CLI command (here: read the site time zone) |
| `npm run plugin-zip` | Build an installable `datelark.zip` |

PHP code changes need no build step: just reload the page.

## Try it

1. Go to **Datelark > Add New Event**. Set the dates in the **Event details** panel in the sidebar and publish.
2. Create a page and add the **Upcoming Events** and **Event Calendar (Month)** blocks.
3. Check the data: `npm run env:cli -- db query "SELECT * FROM wp_datelark_occurrences"`
4. The REST endpoint: http://localhost:8888/wp-json/datelark/v1/occurrences?start=2026-12-01&end=2027-01-01

## Optional: a test site with The Events Calendar

For the importer work (week 8), create `.wp-env.override.json` (it is git-ignored) so the old plugin is installed next to Datelark:

```json
{
	"plugins": [
		".",
		"https://downloads.wordpress.org/plugin/query-monitor.latest-stable.zip",
		"https://downloads.wordpress.org/plugin/the-events-calendar.latest-stable.zip"
	]
}
```

Then run `npm run env:start` again.

## PHP coding standards (optional)

```powershell
composer install
composer run lint      # report
composer run lint:fix  # fix what can be fixed automatically
```

Or, without Composer on Windows: `npm run env:cli -- --env-cwd=wp-content/plugins/datelark composer install`, then the same with `composer run lint`.

## Alternative: LocalWP

If you'd rather not use Docker, install LocalWP (https://localwp.com), create a site with the newest PHP it offers, and copy or symlink this folder into the site's `app\public\wp-content\plugins\datelark`. Run `npm install` and `npm start` in the folder, then activate Datelark under Plugins.

## Troubleshooting

- **`wp-env` says Docker isn't running:** start Docker Desktop and wait until it says "Engine running".
- **Port 8888 is taken:** add `"port": 8890` to `.wp-env.override.json`.
- **Blocks or the sidebar don't appear:** run `npm run build`. The plugin skips anything that isn't built.
- **Line endings:** `.gitattributes` keeps files LF. If Git shows every file as changed, run `git config core.autocrlf false` and check out again.

## Project layout

```
datelark.php            Plugin header, autoloader, hooks
uninstall.php           Keeps data unless "remove data on uninstall" is on
includes/
  Plugin.php            Wires everything to WordPress hooks
  Installer.php         Occurrences table (dbDelta) and its schema version
  PostTypes.php         datelark_event, datelark_venue, datelark_organizer, datelark_event_cat
  Meta.php              Registered post meta (start, end, all-day, time zone, venue, rrule...)
  Occurrences.php       Rebuilds rows on save, cached range queries, daily cron
  Recurrence.php        Expands an event into dated rows (RRULE library plugs in, week 3)
  Rest.php              GET /wp-json/datelark/v1/occurrences
  Blocks.php            Block registration from the build manifest, helpers
  Editor.php            Loads the Event details sidebar on event screens
src/
  blocks/month-calendar Month grid block (block.json, edit.js, render.php, styles)
  blocks/upcoming-list  Upcoming events list block
  editor/event-sidebar  Event details panel in the editor sidebar
  shared/               Shared editor code
```

## How the data works

- Each event is a normal post. Its start and end are stored as **local wall time** plus an IANA time zone (such as `Africa/Casablanca`), never a fixed offset.
- Every dated occurrence is a row in `{prefix}datelark_occurrences`, with both local and UTC times. Calendars and lists read only this table, with one indexed range query.
- Rows are rebuilt whenever an event is saved, and removed when it is deleted.

## Versions

Checked 14 December 2026: WordPress 7.2, PHP 8.6, Node.js 26 LTS, @wordpress/scripts 37.3, @wordpress/env 12.3, WordPress Coding Standards 3.4.
