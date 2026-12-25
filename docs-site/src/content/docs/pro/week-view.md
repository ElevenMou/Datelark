---
title: "Week view"
description: "The Event Calendar (Week) block and the Week view in the calendar switch."
sidebar:
  order: 3
---

The week view shows seven days side by side. Events sit at their hour, or one below the other in a list. On phones it is always a day-by-day list.

![A week by the hour: hours down the side, seven days across, all-day events in rows at the top and two overlapping events side by side](../../../assets/screens/week-hours.png)

## Two ways to use it

**As its own block.** Add the **Event Calendar (Week)** block (search *week* in the inserter). It shows the current week with **previous week** and **next week** buttons.

**In the Event Calendar switch.** With Pro active, every [Event Calendar (Month)](/docs/display/calendar-block/) block gets **Week** and **Photo** buttons in its view switch, next to Month, List, Day and Summary. The Week view opens on the current week. To choose how it looks there, select the Event Calendar block and open **Week and Photo views** in its settings (from Pro 1.2).

## Settings of the Week block

Under **Calendar settings**:

| Setting | What it does | Default |
| --- | --- | --- |
| **Layout** (from Pro 1.2) | **By the hour** or **List** | By the hour for new blocks, List for older ones |
| **Week starts on** | Site setting, Sunday, Monday or Saturday | Site setting |
| **Show events that have ended** | Off hides events that are over | On |
| **Show category colors** | Colored bars from category colors | On |
| **Show subscribe links** (from Pro 1.2) | A menu to follow the calendar, see [below](#subscribe-links) | On for new blocks, off for older ones |
| **Categories** | Show only these categories | All |

In the Event Calendar switch the week is a list until you change **Week** under **Week and Photo views**.

## By the hour

New in Pro 1.2.

- The day runs from 8:00 to 18:00, and longer when an event starts earlier or ends later.
- All-day events and events over several days are in rows at the top.
- Up to three events at the same time sit side by side. When there are more, a link such as **+2 more** opens that day: in the calendar's Day view if it has one, or else in the same week as a list.
- An event that goes on past midnight ends at the bottom of its day and continues at the top of the next. That week shows all 24 hours.
- A short event gets a box tall enough to tap. If its name does not fit, point at it to read it all.
- A week with no events shows the days without hours.
- Phones show the list of days, which screen readers get at every size.

Your site's **Time Format** (**Settings > General**) decides between a 12-hour and a 24-hour clock.

## Subscribe links

New in Pro 1.2.

With **Show subscribe links** on, a **Subscribe to calendar** menu sits below the week: Google Calendar, Apple Calendar, Outlook and the [feed address](/docs/calendar-apps/subscribe-feeds/). With one category chosen under **Categories**, the links follow that category. Otherwise they follow all your events.

Blocks you add have it on. Blocks you added before Pro 1.2 have it off until you turn it on. In the Event Calendar switch, that block's own **Show subscribe links** setting decides, so there is only ever one menu.

## What it shows

- Each day with its date (short day names when columns are narrow).
- Each event with its start and end time, or **All day**.
- Events over several days on each of their days, marked **From …** on the first and **Until …** on the last.
- Cancelled events crossed out. An event that is cancelled, postponed, moved online or sold out has its [status](/docs/events/status/) as a label (from Pro 1.0.3).
- An event in another [time zone](/docs/events/time-zones/) than your site shows the zone after its time (from Pro 1.0.3, with Datelark 1.4.1 or newer).
- *No events this week.* when the week is empty.

Every week has its own address, so the view works without JavaScript and links can be shared. With JavaScript, weeks change without reloading the page. Week addresses are kept out of search engines, since they repeat the same events.
