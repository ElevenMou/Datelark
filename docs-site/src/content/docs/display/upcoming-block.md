---
title: "Upcoming Events block"
description: "A list of the next events, with layouts for full pages, sidebars and highlight boxes."
sidebar:
  order: 3
---

The **Upcoming Events** block lists your next events, soonest first, with pages of more events. Use it on an events page, the home page, or a sidebar.

![The Upcoming Events block with featured images, dates, venues and the Subscribe menu](../../../assets/screens/screenshot-2.png)

## Add the block

Click **+**, search for *upcoming*, and pick **Upcoming Events** (in the **Datelark** group). The [Events page pattern](/docs/display/patterns/) already contains one.

![The Upcoming Events block selected in the editor, with its List settings in the sidebar](../../../assets/screens/upcoming-settings.png)

## Settings

Under **List settings** in the block sidebar:

| Setting | What it does | Default |
| --- | --- | --- |
| **Events per page** | How many dates to list (1 to 50). More are reached with page links. | 5 |
| **Layout** | **List**: full entries. **Compact**: date, time and title only, for sidebars. **Summary**: one line per event, grouped under date headings. | List |
| **Show featured image** | List layout only. The whole picture shows, whatever its shape (from 1.7). | Off |
| **Show venue** | List layout only. | On |
| **Show excerpt** | List layout only. The excerpt you typed, or the first 30 words of the description when there is none (from 1.5.2). | On |
| **Show day numbers and month headings** (from 1.6) | List layout only. See [Day numbers and month headings](#day-numbers-and-month-headings). | Off |
| **Only featured events** | Lists only events marked **Featured event**. Good for a highlights box. | Off |
| **Show repeating events once** (from 1.5) | Lists only the next date of an event that repeats. See [Repeating events](#repeating-events). | Off |
| **Show "See all events" link** | A link to `/events/` under the list. | Off |
| **Show search box** | A search field above the list (from version 1.3). See [Search box](#search-box). | On for new blocks, off for blocks added before 1.3 |
| **Show subscribe links** | A **Subscribe to calendar** menu under the list. | On |
| **Categories** | Tick to list only these categories. | All |
| **Event series** (from 1.9) | Tick to list only events in these [series](/docs/events/event-series/). | All |
| **On the page of a series, venue or organizer, list its events** (from 1.9; venues and organizers from 1.10) | For the *Event series*, *Venue* and *Organizer* templates: the list follows the page it is on. No effect anywhere else. | Off |

## Layouts

The **List** layout is the one in the picture at the top of this page.

**Compact** shows the date, time and title only:

![The Upcoming Events block in the Compact layout: the date, time and title of each event](../../../assets/screens/upcoming-compact.png)

**Summary** groups the events under date headings, one line each:

![The Upcoming Events block in the Summary layout: one line per event, grouped by date](../../../assets/screens/upcoming-summary.png)

## Day numbers and month headings

*New in Datelark 1.6.*

Turn on **Show day numbers and month headings** and the **List** layout looks more like a wall calendar. The events are grouped under a heading for each month, such as *January 2027*, and each event has its weekday and day number beside it, such as *Mon 28*. The full date stays in the entry.

![The Upcoming Events block with day numbers: events under the headings January 2027 and February 2027, each with its weekday and day number on the left](../../../assets/screens/upcoming-day-numbers.png)

An event that is already under way shows today's day and goes under the current month.

## What it lists

- Every **date** of a repeating event is its own entry, so a weekly class appears each week. To list it once, see [Repeating events](#repeating-events).
- Events that already started but have not ended are still listed.
- Up to two years ahead.
- An event over several days shows its first and last day, each with its time (from version 1.4.1), for example *5 June 2027, 18:00 to 7 June 2027, 12:00*.
- An event in another [time zone](/docs/events/time-zones/) than your site shows the zone after its time.
- Cancelled events stay in the list, crossed out with a **Cancelled** label, so people know. Postponed, moved online and sold out events are labelled too.
- Events protected by a password are left out.

## Repeating events

*New in Datelark 1.5.*

With many weekly classes, a list of every date fills up fast. Turn on **Show repeating events once** and each event appears once, with its next date.

In the **List** and **Compact** layouts, the entry also says how the event repeats, in the same words as its page, such as *Every Tuesday until 30 June 2027*. An event with extra dates but no repeat rule says **More dates**. The **Summary** layout stays one short line per event.

- A date you [edited on its own](/docs/events/edit-one-date/) keeps its own entry, because it differs from the others.
- After [Change this and later dates](/docs/events/change-later-dates/), the two events each have their own entry.
- A date stays in the list until the end of the hour in which it ends. Then the event moves to its next date.
- Page links and the number of search results count events, not dates.

## Search box

With **Show search box** on, visitors can search events by title, description, venue name or city. Results change without reloading the page; without JavaScript, the **Search** button loads the page with the results. The search is part of the page address, so it can be shared, and searched addresses are kept out of search engines.

The list says how many upcoming events match, and a new search starts on the first page. **Clear search** shows everything again.

Everything on the page with a search box follows the same search. A list or calendar with its search box off always shows all its events.

## Pages

Under the list, **Sooner events** and **Later events** links move through pages (up to 20 pages). They are plain links: they work everywhere, and each list on a page keeps its own page number.

## Ideas

| Goal | Set |
| --- | --- |
| Events page | List layout, 10 per page, featured image on, "See all events" on |
| A long list over several months | Show day numbers and month headings |
| Weekly classes and courses | Show repeating events once |
| Sidebar "Coming up" | Compact layout, 3 to 5 per page, search box and subscribe links off |
| Home page highlights | Only featured events, Compact, 3 per page |
| A category page | Categories: tick one |
| A course or festival | Event series: tick one |
