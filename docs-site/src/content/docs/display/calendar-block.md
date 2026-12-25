---
title: "Event Calendar block"
description: "Add a month calendar to any page, and every setting of the Event Calendar (Month) block."
sidebar:
  order: 1
---

The **Event Calendar (Month)** block shows your events in a month grid, with List, Day and Summary views that visitors switch between.

![The Event Calendar (Month) block on a site: a month grid with events in colored categories](../../../assets/screens/screenshot-1.png)

## Add the block

1. Edit a page (or a template in the Site Editor).
2. Click **+** to open the block inserter and search for *calendar*.
3. Pick **Event Calendar (Month)**. It is in the **Datelark** group.

The editor shows a live preview with your real events.

![A page in the editor with the Event Calendar block selected and its Calendar settings in the sidebar](../../../assets/screens/calendar-settings.png)

## Settings

Select the block and open the **Block** tab of the sidebar. Under **Calendar settings**:

| Setting | What it does | Default |
| --- | --- | --- |
| **Views to show** | Tick the views visitors can switch between: **Month**, **List**, **Day**, **Summary**. With only one ticked, no switch is shown. | All four |
| **Layout** | **Open**, with photos and short texts in the list, or **Compact** (from version 1.12). See [Layout](#layout). | Open for new blocks, compact for blocks added before 1.12 |
| **Default view** | The view visitors see first. | Month |
| **List shows** | What the List view lists (from version 1.8): **The next events**, across months, or **One month** at a time. See [The List view](#the-list-view). | The next events for new blocks, one month for blocks added before 1.8 |
| **Events per list page** | How many events a page of the list has, 1 to 50, when it shows the next events. | 10 |
| **Week starts on** | **Site setting** (from **Settings > General**), **Sunday**, **Monday** or **Saturday**. | Site setting |
| **Events shown per day** | How many events fit in a day square before a **+2 more** link (1 to 10). | 3 |
| **Show events that have ended** | Off hides events that are over, so the current month only shows what is still to come. | On |
| **Show category colors** | Colored bars from your [category colors](/docs/events/categories/). | On |
| **Show search box** | A search field above the calendar (from version 1.3). See [Search box](#search-box). | On for new blocks, off for blocks added before 1.3 |
| **Show date field** | A **Go to date** field above the calendar (from version 1.5). See [Go to date](#go-to-date). | On for new blocks, off for blocks added before 1.5 |
| **Show subscribe links** | A **Subscribe to calendar** menu under the calendar. See [Subscribe feeds](/docs/calendar-apps/subscribe-feeds/). | On |
| **Categories** | Tick categories to show only their events. None ticked shows all. | All |

You can also use the usual block options: alignment (wide or full width), colors, typography and spacing in the **Styles** tab, where your theme supports them.

## Layout

From version 1.12, the calendar has two layouts:

- **Open** has the search and the views in one bar. Under it are the arrows, a **Today** button and the title, with **Go to date** at the other end. In the List view, each month has a heading, the date has a column of its own, and each event has its photo, the address of its venue, and its excerpt or the first 45 words of its description. On phones, the photo is above the text.
- **Compact** has the title between the arrows, the views and search in rows below it, and a List view without photos or texts.

Calendars you added before 1.12 stay compact until you change this. Both layouts use the fonts and colors of your theme. The photo is the event's featured image. An event without one shows its text over the full width. A calendar with a start date has no **Today** button.

## The List view

From version 1.8, **List shows** has two choices:

- **The next events** lists what is coming up, 10 events to a page, however many months that covers. The arrows go to later events and back to sooner ones, up to 20 pages. An event over several days is listed once. One that is already under way is listed under today.
- **One month** lists the month that the Month view shows. Near the end of a month it can be almost empty.

Calendars you added before 1.8 keep showing one month until you change the setting.

## Search box

With **Show search box** on, visitors can search events by title, description, venue name or city. Results change without reloading the page; without JavaScript, the **Search** button loads the page with the results. The search is part of the page address, so it can be shared, and searched addresses are kept out of search engines.

The search looks in the month or day being shown. In a List view that shows the next events, it looks through all upcoming events. When nothing matches, the calendar says so and links to the next match, if there is one. **Clear search** shows everything again.

Everything on the page with a search box follows the same search. A calendar or list with its search box off always shows all its events.

## Go to date

From version 1.5. With **Show date field** on, visitors pick or type a date and click **Go** (or press **Enter**). The Month and Summary views open that date's month, and the Day view opens the day itself. The List view starts on that day when it shows the next events, and opens that date's month otherwise. The view and the search stay as they are.

Only dates between the first and the last month with events can be chosen. The field is empty again after each jump, so it never shows another date than the calendar. How the date is written, and the date picker itself, come from the visitor's browser and its language.

## Several calendars on one page

You can place several calendars on one page, for example one per category. Each one moves through months on its own.

## What visitors can do

- Go to the previous or next month, or to sooner and later events in the List view, with the arrows. The page does not reload, and each month and page has its own address, so the Back button and shared links work.
- Switch view with the **Month / List / Day / Summary** buttons.
- Click a day number to open that day in the Day view (when Day is one of the views). Without the Day view, it opens that day in the list.
- Click **+2 more** on a busy day to see all its events.
- Search events, when the search box is on.
- Go straight to a date, when the date field is on.
- Click an event to open its page.

Everything also works without JavaScript and with the keyboard alone. See [Calendar views](/docs/display/calendar-views/).

## On phones

When the calendar is narrower than about 600 pixels, the Month view becomes a small grid with a dot under each day that has events. The events of one day are listed below it. Tap another day to see its events there, without loading a page.

The calendar opens on today, or on the next day with events in that month. In a month that is over, it opens on the first day with events. The faded days at the edges of the grid work too.

The other views are already made for small screens. To give visitors a plain list, offer the **List** view, or choose it as the first view.

*From Datelark 1.7. Before, the Month view was a long list on phones. If you added your own CSS for that list, look at your calendar on a phone after the update.*

![The month calendar on a phone: a small grid with dots, and the chosen day's events below it](../../../assets/screens/screenshot-5.png)

## Speed

Each month is built once and kept ready, so the calendar stays fast. The stored copy is refreshed automatically whenever you change an event, venue or category. Searches are never stored. The script that changes months is about 2.2 KB, and the search box adds about 1.2 KB.
