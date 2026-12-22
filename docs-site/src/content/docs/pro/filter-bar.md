---
title: "Filter bar"
description: "Let visitors search and filter every calendar and list on a page by words, category, venue, dates and custom fields."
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
| Your custom fields | Pick a value, for example *Any Audience* > *Kids* | **Show custom field filters** |

When the filter bar shows its search field, the free [search box](/docs/display/calendar-block/#search-box) of the calendars and lists on that page is hidden, so there is only one.

Only Dropdown and Checkboxes [custom fields](/docs/pro/custom-fields/) with **Offer in the filter bar** ticked appear as filters.

## What visitors see

- With JavaScript, results update as they change a filter, without reloading the page, and focus stays where they are.
- Without JavaScript, the **Filter** button sends the form and the page reloads with the results.
- The number of matching events is announced to screen readers, for example *3 events match*.
- *No events match these filters.* with a **Clear filters** link when nothing matches.

## Share a filtered view

The filters are part of the page address, for example `…/calendar/?datelark_category=kids`. Visitors can bookmark or share a filtered calendar, and you can link to one from a menu or newsletter.

Filtered addresses are kept out of search engines, so Google only lists your normal pages.
