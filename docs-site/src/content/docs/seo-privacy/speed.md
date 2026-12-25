---
title: "Speed"
description: "Why Datelark stays light, and how to keep your calendar fast."
sidebar:
  order: 3
---

Datelark is built to be light:

- **Dates in their own table.** Every date of every event is stored as one row in a small table, so a calendar month is one quick lookup, even with thousands of repeating dates.
- **Ready-made months.** A rendered month is kept and reused until an event, venue, category or series changes.
- **Tiny scripts.** The calendar's script is about 2.2 KB and only loads on pages with a calendar. Lists need no script at all. The search box, where you turn it on, adds about 1.2 KB. The venue map (from 1.5) loads only when a visitor asks for it.
- **No outside files.** No fonts, icons or libraries from other servers.
- **Styles only where used.** Each block loads its small stylesheet only on pages that show it.

## Tips

- **Page caching** (from your host or a caching plugin) works well with Datelark. After you change an event, the plugin's own stored months are refreshed at once; your page cache follows its own timing, so clear it if a change does not show.
- **Object caching** (Redis, Memcached), if your host offers it, makes Datelark's queries even faster. Nothing to set up.
- **WP-Cron** must run: Datelark uses it once a day to add new dates to events that repeat forever. Most sites need nothing. If your host turned WP-Cron off, make sure a real cron job calls it.
- **Big imports** are faster from the command line: `wp datelark import-tec`.
