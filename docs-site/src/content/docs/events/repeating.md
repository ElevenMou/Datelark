---
title: "Repeating events"
description: "Make an event repeat daily, weekly, monthly or yearly, and choose when the repeats stop."
sidebar:
  order: 4
---

A repeating event is one event, written once, with many dates. Every date gets its own page and shows in calendars and lists. Change the event once and every date changes.

![The Repeat part of the Event details panel: weekly on Thursday, ending after 4 times, with the list of next dates](../../../assets/screens/screenshot-3.png)

## Set up a repeat

1. Set the first date under **When**. The repeat starts from it.
2. Under **Repeat**, open **Repeats** and pick **Daily**, **Weekly**, **Monthly** or **Yearly**.
3. Fill in the fields that appear (below).
4. Check the **Next dates** list. It updates as you change things and shows exactly what visitors will see.
5. Save or publish.

If **Repeats** is greyed out with the message *Choose when the event starts first*, set **Starts** first.

## Daily

**Repeat every** 1 day is every day; 2 days is every other day; up to 99.

## Weekly

- **Repeat every**: 1 week, 2 weeks (every other week), and so on.
- **On these days**: tick one or more week days. The week day of your start date is ticked for you.

Examples:

| You want | Set |
| --- | --- |
| Every Tuesday | Weekly, every 1 week, Tue |
| Monday, Wednesday and Friday | Weekly, every 1 week, Mon Wed Fri |
| Every weekday | Weekly, every 1 week, Mon to Fri |
| Every other Saturday | Weekly, every 2 weeks, Sat |

If the start date is not one of the ticked days, the panel tells you: *The first date, …, is also kept.* The event still happens on its start date, then follows the ticked days.

## Monthly

- **Repeat every**: 1 month, 3 months (quarterly), and so on.
- **On**:
  - **A day of the month**, then pick the **Day**: 1 to 31, or **Last day**. Months that do not have that day are skipped; the panel warns you, for example *Months without a day 31 are skipped.* Choose **Last day** for "the end of every month".
  - **A week day of the month**, then **Which** (First, Second, Third, Fourth or Last) and the **Week day**. For example *the second Tuesday* or *the last Friday*.

When you move the start date, a "day of the month" repeat follows it: a repeat on the 15th becomes a repeat on the 16th if you move the start one day.

## Yearly

- **Repeat every**: 1 year, 2 years, and so on.
- **Month**: which month.
- **On**: a day of that month, or a week day of that month, as for monthly repeats. *The fourth Thursday of November* is a yearly repeat, November, Fourth, Thursday.

## When the repeats stop

Under **Ends**:

| Choice | Meaning |
| --- | --- |
| **Never** | Keeps going. Datelark always keeps the next two years of dates ready and adds more every day. |
| **On a date** | Pick the **Last date**. No date after it. |
| **After a number of times** | Type the **Number of times**, from 1 to 1,000. The first date counts. |

## How the repeat is described to visitors

Datelark writes the repeat in plain words on the event page, for example *Every Tuesday until 30 June 2027* or *Monthly on the second Tuesday, 10 times*.

## "Custom repeat"

Events imported from The Events Calendar, or created through the REST API, can have a repeat pattern these settings cannot show (for example "every Tuesday and the first Sunday of the month"). The panel then shows **Custom repeat** with the message *This event uses a repeat pattern these settings cannot show. It is kept as it is.* The dates still work and show in **Next dates**.

To change such a repeat, click **Replace with a simple repeat**. The pattern is replaced with the closest simple one, which you can then adjust. Check **Next dates** before saving.

## Limits

- An event keeps at most **1,000 dates**. For an endless daily event, that is plenty: Datelark stores two years ahead and drops the oldest past dates first.
- Each date of a repeating event lasts as long as the first one. For dates with different times, use [Edit only this date](/docs/events/edit-one-date/), or create separate events.

## Change a repeating event from one date on

For a new time, place or repeat that begins on a certain date, use [Change this and later dates](/docs/events/change-later-dates/) (from 1.4). The earlier dates stay as they were.

## Stop an event from repeating

Set **Repeats** back to **Does not repeat** and save. Only the start date is kept. Dates you edited on their own stay as separate events.
