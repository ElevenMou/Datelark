---
title: "Dates, times and all-day events"
description: "How to set when an event starts and ends, events over several days, and all-day events."
sidebar:
  order: 2
---

## Setting the start and end

In the **Event details** panel, under **When**:

1. Click the date next to **Starts**. A picker opens with a calendar and boxes for day, month, year, hour and minute. You can click a day or type in the boxes; it works with the keyboard alone.
2. Click outside the picker, or press **Esc**, to close it.
3. Do the same for **Ends**.

A new event starts at the next whole hour and lasts one hour.

![The date picker open over the Event details panel, with boxes for the time and date above a month calendar](../../../assets/screens/panel-date-picker.png)

When you move the start, the end moves with it and the event keeps its length. To change the length, change the end.

Dates and times are shown in your site's formats from **Settings > General** (for example *21 December 2026 7:00 pm* or *December 21, 2026 19:00*). The picker uses a 12-hour or 24-hour clock to match.

## Events over several days

Set **Ends** on a later day. A festival from Friday 6 pm to Sunday 4 pm is one event; it shows on all three days in the month calendar and is listed once in the upcoming list, with both dates.

## All-day events

Turn on **All-day event**. The pickers then choose days only, and the event shows as *All day* on the site.

- For a one-day all-day event, set **Starts** and **Ends** to the same day.
- For a three-day conference, set **Starts** to the first day and **Ends** to the last day. The last day is included.

In calendar apps, all-day events show in the all-day strip at the top of the day, not at a time.

## Events without an end time

If you do not want to show an end, set **Ends** to the same day and time as **Starts**. From version 1.5.2, visitors then see one time, such as *7:00 pm*.

If you can, pick a likely end instead. Calendar apps use it to show how long the event takes, and Datelark counts an event as past once its end has passed.

## Past events

You can create events in the past, for example to keep an archive. They show in the calendar on their dates (unless the block hides ended events) and in the `/events/past/` list. "Add to calendar" buttons are not shown for dates that have ended.
