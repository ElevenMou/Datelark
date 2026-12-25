---
title: "Event pages and addresses"
description: "Every web address Datelark adds, one page per date, and what to do if an address is taken."
sidebar:
  order: 7
---

## The addresses

| Address | Shows |
| --- | --- |
| `/events/` | Upcoming events, soonest first |
| `/events/past/` | Events whose dates have all ended, most recent first |
| `/events/event-name/` | An event's page. For a repeating event: its next date |
| `/events/event-name/2027-03-14/` | One date of a repeating event |
| `/events/event-name/2027-03-14/13-30/` | A later time on that date, when the event starts more than once that day (from 1.8.1) |
| `/event-category/category-name/` | Upcoming events of one category |
| `/event-category/category-name/past/` | Past events of that category |
| `/event-series/series-name/` | One [event series](/docs/events/event-series/): its description and upcoming dates (from 1.9) |
| `/event-series/series-name/past/` | Past dates of that series |
| `/venue/venue-name/`, `/organizer/organizer-name/` | A [venue](/docs/events/venues/#the-venues-page) or [organizer](/docs/events/organizers/#the-organizers-page) with its upcoming events (from 1.10) |
| `/venue/venue-name/past/`, `/organizer/organizer-name/past/` | Its past events |
| `/events/feed/datelark-ics/` | Subscribe feed of all events |
| `/event-category/category-name/feed/datelark-ics/` | Subscribe feed of one category |
| `/event-series/series-name/feed/datelark-ics/` | Subscribe feed of one series |

These need **pretty permalinks**: in **Settings > Permalinks**, any choice except *Plain*.

## One page per date

Every date of a repeating event has its own address, such as `/events/yoga/2027-03-14/`. That page shows that date's details, its own "Add to calendar" buttons, and tells Google about that date. Calendars and lists link each date to its own page.

The main address, `/events/yoga/`, shows the next date and the list of next dates.

When an event starts more than once on a day, each time has its own page from version 1.8.1. The first time keeps the address of the day. The later ones add their time, such as `/events/yoga/2027-03-14/13-30/`. The pages link to each other under **Other times that day**. A link with a time keeps opening that time, also when you remove an earlier one.

- If a date is [edited on its own](/docs/events/edit-one-date/), its address sends visitors to the edited copy.
- If a repeating event was [changed from a date on](/docs/events/change-later-dates/), the addresses of the later dates send visitors to the event that took over.
- Both redirects are temporary (302), because you can undo either change.
- Dates far in the past or far ahead, outside the dates Datelark keeps ready, send visitors to the main page.
- A [skipped](/docs/events/skip-and-extra-dates/) date, or a date or time that never existed, answers "Page not found".
- An event that does not repeat ignores the date part and sends visitors to its main address.

## Changing an event's address

The last part of the address comes from the event's title when you first publish. To change it, open the event, click its address in the **Summary** panel (**Link**) and edit the slug. WordPress sends the old address to the new one.

## If /events/ is already used

If your site has a published page with the address `/events/`, that page shows instead of Datelark's list (from version 1.5.2; before, the list took its place). Two options:

- Keep your page and add an [Upcoming Events](/docs/display/upcoming-block/) or [Event Calendar](/docs/display/calendar-block/) block to it. Event pages still live under `/events/event-name/`.
- Or change your page's slug (for example to `/whats-on/`) so Datelark's list shows at `/events/`.

The rest of the addresses in the table above stay as they are, `/events/past/` included.

Pages **under** your page work too, such as `/events/hall-rental/`. If a published event has the same name as such a page, the event shows, so choose another address for the page.

If your `/events/` page is the site's **front page**, WordPress shows it at the site's main address, and `/events/` shows Datelark's list.

A page of yours at an address such as `/event-series/jazz-week/` keeps it too. A series with the same slug then shows your page, so change the slug of one of them. The same goes for venues and organizers: a page of yours at `/venue/town-hall/`, or one at `/venue/` itself, stays as it is.

While The Events Calendar is active, `/venue/…/` and `/organizer/…/` show its own pages. Datelark's take over once it is off.

## Translated addresses

The words `events`, `event-category`, `event-series`, `venue`, `organizer` and `past` are translated with the plugin. A French site, for example, can use its own words once the French translation includes them. Change the site language before you share links widely.

## After moving from The Events Calendar

Old addresses from The Events Calendar keep working: see [Old addresses and redirects](/docs/switching/redirects/).

## Pages show "Page not found"

Go to **Settings > Permalinks** and click **Save Changes** without changing anything. This rebuilds WordPress's address rules. See also [Troubleshooting](/docs/help/troubleshooting/).
