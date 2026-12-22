---
title: "Troubleshooting"
description: "Fixes for the most common problems with Datelark."
sidebar:
  order: 1
---

## /events/ or event pages show "Page not found"

1. Go to **Settings > Permalinks** and click **Save Changes** (no need to change anything). This rebuilds WordPress's address rules.
2. Make sure permalinks are not set to *Plain*.
3. Check that no page uses the address `/events/`. If one does, see [Event pages and addresses](/Datelark/docs/display/addresses/#if-events-is-already-used).
4. Is The Events Calendar still active? While it is, it answers at `/events/`. See [Old addresses and redirects](/Datelark/docs/switching/redirects/).

## My event does not show in the calendar

Check, in order:

- Is the event **published**? Drafts, pending, private, scheduled and password-protected events are not shown. See [Drafts, private and protected events](/Datelark/docs/events/visibility/).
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
- Open the event and check its **Time zone** field. See [Time zones](/Datelark/docs/events/time-zones/).
- In a calendar app, times are shown in the app's own time zone. That is correct: a 7 pm Paris event shows at 1 pm in New York.

## Google Calendar does not show my changes

Google refreshes subscribed calendars on its own schedule, often every 12 to 24 hours. Nothing on your site can speed it up. See [Subscribe feeds](/Datelark/docs/calendar-apps/subscribe-feeds/#how-often-apps-update).

## The feed address shows "Page not found"

Rebuild permalinks (first fix on this page). Then open `yoursite.com/events/feed/datelark-ics/` again.

## A repeating event stopped having dates

For events that repeat forever, Datelark adds new dates once a day through WP-Cron. If your host disabled WP-Cron, ask them to run it with a real cron job. Saving the event also refreshes its dates.

## The calendar looks wrong in my theme

- Try the block's **Wide** alignment; a very narrow column turns the month grid into a list (that is on purpose for phones).
- Some themes add strong styles to tables or lists. Add a little CSS, see [Matching your design](/Datelark/docs/display/design/).
- Ask for help with your theme's name and a link to the page.

## The editor says "Datelark is missing its bundled files"

The plugin was not installed completely. Delete it and install it again from a fresh `datelark.zip`. Your events are kept.

## I cannot save an event

A red message in the Event details panel says what is wrong. See [When saving is blocked](/Datelark/docs/events/event-details-panel/#when-saving-is-blocked).

## Pro: "Datelark Pro needs the free Datelark plugin"

Install and activate the free Datelark plugin (1.1.0 or newer) first. Pro adds to it.

## Still stuck?

See [Getting support](/Datelark/docs/help/support/).
