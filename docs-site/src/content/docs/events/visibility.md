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

A password-protected event is left out of calendars, lists and feeds, so nothing about it leaks through a calendar app. Share its page address with the people who have the password; its details (date, venue, cost, links) appear once they type it.

## Venues and organizers

A venue or organizer that is a **draft** or in the **Trash** is not shown on event pages, even if an event still points to it. Publish it to show it.

## Scheduling an event announcement

To announce an event on a set day, use WordPress's normal scheduling: in the **Summary** panel click the publish date, set the day, then click **Schedule**. The event appears everywhere at that moment.
