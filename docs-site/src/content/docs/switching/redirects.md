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
| `/event/yoga/2027-03-14/2/` | The second time on that date, when the event starts more than once that day (from 1.8.1; before, the first time) |
| `/event/yoga/all/` | The copied event |
| `/events/category/music/`, also with `list/`, `month/` or a date after it | The Datelark category page |
| `/events/tag/outdoor/` | The tag page |
| `/series/summer-season/` | The copied [event series](/docs/events/event-series/) (from 1.9). Before, or when the series was not copied: its first event |
| `/events/list/`, `/events/month/`, `/events/today/`… | The events list |
| The old calendar's own address, such as `/events2/` (from 1.8) | The events list, see [below](#the-old-calendars-own-address) |
| `/venue/town-hall/`, `/organizer/book-club/` (from 1.10) | The copied [venue](/docs/events/venues/#the-venues-page) or [organizer](/docs/events/organizers/#the-organizers-page), also after you rename it. Without a copy, and before 1.10: the events list |

If your old plugin used other words in its addresses (set in its settings), Datelark reads them and redirects those too.

A permanent redirect tells Google to move its listing to the new page, so you keep your search ranking. Only a date you [edited on its own](/docs/events/edit-one-date/) or [changed with the later dates](/docs/events/change-later-dates/) gets a temporary redirect (302), because you can undo that change.

## The old calendar's own address

Some sites changed the address of the old calendar, for example to `/calendar/` or `/events2/`. From version 1.8, Datelark sends that address to its events list. This redirect is temporary (302), so you can put a page there at any time.

To show a calendar at the old address instead of the list:

1. Open the importer's report and find **Your old calendar address**.
2. Click **Create the calendar page**. Datelark makes a draft page with that address and an Event Calendar block in it. From version 1.12, the calendar has the [open layout](/docs/display/calendar-block/#layout), is wide if your theme allows it, and opens in the same view as your old one: Month, Day or List.
3. Open the draft with the **Edit the page** link, change what you like, and publish it.

Your page shows once The Events Calendar is off. A page you already have at that address is left as it is.

## Old subscribe links

Visitors may have subscribed to your calendar with The Events Calendar. Their app keeps asking for the old address, which ends in `?ical=1` or `?outlook-ical=1`. From version 1.4.1, Datelark sends those to its own calendar files, so the subscriptions go on by themselves:

| Old address | Goes to |
| --- | --- |
| `/events/?ical=1`, `/events/list/?ical=1`, `/events/month/?ical=1`… | The [feed](/docs/calendar-apps/subscribe-feeds/) of all events |
| `/events/category/music/?ical=1` | The feed of that category |
| `/event/summer-fair/?ical=1` | The .ics file of that event |
| `/event/yoga/2027-03-14/?ical=1` | The .ics file of that date |
| `/event/yoga/2027-03-14/2/?ical=1` | The .ics file of the second time on that date (from 1.8.1) |

An app may show the events as new ones the first time, because the calendar file now comes from another plugin.

There is no feed for one tag, venue, organizer or search, nor for a category that no longer exists. Datelark never sends those to the feed of all events, which would fill someone's calendar with events they did not ask for.

## Turning redirects off

On the importer's report, untick **Send old event addresses to the new pages (permanent redirects)**. Undoing the import also turns them off, since the pages they point to are gone.

Redirects of pages only step in for addresses that would otherwise be "Page not found", so they never hide a real page of your site. Old subscribe links are redirected only while The Events Calendar is off.

## Old calendar blocks and shortcodes

Datelark answers two old shortcodes (from 1.3), so most pages with them keep working:

- `[tribe_events]` shows Datelark's calendar or upcoming events list.
- `[tribe_events_list]` shows the upcoming events list, in the Compact layout.

This starts once an import has finished **and** The Events Calendar is off. While the old plugin, or any other plugin, provides these shortcodes itself, Datelark leaves them alone. Undoing the import stops it.

| Old attribute | In Datelark |
| --- | --- |
| `view="month"`, `"day"`, `"summary"` | The calendar in that view |
| `view="list"`, `"week"`, `"map"`, `"photo"` | The upcoming events list (with images for `photo`) |
| no `view` | The old plugin's default view |
| `category` | The copied categories and those below them, also after you rename them |
| `featured="true"` | Only featured events |
| `keyword` | The same words |
| `date` | The calendar opens on that date; a list becomes the calendar's List view |
| `tribe-bar="false"` | No search box and no date field |
| `events_per_page`, `limit` | Events per page |
| `month_events_per_day` | Events shown per day |

These have no match: `exclude-category`, `tag`, `exclude-tag`, `venue`, `organizer`, `author`, `featured="false"`, `past` on a list, `filter-bar`, and `tax-operand="AND"` with several categories. The page then shows more events than before, so the importer lists it as needing a change, and logged-in editors see a note above the calendar. Visitors do not see the note.

**Pages that need a change.** The old plugin's blocks, and its other shortcodes such as `[tribe_this_week]`, `[tribe_mini_calendar]` or `[tribe_event_countdown]`, stop working once it is off. Edit the page and put in Datelark's [Event Calendar](/docs/display/calendar-block/) or [Upcoming Events](/docs/display/upcoming-block/) block, or a [Datelark shortcode](/docs/display/shortcodes/).

The importer checks pages and posts, not widgets, theme files or page builder templates.
