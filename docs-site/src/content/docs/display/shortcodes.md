---
title: "Shortcodes"
description: "Show the calendar or the upcoming events list in classic themes, text widgets and page builders."
sidebar:
  order: 10
---

Datelark has two shortcodes (from 1.3). They show the same calendar and the same list as the blocks, for places that have no blocks: the classic editor, a text widget, or a page builder's shortcode element.

| Shortcode | Shows |
| --- | --- |
| `[datelark_calendar]` | The [Event Calendar](/docs/display/calendar-block/) |
| `[datelark_events]` | The [Upcoming Events](/docs/display/upcoming-block/) list |

In the block editor, use the blocks: you see the result while you edit, and they have color and spacing settings that shortcodes do not have.

## The calendar

```text
[datelark_calendar view="list" category="music,theatre"]
```

| Attribute | Values | Default |
| --- | --- | --- |
| `views` | Any of `month`, `list`, `day`, `summary`, separated by commas | All four |
| `view` | The view shown first | `month` |
| `category` | Category slugs or IDs, separated by commas | All categories |
| `featured` | `yes`: only featured events | `no` |
| `keyword` | Only events with these words in the title, description, venue name or city | None |
| `date` | Where the calendar opens: `2027-03` or `2027-03-15` | Today |
| `week_start` | `sunday` to `saturday`, or `0` (Sunday) to `6` | Site setting |
| `per_day` | Events shown per day in the month grid, 1 to 10 | `3` |
| `list` | What the List view shows (from 1.8). `month`: one month. `upcoming`: the next events | `month` |
| `list_count` | Events per page of the list with `list="upcoming"`, 1 to 50 (from 1.8) | `10` |
| `layout` | `open` or `compact` (from 1.12). See [Layout](/docs/display/calendar-block/#layout) | `compact` |
| `past` | Show events that have ended | `yes` |
| `colors` | Show category colors | `yes` |
| `search` | Show the search box | `yes` |
| `jump` | `yes`: show the **Go to date** field (from 1.5) | `no` |
| `subscribe` | Show subscribe links | `yes` |
| `id` | A short name for this calendar, see below | Automatic |

## The upcoming events list

```text
[datelark_events number="10" layout="compact" search="no"]
```

| Attribute | Values | Default |
| --- | --- | --- |
| `number` | Events per page, 1 to 50 | `5` |
| `layout` | `list`, `compact`, `summary` | `list` |
| `category` | Category slugs or IDs, separated by commas | All categories |
| `series` | [Event series](/docs/events/event-series/) slugs or IDs, separated by commas (from 1.9) | All events |
| `featured` | `yes`: only featured events | `no` |
| `keyword` | Only events with these words in the title, description, venue name or city | None |
| `repeats` | `once`: only the next date of an event that repeats (from 1.5). `all`: every date | `all` |
| `excerpt` | Show the excerpt, or the start of the description when there is none (`list` layout) | `yes` |
| `day_numbers` | Show the weekday and day number beside each event, and month headings (`list` layout, from 1.6) | `no` |
| `venue` | Show the venue (`list` layout) | `yes` |
| `image` | Show the featured image (`list` layout) | `no` |
| `all_link` | Show a "See all events" link | `no` |
| `search` | Show the search box | `yes` |
| `subscribe` | Show subscribe links | `yes` |
| `id` | A short name for this list, see below | Automatic |

Write `yes` or `no` (`true` / `false`, `on` / `off` and `1` / `0` work too). A value Datelark does not know is ignored and the default is used. A category or series that does not exist shows no events, never all of them.

## Several on one page

Each shortcode keeps its own month, view and page, so you can put as many as you like on one page. All those with a search box follow the same search.

Datelark names each calendar from its settings. If visitors bookmark or share addresses such as "the calendar in March", give it a name yourself, so the address stays the same when you change a setting later:

```text
[datelark_calendar id="town" view="list"]
```

Use letters, numbers and hyphens.

## Where to put them

- **Page builder**: its shortcode element. In Elementor that is the **Shortcode** widget. Builders often show the bare calendar while you edit; look at the published page to check it.
- **Classic editor**: on a line of its own.
- **Widgets**: a **Text** widget, or a **Shortcode** block.
- **Theme file**: `<?php echo do_shortcode( '[datelark_calendar]' ); ?>`

Shortcodes show nothing in RSS feeds.

## Shortcodes of The Events Calendar

After you [import from The Events Calendar](/docs/switching/run-importer/) and turn it off, Datelark also answers `[tribe_events]` and `[tribe_events_list]`, so those pages keep working. See [Old calendar blocks and shortcodes](/docs/switching/redirects/#old-calendar-blocks-and-shortcodes).
