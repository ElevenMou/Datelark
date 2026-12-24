---
title: "Troubleshooting"
description: "Fixes for the most common problems with Datelark."
sidebar:
  order: 1
---

## /events/ or event pages show "Page not found"

1. Go to **Settings > Permalinks** and click **Save Changes** (no need to change anything). This rebuilds WordPress's address rules.
2. Make sure permalinks are not set to *Plain*.
3. Is the missing page one of your own, such as `/events/hall-rental/`? Update Datelark: from version 1.5.2, your own pages under `/events/` open.
4. Is The Events Calendar still active? While it is, it answers at `/events/`. See [Old addresses and redirects](/docs/switching/redirects/).

## /events/ shows my page, or the events list, and I want the other one

A published page with the address `/events/` shows instead of Datelark's list. Change the page's address to get the list, or give your page that address to see the page. See [If /events/ is already used](/docs/display/addresses/#if-events-is-already-used). If nothing changes, clear your page cache.

## My event does not show in the calendar

Check, in order:

- Is the event **published**? Drafts, pending, private, scheduled and password-protected events are not shown. See [Drafts, private and protected events](/docs/events/visibility/).
- Is it in a **category** the block shows? Look at the block's **Categories** setting.
- Has it **ended**, and is **Show events that have ended** off?
- Is the calendar on the **right month**?
- With Pro, is a **filter** active? Click **Clear filters**.
- Clear your **page cache** (caching plugin, host, CDN).

## The venue does not show on the event page

The venue must be **published**. Go to **Datelark > Venues**, open the venue and publish it. Venues in Draft, Pending or the Trash are hidden.

If the name shows but not the address, open the venue and fill in its **Venue details** panel.

## Times are wrong

- Check **Settings > General > Timezone**. It should be a city (like *Europe/Paris*), not a UTC offset.
- Open the event and check its **Time zone** field. See [Time zones](/docs/events/time-zones/).
- In a calendar app, times are shown in the app's own time zone. That is correct: a 7 pm Paris event shows at 1 pm in New York.

## Google Calendar does not show my changes

Google refreshes subscribed calendars on its own schedule, often every 12 to 24 hours. Nothing on your site can speed it up. See [Subscribe feeds](/docs/calendar-apps/subscribe-feeds/#how-often-apps-update).

## The feed address shows "Page not found"

Rebuild permalinks (first fix on this page). Then open `yoursite.com/events/feed/datelark-ics/` again.

## A repeating event stopped having dates

For events that repeat forever, Datelark adds new dates once a day through WP-Cron. If your host disabled WP-Cron, ask them to run it with a real cron job. Saving the event also refreshes its dates.

## The calendar looks wrong in my theme

- Try the block's **Wide** alignment; in a narrow column the month grid shows dots instead of event names (that is on purpose for phones).
- Some themes add strong styles to tables or lists. Add a little CSS, see [Matching your design](/docs/display/design/).
- Ask for help with your theme's name and a link to the page.

## The editor says "Datelark is missing its bundled files"

The plugin was not installed completely. Delete it and install it again from a fresh `datelark.zip`. Your events are kept.

## I cannot save an event

A red message in the Event details panel says what is wrong. See [When saving is blocked](/docs/events/event-details-panel/#when-saving-is-blocked).

## Pro: "Datelark Pro needs the free Datelark plugin"

Install and activate the free Datelark plugin (1.1.0 or newer) first. Pro adds to it.

## Still stuck?

See [Getting support](/docs/help/support/).
