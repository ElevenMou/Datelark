---
title: "Week view"
description: "The Event Calendar (Week) block and the Week view in the calendar switch."
sidebar:
  order: 3
---

The week view shows seven days side by side, each with its events and their times. On phones it becomes a day-by-day list.

## Two ways to use it

**As its own block.** Add the **Event Calendar (Week)** block (search *week* in the inserter). It shows the current week with **previous week** and **next week** buttons.

**In the Event Calendar switch.** With Pro active, every [Event Calendar (Month)](/docs/display/calendar-block/) block gets **Week** and **Photo** buttons in its view switch, next to Month, List, Day and Summary. The Week view opens on the current week.

## Settings of the Week block

Under **Calendar settings**:

| Setting | What it does | Default |
| --- | --- | --- |
| **Week starts on** | Site setting, Sunday, Monday or Saturday | Site setting |
| **Show events that have ended** | Off hides events that are over | On |
| **Show category colors** | Colored bars from category colors | On |
| **Categories** | Show only these categories | All |

## What it shows

- Each day with its date (short day names when columns are narrow).
- Each event with its start and end time, or **All day**.
- Events over several days on each of their days, marked **From …** on the first and **Until …** on the last.
- Cancelled events crossed out. An event that is cancelled, postponed, moved online or sold out has its [status](/docs/events/status/) as a label (from Pro 1.0.3).
- An event in another [time zone](/docs/events/time-zones/) than your site shows the zone after its time (from Pro 1.0.3, with Datelark 1.4.1 or newer).
- *No events this week.* when the week is empty.

Every week has its own address, so the view works without JavaScript and links can be shared. With JavaScript, weeks change without reloading the page. Week addresses are kept out of search engines, since they repeat the same events.
