---
title: "WP-CLI commands"
description: "Datelark's command line tools for importing events."
sidebar:
  order: 3
---

[WP-CLI](https://wp-cli.org/) is WordPress's command line. Many hosts offer it over SSH. Datelark adds three commands.

## wp datelark tec-report

Describes the shape of your data in The Events Calendar: counts, versions, time zone names and repeat-rule shapes. **Read-only**: nothing is changed. It never prints titles, addresses, people, content or dates, so the output is safe to share when asking for help.

```bash
wp datelark tec-report
```

## wp datelark import-tec

Copies events, venues, organizers, categories and event series from The Events Calendar, like the importer screen, without time limits. The old data is only read. Running it again updates untouched copies, adds new events and keeps copies you edited. For each repeating series it says whether the repeat rule was kept, and at the end how many events had search titles and descriptions from Yoast SEO or Rank Math.

```bash
wp datelark import-tec [--dry-run] [--undo] [--also-edited]
```

| Option | What it does |
| --- | --- |
| `--dry-run` | Shows what would be copied, without writing anything |
| `--undo` | Deletes the copies made by the importer |
| `--also-edited` | With `--undo`, also deletes copies edited since the import |

Examples:

```bash
wp datelark import-tec --dry-run
wp datelark import-tec
wp datelark import-tec --undo
```

## wp datelark import-file

*From 1.4.* Adds events from a CSV file or a calendar file (`.ics`), like **Datelark > Import > From a file**. See [Import events from a CSV file](/docs/events/import-csv/) for the columns and rules, and [Import events from a calendar file](/docs/events/import-ics/).

```bash
wp datelark import-file <file> [--dry-run] [--status=<status>] [--include-past] [--date-order=<order>] [--map=<map>]
wp datelark import-file --undo=<run> [--also-edited]
```

| Option | What it does |
| --- | --- |
| `--dry-run` | Lists every event and refused row, without adding any event |
| `--status` | `publish` (default) or `draft`, for new events. Rows marked private are always drafts |
| `--include-past` | Also adds events that are over |
| `--date-order` | `dmy` when the day comes first in dates such as 03/04/2027, `mdy` when the month does. Without it, the command stops and says so if the file does not make it clear. CSV files only |
| `--map` | Columns to use instead of the matched ones: `field=Column name`, with semicolons between them. CSV files only |
| `--undo` | Removes what one import added. Each import prints its run at the end |
| `--also-edited` | With `--undo`, also removes events edited or commented on since |

The fields for `--map` are `title`, `start_date`, `start_time`, `end_date`, `end_time`, `all_day`, `timezone`, `description`, `excerpt`, `venue`, `venue_address`, `venue_city`, `venue_region`, `venue_postcode`, `venue_country`, `organizers`, `categories`, `tags`, `cost`, `currency`, `currency_position`, `url` (website), `online_url`, `status`, `status_reason`, `featured`, `hidden`, `rrule` (repeat rule), `private` and `id`.

Examples:

```bash
wp datelark import-file events.csv --dry-run
wp datelark import-file events.csv --status=draft --date-order=dmy
wp datelark import-file events.csv --map="title=Name of show;start_date=Day"
wp datelark import-file calendar.ics --dry-run
wp datelark import-file --undo=file-20270304190000-ab12cd
```

## wp ability run datelark/…

*From 1.11.* WP-CLI's own `wp ability` command can run the abilities Datelark offers to AI agents. They do the same import in short steps and answer in JSON. See [Switch with an AI agent](/docs/switching/ai-agent/).

```bash
wp ability list --category=datelark
wp ability run datelark/check-old-calendar --user=<admin>
```

## Useful WordPress commands

```bash
# Rebuild address rules (fixes "Page not found" on /events/)
wp rewrite flush

# Remove all Datelark data when the plugin is deleted (use with care)
wp option update datelark_remove_data_on_uninstall 1

# Run the daily job that adds dates to endless repeating events
wp cron event run datelark_extend_occurrences
```
