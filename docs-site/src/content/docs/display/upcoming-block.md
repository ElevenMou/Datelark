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
| **Show featured image** | List layout only. | Off |
| **Show venue** | List layout only. | On |
| **Show excerpt** | List layout only. | On |
| **Only featured events** | Lists only events marked **Featured event**. Good for a highlights box. | Off |
| **Show "See all events" link** | A link to `/events/` under the list. | Off |
| **Show subscribe links** | A **Subscribe to calendar** menu under the list. | On |
| **Categories** | Tick to list only these categories. | All |

## Layouts

The **List** layout is the one in the picture at the top of this page.

**Compact** shows the date, time and title only:

![The Upcoming Events block in the Compact layout: the date, time and title of each event](../../../assets/screens/upcoming-compact.png)

**Summary** groups the events under date headings, one line each:

![The Upcoming Events block in the Summary layout: one line per event, grouped by date](../../../assets/screens/upcoming-summary.png)

## What it lists

- Every **date** of a repeating event is its own entry, so a weekly class appears each week.
- Events that already started but have not ended are still listed.
- Up to two years ahead.
- Cancelled events stay in the list, crossed out with a **Cancelled** label, so people know.

## Pages

Under the list, **Sooner events** and **Later events** links move through pages (up to 20 pages). They are plain links: they work everywhere, and each list on a page keeps its own page number.

## Ideas

| Goal | Set |
| --- | --- |
| Events page | List layout, 10 per page, featured image on, "See all events" on |
| Sidebar "Coming up" | Compact layout, 3 to 5 per page, subscribe links off |
| Home page highlights | Only featured events, Compact, 3 per page |
| A category page | Categories: tick one |
