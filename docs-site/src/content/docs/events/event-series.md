---
title: "Event series"
description: "Group different events that belong together, such as a course or a festival, on a page of their own."
sidebar:
  order: 13.5
---

*New in Datelark 1.9.*

An event series is a named group of **different** events: the concerts of a festival, the evenings of a course, the talks of one season. The series has its own page with a description and all its dates, and each event links to it.

## Series, repeating events or categories?

| You have | Use |
| --- | --- |
| The same event again and again, such as yoga every Tuesday | One event that [repeats](/docs/events/repeating/) |
| Different events that belong together, such as *Jazz Week 2027* | An event series |
| A kind of event, such as *Concerts* or *Kids* | A [category](/docs/events/categories/) |

They work together. A series can hold repeating events, and its page then lists every date of them. An event can be in several series, and in categories too.

## Put events in a series

1. Open the event. In the sidebar's **Event** tab, open **Series**.
2. Type the name of the series and press Enter. A name you used before is suggested as you type.
3. Click **Save**.

To write a description or change the address of a series, go to **Datelark > Series** and click **Edit** under it. The description can have links, bold and italic text. **Slug** is the last part of the address.

In **All Events**, the **Event Series** column shows the series of each event. Click one to list only its events.

## The page of a series

Each series has a page at `yoursite.com/event-series/series-name/`. It shows the name, the description and the upcoming dates, soonest first. **Past events** leads to `…/past/`, with the latest first.

- **Block themes:** the page has every date of the series, 10 to a page, and a **Subscribe to calendar** menu for this series only. To change it, open the **Event series** template in **Appearance > Editor > Templates**. See [Block themes and classic themes](/docs/display/themes/).
- **Classic themes:** the page looks like your category pages. Each event shows once, with its next date.

A series without events has a page too, so you can announce it before the first event is ready.

On the page of an event, the row **Part of** names its series, with a link.

## Show a series on another page

In the [Upcoming Events block](/docs/display/upcoming-block/), open **Event series** and tick one or more. With a shortcode: `[datelark_events series="jazz-week"]`. See [Shortcodes](/docs/display/shortcodes/).

## Subscribe to a series

Visitors can follow one series in their calendar app. Its feed is at `yoursite.com/event-series/series-name/feed/datelark-ics/`. See [Subscribe feeds](/docs/calendar-apps/subscribe-feeds/).

## Series from The Events Calendar Pro

The importer copies the series pages of The Events Calendar Pro, with their events, and their old addresses lead to the new pages. See [What is copied](/docs/switching/overview/).
