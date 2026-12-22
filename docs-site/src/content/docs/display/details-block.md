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
| **Featured** label and **status** (Cancelled, Postponed…) | The event is featured or has a status |
| **Date** and **Time** | Always; all-day events say **All day** |
| **Repeats** | For repeating events, in words, like *Every Tuesday* |
| **Next dates** | For repeating events: the next 5 dates, each linking to its page |
| **Venue** | A published venue is chosen, with its address |
| **Organizer(s)** | Published organizers are chosen |
| **Cost** | Cost is filled in |
| **Website** | Event website is filled in |
| **Online** | Online meeting link is filled in (**Join online**) |
| **Add to calendar** | The date has not ended yet |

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
| **Show "Add to calendar" links** | Turn off to hide the calendar buttons. They only appear for dates that have not ended. |

For more control over the design, use the [single-field blocks](/docs/display/field-blocks/) instead, each placing one piece of information.
