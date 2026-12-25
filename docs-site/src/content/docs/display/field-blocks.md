---
title: "Single-field blocks"
description: "Event Date, Venue, Organizer, Cost, Add to Calendar and Website blocks, for designing your own event layout."
sidebar:
  order: 5
---

The [Event Details block](/docs/display/details-block/) shows everything in one list. When you want your own layout, for example the date as a big heading and the venue under the image, use the single-field blocks. Each one shows one piece of an event and takes your theme's normal styles.

They are ordinary WordPress paragraphs and buttons that are *connected* to the event (WordPress calls this "block bindings"). You can style them like any paragraph or button: font size, color, bold, alignment.

## The blocks

Search the block inserter for *event*:

| Block | Shows |
| --- | --- |
| **Event Date and Time** | *Tuesday 9 March 2027, 7:00 pm – 9:00 pm* |
| **Event Date** | The date only |
| **Event Time** | The time only, or *All day* |
| **Event Venue** | The venue's name |
| **Event Venue Address** | The venue's address |
| **Event Organizer** | The organizers' names |
| **Event Series** (from 1.9) | The names of the event's [series](/docs/events/event-series/) |
| **Event Cost** | The cost as typed |
| **Add to Calendar Buttons** | Four buttons: Google Calendar, Outlook (Microsoft 365), Outlook.com, Download .ics |
| **Event Website Button** | A button to the event website. Change its text to *Get tickets*, *Register*… |

## Where they work

They show the event of the place they are in:

- in the **Single event** template of a block theme (or the Single event pattern),
- inside a **Query Loop** block that lists events,
- in an event's own content.

On the page of one date of a repeating event, they show that date.

In the editor they show the real values, so you see what visitors will see. Outside an event (for example on a normal page), they show nothing.

When a value is empty, for example no cost, the block shows nothing on the site, so you do not get empty lines.

## Connecting your own block

Any paragraph, heading or button can show an event field (WordPress 6.9 or newer):

1. Select the block.
2. In the sidebar, open the **Attributes** panel.
3. Choose the attribute (for example **Content**) and pick **Datelark event**, then the field.

Available fields: Event date, Event time, Event date and time, Repeat summary, Venue name, Venue address, Organizers, Event series, Cost, Status notice, Event website, Online event link, Event series page, Add to Google Calendar link, Add to Outlook (Microsoft 365) link, Add to Outlook.com link, Download .ics link.

With Datelark Pro, your [custom fields](/docs/pro/custom-fields/) are in the list too.

## The Event summary pattern

The **Event summary** pattern is a ready-made group of these blocks: date and time, venue, cost and calendar buttons. Insert it and rearrange. See [Patterns](/docs/display/patterns/).

![The Event summary pattern on an event page: date and time, venue, cost and two calendar buttons](../../../assets/screens/event-summary-pattern.png)
