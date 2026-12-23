---
title: "Time zones"
description: "How Datelark handles time zones, daylight saving and visitors in other countries."
sidebar:
  order: 3
---

## Each event has its own time zone

Under **When**, the **Time zone** field says where the event's times apply. It starts as **Site time zone (…)**, the zone set in **Settings > General**.

Change it when an event happens somewhere else. A site in Paris listing a conference in New York at 9 am picks *America/New_York*: the event page shows *9:00 am*, the time people in New York will see on the clock.

Type a city name in the field to find a zone quickly.

![The Time zone field with "york" typed in and "New York, America" offered](../../../assets/screens/panel-time-zone.png)

## What visitors see

- **On your site**, times are shown in the event's own time zone, exactly as you typed them. When that zone is not your site's zone, its name follows the time, for example *9:00 am – 5:00 pm (America/New York)*, so nobody is confused. This is the case on event pages and, from version 1.4.1, in every calendar view and in the Upcoming Events list. All-day events have no time, so no zone is shown. Datelark does not convert times to each visitor's clock on the page, because for an event in a place, local time is what matters.
- **In calendar apps**, the "Add to calendar" buttons, .ics files and the subscribe feed carry the exact moment. A visitor in Tokyo who adds your Paris 7 pm event sees it at 3 am Tokyo time, which is correct.
- For **online events** with people everywhere, say the time zone in the description, for example *7 pm Paris time (CET)*.

## Daylight saving

Datelark keeps repeating events at the same clock time all year. A weekly class at 7 pm stays at 7 pm after the clocks change, and calendar apps get the right moment on both sides of the change.

This only works with a **named** time zone, like *Europe/Paris*. If your site is set to a plain offset like *UTC+1* in **Settings > General**, the Time zone field shows a warning:

> *Your site uses a UTC offset, which does not follow daylight saving. Pick a city here, or in Settings > General, so times stay right all year.*

The fix is to choose a city in **Settings > General > Timezone**, the one nearest to you in the same zone.

## If you change the site's time zone later

Events set to **Site time zone** follow the new zone: a 7 pm event stays at 7 pm, now in the new zone. Events with their own zone are not affected. Datelark updates its stored dates automatically.
