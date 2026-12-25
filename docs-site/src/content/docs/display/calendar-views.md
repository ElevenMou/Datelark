---
title: "Calendar views"
description: "What the Month, List, Day and Summary views show, and how visitors use them."
sidebar:
  order: 2
---

The [Event Calendar block](/docs/display/calendar-block/) has four views. Choose which ones to offer with **Views to show**, and which comes first with **Default view**.

## Month

A grid of the month's days, weeks in rows.

- Each day lists its events with their start time, up to **Events shown per day**; further events are behind a **+N more** link.
- Events over several days show on each of their days. A day starts with the all-day and longer events that begin that day, then its timed events. Events still running from an earlier day come last, so a long sale does not hide what is new.
- Today is highlighted.
- Cancelled events are crossed out. In every view, an event that is cancelled, postponed, moved online or sold out has its [status](/docs/events/status/) as a label.
- An event in another [time zone](/docs/events/time-zones/) than your site shows the zone after its time, in every view.
- Featured events carry a **Featured** label.
- Category colors show as a bar beside each event.

On phones, the Month view is a small grid with a dot under each day that has events, and the chosen day's events below it. See [On phones](/docs/display/calendar-block/#on-phones).

## List

A heading for each day with events, then each event with its time, venue and categories. Good for busy calendars, for reading on phones, and for screen readers.

From version 1.8, the list shows **the next events**, 10 to a page, or **one month**. You choose with [List shows](/docs/display/calendar-block/#the-list-view). New calendars show the next events. Calendars added before 1.8 show one month until you change them.

From version 1.12, the list has photos, short texts and month headings in the calendar's [open layout](/docs/display/calendar-block/#layout). New calendars have it.

In a list of the next events, each event is there once, days in another year have the year in their heading, and the arrows go to later and sooner events.

![The List view: a heading for each day, with the time, venue and category of its events](../../../assets/screens/view-list.png)

## Day

*New in 1.2.* One day's events in full, with **previous day** and **next day** buttons. When a day is empty, it says *No events on this day* and offers a link to the next day that has events.

Clicking a day number in the Month view opens it in the Day view.

![The Day view: one day's events, with buttons for the previous and next day](../../../assets/screens/view-day.png)

## Summary

*New in 1.2.* The month as a short list grouped by date, one line per event: time and title. The quickest overview of a busy month. An event already under way shows under today.

![The Summary view: one line per event, grouped by date](../../../assets/screens/view-summary.png)

## Moving around

- **Previous / next** buttons change month, or day in the Day view. In a List view of the next events, they go to sooner and later events.
- The **view switch** above the calendar changes view and keeps the month. A list of the next events starts today, or on the first day of another month if you came from there.
- Dates follow the order of your site's date format (**Settings > General**), from version 1.5.2: *Wednesday, February 3* or *Wednesday 3 February*.
- Every month, view and day has its own web address. Visitors can bookmark or share it, and Back and Forward work.

## Accessibility

- Every button and link has a clear name for screen readers, for example *Next month, January 2027*.
- After a change, screen readers announce the new month or view, for example *Now showing January 2027 as a list*.
- Focus stays on the button you pressed, so keyboard users can keep pressing it.
- Animations are turned off for visitors who ask their device for reduced motion.
- With JavaScript off, every link still loads the right page.
