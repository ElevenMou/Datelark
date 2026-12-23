---
title: "Event status"
description: "Mark an event as cancelled, postponed, moved online or sold out, and what visitors and Google see."
sidebar:
  order: 7
---

Plans change. Instead of deleting an event, set its status so visitors and search engines know what happened.

## Set the status

In the **Event details** panel, under **Status, tickets and links**, choose a **Status** and save:

| Status | Use it when | What visitors see |
| --- | --- | --- |
| **Scheduled** | The event goes ahead as planned (the default) | Nothing extra |
| **Cancelled** | It will not take place | A **Cancelled** label, and the title is crossed out in calendars and lists |
| **Postponed** | It will happen later, date not known yet | A **Postponed** label |
| **Moved online** | It now happens online instead of at the venue | A **Moved online** label; add the **Online meeting link** too |
| **Sold out** | No tickets or places left | A **Sold out** label |

The label shows on the event page and, from version 1.4.1, next to the title in every calendar view and in the Upcoming Events list. Before that, calendars and lists only labelled cancelled events.

Search engines get the same information in the event data (see [Event data for Google](/docs/seo-privacy/google-event-data/)).

## In calendar apps

From version 1.4.1, the status comes before the title in the subscribe feeds, the .ics files and the Google Calendar and Outlook links, for example *Postponed: Summer fair*. Most calendar apps do not show a status themselves, so this is how people who subscribed find out. Apps that do support it also get a cancelled event marked as cancelled, and a postponed one as not confirmed.

![An event page with the Cancelled label above its details](../../../assets/screens/event-cancelled.png)

## Say why

From version 1.4, a **Reason** field appears under **Status** as soon as you choose anything but **Scheduled**. It is optional. What you type is shown after the status on the event page, for example:

> **Cancelled**: the teacher is ill

If you set the status back to **Scheduled**, the reason disappears from the page. Datelark keeps the text, so it is there again if you need it. On a password-protected event, the reason stays hidden until the password is typed, like the other details.

## Status of a repeating event

The status applies to **all** dates of the event. To change the status of one date only, for example cancel one session, use [Edit only this date](/docs/events/edit-one-date/) and set the status, and the reason, on that copy.

## Postponed to a known date

When the new date is known, change the event's date and set the status back to **Scheduled**. If you want people to see it moved, say so in the description, for example *New date: 14 March (was 7 March).* The old date's page sends visitors to the event page.

## Should I delete a cancelled event?

Usually no. Keeping it with the **Cancelled** status tells people who saved the link or added the event to their calendar that it is off. You can delete it some weeks later.

## In the dashboard

**Datelark > All Events** has a **Status** column, and the status is shown next to the date. See [The events list](/docs/events/events-list/).
