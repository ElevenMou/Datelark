---
title: "Related events"
description: "The Related Events block: upcoming events that share a category, series or venue with the event on the page."
sidebar:
  order: 5
---

The **Related Events** block shows visitors of one event a few others they may like. It picks them for you and shows them as cards, like the [photo view](/docs/pro/photo-view/). New in Pro 1.2.

## Add it

- **To every event:** go to **Appearance > Editor > Templates**, open **Single event** and add the block below the event. This needs a block theme.
- **To one event:** open the event and add the block to its text.

The block only works on an event. On other pages it shows nothing.

## Which events it picks

1. Events with the same **category**. The more categories they share, the higher they come.
2. Then events in the same [**series**](/docs/events/event-series/).
3. Then events at the same **venue**.

Within each group, the soonest comes first. Only events that are not over yet count.

- A repeating event appears once, with its next date.
- The event itself, its other dates and the later part of a series you [changed from one date on](/docs/events/change-later-dates/) are left out.
- Events you hid from lists, and private or password-protected ones, never appear.
- When nothing is related, the block prints nothing, not even its heading.

## Settings

| Setting | What it does | Default |
| --- | --- | --- |
| **Heading** | The line above the cards. Leave it empty for none | Related events |
| **Number of events** | 1 to 6 | 3 |
| **Show pictures** | The featured image of each event | On |
| **Same category** | Use categories to pick events | On |
| **Same series** | Use event series. Needs the free Datelark 1.9.0 or newer | On |
| **Same venue** | Use the venue | On |
