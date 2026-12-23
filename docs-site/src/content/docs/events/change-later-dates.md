---
title: "Changing this and later dates"
description: "Change the time, place or text of a repeating event from one date on, and keep the earlier dates as they were."
sidebar:
  order: 6.5
---

*From 1.4.*

A weekly class moves to another room in March, or starts an hour later after the summer. **Change this and later dates** makes that change from one date on. The earlier dates stay exactly as they were.

To change a single date only, use [Edit only this date](/docs/events/edit-one-date/) instead.

## Make the change

1. Open the repeating event and save it if you have unsaved changes.
2. In **Next dates**, click **Change this and later dates** next to the first date that is different.
3. Datelark prepares a second event that begins on that date and opens it as a **draft**. A blue note in the panel says which event it continues, and from which date.
4. Change what you need: time, venue, title, text, image, even how it repeats.
5. Click **Publish**.

While it is a draft, visitors still see the old dates. Once you publish it, the first event stops before that date and the new one takes over in calendars, lists and feeds.

On the first event's page, **Repeats** now ends with its last date, for example *Every Tuesday until March 2, 2027*. A last line, **Continues**, tells visitors from when the new event takes over and links to it. The line is left out when the new event is private, has a password or is [hidden from lists](/docs/events/visibility/#hide-an-event-from-lists).

You can also schedule the new event. The change is then made at the moment it is published.

## What comes along

The new event is a copy of the first, with the rest of its dates:

- The repeat goes on in the same rhythm. An event every second week stays on the same weeks.
- **After a number of times** counts on: if 4 of 10 dates are over, the new event has the other 6.
- Skipped dates and extra dates from that day on come along. The earlier ones stay with the first event.
- Dates you [edited on their own](/docs/events/edit-one-date/) keep your changes, before and after the change.

If you move the new event to another day of the week, a date you edited on its own may no longer match any of its dates. That date stays as an event of its own, and the **Edited dates** list says so. Move it to the Trash if you no longer need it.

## Find the other event

- The first event shows a note such as *From March 9, 2027 this event continues as "Yoga"*, with **Open**. A draft shows *(draft, not shown yet)*.
- The new event links back with **Open the event before**.

You can do this as often as you need. Each new event can change again from a later date.

## Later changes

The two events are separate from now on. A new title or venue on the first event does not reach the second, and the other way round.

## Undo the change

Move the new event to the Trash, or set it back to **Draft**. The first event gets its dates back. Nothing on it was changed, so everything is as before.

If you click **Change this and later dates** on the same date again, Datelark opens the event you already prepared, also from the Trash. To begin with a fresh copy, delete the old one permanently first.

Moving the **first** event to the Trash does not remove the later ones.

## Addresses and calendar apps

- The new event has its own address. Old links to one of its dates, such as `/events/yoga/2027-03-16/`, send visitors to the right page. The redirect is a temporary one (302), so the old address works again if you undo the change.
- People who [subscribe to your calendar](/docs/calendar-apps/subscribe-feeds/) see the changed dates updated, not doubled.

## Where the button is not shown

- On the event's **first date**: change the event itself.
- On an **extra date**, which is not part of the repeat.
- On an event with unsaved changes the button is there, but works only after you save.

In rare cases Datelark answers that the event cannot be split on a date without changing its other dates, for example when the clocks change during that very date. Nothing is changed then. Choose the date before or after.
