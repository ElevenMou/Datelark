---
title: "Block themes and classic themes"
description: "How event pages look in your theme, and how to change the event templates."
sidebar:
  order: 8
---

Datelark works with every theme. What changes is how you adjust the event pages.

## Block themes

Block themes, such as Twenty Twenty-Five, are edited in **Appearance > Editor**. Datelark adds these templates:

| Template | Used for |
| --- | --- |
| **Single event** | Each event page, and each date page of a repeating event |
| **Events list** | `/events/` and `/events/past/` |
| **Event category** | Each category's page |
| **Event series** (from 1.9) | The page of each [event series](/docs/events/event-series/) |
| **Venue** and **Organizer** (from 1.10) | The page of each [venue](/docs/events/venues/#the-venues-page) and [organizer](/docs/events/organizers/#the-organizers-page) |

The **Single event** template holds your theme's header and footer, and the **Single event** pattern in between: title, Event Details, featured image, content, categories, [links to the previous and next event](/docs/display/event-navigation/) (from 1.5) and comments.

### Change a template

1. Go to **Appearance > Editor > Templates**.
2. Click **Single event** (or another Datelark template).
3. Edit it like a page: move the Event Details block, add the [single-field blocks](/docs/display/field-blocks/), add a map or a sign-up form.
4. Click **Save**.

To undo your changes, open the template's menu (**⋮**) and choose **Reset**. You get Datelark's version back.

A template you changed keeps your version when Datelark is updated. New parts, such as the Event Navigation block, are then yours to add.

If your theme has its own template for events (named `single-datelark_event`), the theme's version wins.

## Classic themes

Classic themes keep their own page layouts. Datelark adds:

- the event details (date, venue, cost, categories from 1.5.2, calendar buttons…) **above the content** of each event page,
- links to the previous and next event **below the content** (from 1.5),
- the event date to each excerpt in lists,
- small stylesheets for those parts.

The calendar and list blocks work in any page that uses the block editor.

To move the details somewhere else in a classic theme, a developer can turn off the automatic details with the `datelark_inject_details` filter and print them where they like with the `datelark_event_details()` function. This also turns off the links to the previous and next event. See the [developer hooks](https://github.com/ElevenMou/Datelark/blob/main/docs/extending.md).

## Which kind of theme do I have?

If **Appearance** has an **Editor** item, you have a block theme. If it has **Customize** and **Widgets** instead, you have a classic theme.
