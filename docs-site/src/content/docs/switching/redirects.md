---
title: "Old addresses and redirects"
description: "What happens to links to your old event pages, and the moment /events/ switches to Datelark."
sidebar:
  order: 3
---

Links to your old event pages are everywhere: in Google, newsletters, social posts. Datelark keeps them working.

## While both plugins are active

The Events Calendar keeps serving its own pages, **including the events list at `/events/`**, because both plugins use that address and the old one answers first. Your visitors see no change yet. Datelark's event pages already work at their own addresses, so you can check them.

## Once you deactivate The Events Calendar

- `/events/` shows Datelark's events list.
- Old addresses are sent, with a permanent redirect (301), to the matching new page:

| Old address | Goes to |
| --- | --- |
| `/event/summer-fair/` | The copied event |
| `/event/yoga/2027-03-14/` | That date of the copied series, or its own page if you used [Edit only this date](/docs/events/edit-one-date/) |
| `/event/yoga/all/` | The copied event |
| `/events/category/music/` | The Datelark category page |
| `/events/tag/outdoor/` | The tag page |
| `/events/list/`, `/events/month/`, `/events/today/`… | The events list |
| `/venue/…/`, `/organizer/…/` | The events list |

If your old plugin used other words in its addresses (set in its settings), Datelark reads them and redirects those too.

A permanent redirect tells Google to move its listing to the new page, so you keep your search ranking.

## Turning redirects off

On the importer's report, untick **Send old event addresses to the new pages (permanent redirects)**. Undoing the import also turns them off, since the pages they point to are gone.

Redirects only step in for addresses that would otherwise be "Page not found", so they never hide a real page of your site.

## Old calendar blocks and shortcodes

Pages that showed The Events Calendar's views with its blocks or shortcodes (for example `[tribe_events]`) show nothing once the old plugin is off. The importer lists these pages under **Pages that still show the old calendar**. Edit each one and replace the old block or shortcode with Datelark's [Event Calendar](/docs/display/calendar-block/) or [Upcoming Events](/docs/display/upcoming-block/) block.
