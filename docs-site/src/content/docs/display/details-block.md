---
title: "Event Details block"
description: "The block that shows an event's date, time, venue, organizers, cost and links."
sidebar:
  order: 4
---

The **Event Details** block shows the practical information of an event, as a list of rows:

![An event page with its details: date, time, venue and Add to calendar links](../../../assets/screens/screenshot-4.png)

| Row | Shown when |
| --- | --- |
| **Featured** label and **status** (Cancelled, Postponed…) | The event is featured or has a status. The [reason](/docs/events/status/#say-why) follows the status when there is one (from 1.4) |
| **Date** and **Time** | Always; all-day events say **All day** |
| **Other times that day** (from 1.8.1) | The event starts more than once that day; each time links to its page |
| **Repeats** | For repeating events, in words, like *Every Tuesday* |
| **Next dates** | For repeating events: the next 5 dates, each linking to its page |
| **Part of** (from 1.9) | The event is in one or more [series](/docs/events/event-series/), each linking to its page |
| **Venue** | A published venue is chosen, with its address, a **Get directions** link (from 1.3) and a **Show map** link |
| **Venue phone** and **Venue website** (from 1.3) | They are filled in on the venue |
| **Organizer(s)** | Published organizers are chosen. From 1.10, their names and the venue's link to their pages |
| **Category** (from 1.5.2) | The event has categories, each linking to its page. In classic themes, and in the block when **Show categories** is on |
| **Cost** | Cost is filled in |
| **Website** | Event website is filled in |
| **Online** | Online meeting link is filled in (**Join online**) |
| **Add to calendar** | The date has not ended yet |
| **Continues** | From 1.4: a later event [took over](/docs/events/change-later-dates/) and visitors may see it |

With Datelark Pro, [custom fields](/docs/pro/custom-fields/) marked **Show on event pages** add rows too.

## Where it is used

- **Block themes:** Datelark's *Single event* template already contains it. To move it, edit the template (see [Block themes and classic themes](/docs/display/themes/)).
- **Classic themes:** the same details are added above the event's content automatically, so you do not need the block.
- **Anywhere else:** inside a Query Loop of events, or on an event's own content.

On the page of one date of a repeating event, the block shows **that date**.

![The page of a weekly event, with its repeat rule in words and its next dates](../../../assets/screens/event-repeating.png)

## Settings

Under **Details settings**:

| Setting | What it does |
| --- | --- |
| **Layout** | **Full**: all rows. **Date and venue only**: a short version for lists and cards. |
| **Show how it repeats** (from 1.5) | **Date and venue only** layout: adds a **Repeats** row, for lists that show a repeating event once. Off unless you turn it on; Datelark's own lists have it on. |
| **Show directions link** | Turn off to hide **Get directions**. |
| **Show map** (from 1.5) | Turn off to hide **Show map**. |
| **Show venue phone** | Turn off to hide the venue's phone. |
| **Show venue website** | Turn off to hide the venue's website. |
| **Show categories** (from 1.5.2) | **Full** layout: adds a row with the event's categories. Off unless you turn it on, because the *Single event* template already shows them below the content. |
| **Show "Add to calendar" links** | Turn off to hide the calendar buttons. They only appear for dates that have not ended. |

## Directions

**Get directions** opens Google Maps in a new tab, with the way to the venue's name and address. It needs no key or Google account from you, and nothing is sent to Google until a visitor clicks.

The link shows when the venue has at least a street address, a city or a postcode. From 1.5, a venue with only a [map position](/docs/events/venues/#add-a-map) has it too, and it leads to that position. It does not show for an event whose status is **Moved online**.

The phone number is shown as you typed it, and visitors can tap it to call. A field with two numbers or with words in it is shown as plain text, so nobody calls a wrong number.

## Map

*New in Datelark 1.5.*

When the venue has a [map position](/docs/events/venues/#add-a-map), its row has a **Show map** link. A click puts a map from OpenStreetMap in the page, with a marker on the venue. The link then becomes **Open larger map**.

Nothing is loaded from OpenStreetMap before the click, so the map does not slow the page or share anything about visitors who do not ask for it. Without JavaScript, the link opens the map in a new tab.

From version 1.8, a venue with an address but no map position has a **Show map** link too. It looks the address up on Google Maps, in a new tab, and the page says so. Add a map position to show the map in the page instead.

There is no map for an event whose status is **Moved online**.

## Hide the directions link, phone or website

The same ways work for the map.


- **For one venue:** empty the phone or website field in the venue.
- **Block themes:** turn the setting off in the Event Details block. To do it for all events at once, edit the block in the *Single event* template (**Appearance > Editor > Templates**).
- **Classic themes:** a developer can remove them with a few lines of code. See [the developer guide](https://github.com/ElevenMou/Datelark/blob/main/docs/extending.md#event-details).

For more control over the design, use the [single-field blocks](/docs/display/field-blocks/) instead, each placing one piece of information.
