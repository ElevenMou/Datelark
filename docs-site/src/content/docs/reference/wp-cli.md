---
title: "WP-CLI commands"
description: "Datelark's command line tools for importing from The Events Calendar."
sidebar:
  order: 3
---

[WP-CLI](https://wp-cli.org/) is WordPress's command line. Many hosts offer it over SSH. Datelark adds two commands.

## wp datelark tec-report

Describes the shape of your data in The Events Calendar: counts, versions, time zone names and repeat-rule shapes. **Read-only**: nothing is changed. It never prints titles, addresses, people, content or dates, so the output is safe to share when asking for help.

```bash
wp datelark tec-report
```

## wp datelark import-tec

Copies events, venues, organizers and categories from The Events Calendar, like the importer screen, without time limits. The old data is only read. Running it again updates untouched copies, adds new events and keeps copies you edited. For each repeating series it says whether the repeat rule was kept, and at the end how many events had search titles and descriptions from Yoast SEO or Rank Math.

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

## Useful WordPress commands

```bash
# Rebuild address rules (fixes "Page not found" on /events/)
wp rewrite flush

# Remove all Datelark data when the plugin is deleted (use with care)
wp option update datelark_remove_data_on_uninstall 1

# Run the daily job that adds dates to endless repeating events
wp cron event run datelark_extend_occurrences
```
