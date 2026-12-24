---
title: "Previous and next event links"
description: "Links on each event page to the event before and the event after it."
sidebar:
  order: 4.5
---

*New in Datelark 1.5.*

Below its content, each event page links to the event before it and the event after it, by date. Each link shows the event's title and date, and its status when it has one, such as **Cancelled**.

![The links at the bottom of an event page, each with the event's title and date](../../../assets/screens/event-navigation.png)

## Where it is used

- **Block themes:** Datelark's *Single event* template has the **Event Navigation** block, after the content and categories and before the comments.
- **Classic themes:** the links are added below the event's content automatically. When you put the block in an event's own content, they are not added a second time.

### Add it to a template you changed

If you edited the *Single event* template before 1.5, Datelark keeps your version, so the links are not in it. To add them:

1. Go to **Appearance > Editor > Templates** and click **Single event**.
2. Click where the links should go, then click **+** and choose **Event Navigation**.
3. Click **Save**.

The editor shows a sample. The real links show on the event pages.

## Which events it links to

- Events are in the order of their start. When several start at the same time, each of them still gets its turn.
- On the page of one date of a repeating event, the links start from **that date**. They always lead to another event, never to another date of the same one. The event's next dates are in [Event Details](/docs/display/details-block/).
- Drafts, password-protected events and events [hidden from lists](/docs/events/visibility/) are left out. Their own pages have no such links.
- The first event has only a **Next event** link and the last one only a **Previous event** link. When there is no other event, nothing shows.

A repeating event that you changed with [Change this and later dates](/docs/events/change-later-dates/) is two events, so one part can link to the other.

## Change or remove the links

- **Block themes:** move, restyle or delete the block in the *Single event* template. It has settings for colors, text size and spacing.
- **Classic themes:** a developer can change or remove them with a few lines of code. See [the developer guide](https://github.com/ElevenMou/Datelark/blob/main/docs/extending.md#event-details).

Some classic themes also print their own "Previous post" and "Next post" links on every page. Those follow the day you published each event, not the event's date. The theme decides whether they show.
