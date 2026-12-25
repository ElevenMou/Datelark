---
title: "Filter bar"
description: "Let visitors search and filter every calendar and list on a page by words, category, series, venue, day, time, dates and custom fields."
sidebar:
  order: 5
---

The **Event Filter Bar** block puts a filter form above your calendars and lists. One filter bar filters **every** Datelark calendar and list on the same page: month, list, day, summary, week, photo and upcoming events.

## Add it

1. Edit the page that holds your calendar or list.
2. Add the **Event Filter Bar** block (search *filter*), usually above the calendar.
3. Choose the filters in the block settings, under **Filters**.

## Filters

| Filter | Lets visitors | Setting |
| --- | --- | --- |
| **Search events** | Type words found in the title or description, or (from Datelark 1.3) the venue's name or city | **Show search** |
| **Category** | Pick one category (**All categories** by default) | **Show category** |
| **Venue** | Pick one venue (**All venues**) | **Show venue** |
| **From** / **To** | Pick a date range | **Show dates** |
| **Series** | Pick one [event series](/docs/events/event-series/) (**All series**) | **Show event series**, off by default |
| **Day** | Pick one day of the week (**Any day**) | **Show day of the week**, off by default |
| **Time** | Pick **All day**, **Morning** (6 am to 12 pm), **Afternoon** (12 pm to 5 pm), **Evening** (5 pm to 9 pm) or **Night** (9 pm to 6 am) | **Show time of day**, off by default |
| Your custom fields | Pick a value, for example *Any Audience* > *Kids* | **Show custom field filters** |

When the filter bar shows its search field, the free [search box](/docs/display/calendar-block/#search-box) of the calendars and lists on that page is hidden, so there is only one.

**Series**, **Day** and **Time** need Datelark 1.9 or newer and Datelark Pro 1.1 or newer. With an older Datelark they are not shown.

Day and time look at when an event **begins**, in the event's own time zone:

- An event from Friday to Sunday is found under Friday.
- An event from 11 pm to 2 am is found under Night, on the day it began.
- All-day events are found under **All day** only, not under Morning.
- A repeating event is found when any of its dates matches. A list that shows repeating events once shows the first date that matches.

The days begin with the day set in **Settings > General > Week Starts On**.

Only Dropdown and Checkboxes [custom fields](/docs/pro/custom-fields/) with **Offer in the filter bar** ticked appear as filters.

## Fold the filters on phones

A bar with many filters is long on a phone. Turn on **Fold the filters behind a button**, under **Phones** in the block settings: on narrow screens visitors then see a **Filter events** button, and the filters after pressing it. The number of matching events and the **Clear filters** link stay in sight. Wider screens show the filters as before. Older browsers may show the button on wide screens too.

The setting is off by default, and works without JavaScript.

## What visitors see

- With JavaScript, results update as they change a filter, without reloading the page, and focus stays where they are.
- Without JavaScript, the **Filter** button sends the form and the page reloads with the results.
- The number of matching events is announced to screen readers, for example *3 events match*.
- *No events match these filters.* with a **Clear filters** link when nothing matches.

## Share a filtered view

The filters are part of the page address, for example `…/calendar/?datelark_category=kids`. Visitors can bookmark or share a filtered calendar, and you can link to one from a menu or newsletter.

Filtered addresses are kept out of search engines, so Google only lists your normal pages.
