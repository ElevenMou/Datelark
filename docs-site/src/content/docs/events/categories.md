---
title: "Categories and colors"
description: "Group events into categories, give each one a calendar color, and show one category at a time."
sidebar:
  order: 13
---

Event categories group your events: *Concerts*, *Workshops*, *Kids*. They are separate from your blog's post categories.

## Create categories

**From the event editor:** in the sidebar's **Event** tab, open **Event Categories**, click **Add Event Category**, type a name and press Enter. Tick the categories the event belongs to.

**From the Categories screen:** go to **Datelark > Categories**, fill in **Name** (and optionally a **Parent** to make sub-categories), choose a **Calendar color** (below) and click **Add New Event Category**.

An event can be in several categories.

## Category colors

Each category can have a **Calendar color**. It is shown as a colored bar beside the category's events in the month calendar (and in the Week and Photo views of Pro), so visitors see at a glance which kind of event is which.

1. Go to **Datelark > Categories** and click **Edit** under a category (or set it when adding one).
2. Under **Calendar color**, untick **No color**, then pick a color.
3. Click **Update**.

![Editing a category, with a blue Calendar color chosen](../../../assets/screens/category-color.png)

Datelark checks that the color can be seen. If it is too pale on light backgrounds, or too dark on dark ones, you get a message like *This color is hard to see on light backgrounds (2.1:1, needs 3:1).* You can still save it, but a stronger color helps visitors with low vision.

The **Color** column in the categories list shows each category's color.

When an event is in several categories with colors, the first one is used.

To hide the colors on one calendar, turn off **Show category colors** in the block's settings.

## Show only some categories

Every Datelark calendar and list block has a **Categories** setting. Tick the categories it should show; leave all unticked to show every category. This lets you build a *Kids* page with only kids' events, for example.

## Category pages and feeds

Each category has:

- a public page at `yoursite.com/event-category/category-name/` with its upcoming events, and `…/past/` for past ones;
- its own calendar feed at `yoursite.com/event-category/category-name/feed/datelark-ics/` that visitors can subscribe to. See [Subscribe feeds](/docs/calendar-apps/subscribe-feeds/).

For events that belong together, such as the talks of one festival, use an [event series](/docs/events/event-series/) instead.

## Tags

Events can also have ordinary WordPress tags (**Datelark > Tags**), shared with your posts. Tags do not have colors or feeds; use categories for those.
