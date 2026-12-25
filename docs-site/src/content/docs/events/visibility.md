---
title: "Drafts, private and protected events"
description: "Which events visitors, calendars and feeds can see."
sidebar:
  order: 16
---

Datelark follows WordPress's publishing statuses, and adds one firm rule: **only public events leave your site**.

| Status | Event page | Calendars and lists | Subscribe feeds, .ics, Google data |
| --- | --- | --- | --- |
| **Published** | Yes | Yes | Yes |
| **Draft** / **Pending** | Preview only | No | No |
| **Scheduled** (publish later) | No, until the publish time | No, until then | No, until then |
| **Private** | Only for logged-in editors | No | No |
| **Password protected** | Yes, details hidden until the password is entered | No | No |
| **Published**, with **Hide from lists** on (from 1.4) | Yes | No | Not in the feeds; its own .ics link and Google data still work |

A password-protected event is left out of calendars, lists and feeds (the events page, category pages and RSS feeds too, from version 1.4.1), so nothing about it leaks through a calendar app. Share its page address with the people who have the password; its details (date, venue, cost, links) appear once they type it.

## Hide an event from lists

From version 1.4, you can publish an event without listing it, for example a members' evening you only share by link.

In the **Event details** panel, under **Status, tickets and links**, turn on **Hide from lists** and save. The event is then left out of:

- every calendar view, the Upcoming Events block and both shortcodes, with their search boxes,
- the events page, its past events, and category pages,
- subscribe feeds, RSS feeds and the [occurrences REST route](/docs/reference/rest-api/).

Its own page keeps working for anyone with the link, with its **Add to calendar** links.

:::caution
This is not a way to keep an event private. Search engines can still find the page, and so can your theme's own site search. To keep an event private, protect it with a **password** instead.
:::

For a repeating event, all dates are hidden. To hide only one date, use [Edit only this date](/docs/events/edit-one-date/) on that date and turn on **Hide from lists** there.

In **Datelark > All Events**, these events show **— Hidden from lists** after their title.

## Venues and organizers

A venue or organizer that is a **draft** or in the **Trash** is not shown on event pages and has no [page of its own](/docs/events/venues/#the-venues-page), even if an event still points to it. Publish it to show it. With a password, its name shows on event pages without a link.

## Scheduling an event announcement

To announce an event on a set day, use WordPress's normal scheduling: in the **Summary** panel click the publish date, set the day, then click **Schedule**. The event appears everywhere at that moment.
