---
title: "The Event details panel"
description: "A map of every field in the Event details panel of the event editor."
sidebar:
  order: 1
---

Everything that makes a post an event lives in one panel of the editor sidebar, called **Event details**. To find it:

1. Open an event (**Datelark > All Events**, then click a title) or create one (**Datelark > Add New Event**).
2. If the sidebar on the right is closed, click **Settings** (the square icon at the top right).
3. Click the **Event** tab at the top of the sidebar (not **Block**).
4. Scroll to **Event details**. Click its title to open or close it.

The panel has four parts.

## When

| Field | What it does |
| --- | --- |
| **All-day event** | The event takes whole days. Times are hidden. |
| **Starts** | First day and time. Click the date to open the picker. |
| **Ends** | Last day and time. It moves with the start, keeping the same length. |
| **Time zone** | Where the times apply. Starts as your site's time zone. |

Details: [Dates, times and all-day events](/Datelark/docs/events/dates-and-times/) and [Time zones](/Datelark/docs/events/time-zones/).

## Repeat

| Field | What it does |
| --- | --- |
| **Repeats** | Does not repeat, Daily, Weekly, Monthly or Yearly |
| **Repeat every** | Every 1, 2, 3… days, weeks, months or years (up to 99) |
| **On these days** | For weekly repeats: the week days |
| **On** | For monthly and yearly repeats: a day of the month (the 15th) or a week day of the month (the second Tuesday) |
| **Ends** | Never, On a date, or After a number of times |
| **Next dates** | A live list of the coming dates, each with **Skip** and **Edit only this date** |
| **Skipped dates** | Dates you removed, each with **Restore** |
| **Extra dates** | Dates added by hand, each with **Remove** |
| **Add an extra date** | Adds one more date outside the pattern |
| **Edited dates** | Dates you changed on their own, each with **Open** |

Details: [Repeating events](/Datelark/docs/events/repeating/), [Skipping dates and adding extra dates](/Datelark/docs/events/skip-and-extra-dates/), [Changing one date of a series](/Datelark/docs/events/edit-one-date/).

## Where and who

| Field | What it does |
| --- | --- |
| **Venue** | The place. Search your venues, or type a new name to create one. |
| **Online meeting link** | A Zoom, Meet, Teams or live stream address. |
| **Organizers** | One or more people or groups running the event. |

Details: [Venues](/Datelark/docs/events/venues/), [Organizers](/Datelark/docs/events/organizers/), [Online events](/Datelark/docs/events/online-events/).

## Status, tickets and links

| Field | What it does |
| --- | --- |
| **Status** | Scheduled, Cancelled, Postponed, Moved online or Sold out |
| **Featured event** | Adds a "Featured" label in lists and calendars |
| **Cost** | Free text, shown as typed: "Free", "€10", "$5 to $15" |
| **Event website** | A link to tickets or the event's own site |

Details: [Event status](/Datelark/docs/events/status/), [Featured events](/Datelark/docs/events/featured/), [Cost, tickets and the event website](/Datelark/docs/events/cost-and-website/).

## The rest of the editor

An event is a normal WordPress post in every other way:

- **Title** and **content**: the event's name and description. Use any blocks.
- **Excerpt**: a short summary shown in lists. Without one, WordPress uses the start of the content.
- **Featured image**: shown in lists, the photo view (Pro) and on the event page, depending on your template.
- **Categories** and **Tags**: in the sidebar, like posts. See [Categories and colors](/Datelark/docs/events/categories/).
- **Author**, **Discussion** (comments), **Revisions**: as for posts. Revisions also keep the event details, so you can go back to older dates.
- **Duplicate event**: a button in the **Summary** part of the sidebar, once the event is saved. See [Duplicating an event](/Datelark/docs/events/duplicate/).

With Datelark Pro, a **Custom fields** panel appears below Event details. See [Custom fields](/Datelark/docs/pro/custom-fields/).

## When saving is blocked

Datelark greys out **Publish** / **Save** while something is wrong, and shows a red message under the field:

- *The event cannot end before it starts.*: move the end after the start.
- *Enter a full web address, starting with https://*: fix the online link or event website.
- *Choose at least one day.*: a weekly repeat needs a ticked week day.
- *Enter a whole number from 1 to 99.*: fix **Repeat every** or **Number of times**.
- *The last date cannot be before the first.*: fix the repeat's **Last date**.

Fix the field and the button comes back.
