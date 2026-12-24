---
title: "Make an events page"
description: "The ready-made events list at /events/, the Events page pattern, and which to use."
sidebar:
  order: 3
---

There are two ways to give your site an events page. You can use both.

## The built-in list at /events/

As soon as Datelark is active, `yoursite.com/events/` lists your upcoming events, soonest first, with their date, venue and excerpt. At the top, a **Past events** link leads to `yoursite.com/events/past/`, which lists events whose dates have all ended, most recent first, with a link back.

Each event shows once in this list, even if it repeats; it shows with its next date. From 1.5, it also says how it repeats, such as *Every Tuesday*. Category pages do the same.

If you changed the *Events list* or *Event category* template yourself, your version stays as it is. To add the text, open the template, select the **Event Details** block and turn on **Show how it repeats**.

![The built-in events list at /events/, with each event's title, date and venue](../../../assets/screens/events-archive.png)

- **Block themes** use Datelark's *Events list* template. You can change it in **Appearance > Editor > Templates**. See [Block themes and classic themes](/docs/display/themes/).
- **Classic themes** use the theme's own archive layout, with the date added to each excerpt and the event details added above the content of each event page.

The number of events per page follows **Settings > Reading > Blog pages show at most**.

To add the list to your menu, go to **Appearance > Menus** (classic themes) or edit the Navigation block (block themes) and add a custom link to `/events/`.

## The Events page pattern

A pattern is a ready-made group of blocks. The **Events page** pattern holds a short introduction and an **Upcoming Events** block that shows 10 events with their featured images and a "See all events" link.

1. Go to **Pages > Add New Page**.
2. Open the block inserter (**+**), click the **Patterns** tab and pick the **Events** category, or search for *Events page*.
3. Click **Events page** to insert it.
4. Change the introduction text, then publish.

Unlike /events/, a page made this way shows **each date** of a repeating event (or, from 1.5, [each event once](/docs/display/upcoming-block/#repeating-events)), and you can add anything around it: a calendar, a map, a sign-up form.

## Which one to use

| You want | Use |
| --- | --- |
| A list that works with no set-up | `/events/` |
| An "Events" page you design yourself | A page with the Events page pattern, or the Event Calendar block |
| A month grid | A page with the [Event Calendar (Month)](/docs/display/calendar-block/) block |
| A small "Coming up" box in a sidebar or on the home page | The [Upcoming Events](/docs/display/upcoming-block/) block, Compact layout |

:::note
If you have a published page whose address is `/events/`, that page shows and not Datelark's list (from version 1.5.2). That is fine if your page holds a Datelark block. See [Event pages and addresses](/docs/display/addresses/).
:::
