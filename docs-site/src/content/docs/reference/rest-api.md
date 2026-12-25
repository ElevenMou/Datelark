---
title: "REST API"
description: "The public, read-only route that lists event dates, for developers."
sidebar:
  order: 4
---

Datelark adds one public route that lists the dates of published events. It is read-only and needs no login.

```
GET /wp-json/datelark/v1/occurrences?start=2027-03-01&end=2027-04-01
```

| Argument | Type | Notes |
| --- | --- | --- |
| `start` | `YYYY-MM-DD` | Required. Range start, in the site time zone |
| `end` | `YYYY-MM-DD` | Required. Range end, in the site time zone, not included. At most 100 days after `start` |
| `cat` | integer array | Event category IDs, e.g. `cat[]=3&cat[]=7` |
| `series` | integer array | From 1.9. [Event series](/docs/events/event-series/) IDs, e.g. `series[]=12` |
| `venue` | integer | Venue ID |
| `organizer` | integer | From 1.10. Organizer ID |
| `search` | string | Words in the title or description, or (from 1.3) the venue's name or city, up to 100 characters |
| `featured` | boolean | `1` for featured events only |
| `per_page` | integer | 1 to 500, default 100 |
| `page` | integer | Page number, default 1 |

Each item has: `id` (date ID), `event_id`, `title` (HTML), `link` (the date's page), `start_utc`, `end_utc`, `start_local`, `end_local` (in the event's time zone), `all_day`, `multi_day`, `timezone`, `status`, `featured`, `categories` (with their calendar colors), `series` (from 1.9: `id`, `name` and `slug` of each) and `venue` (or `null`).

`status` is `scheduled`, `cancelled`, `postponed`, `moved_online` or `sold_out`. Before version 1.4.1 it was only `scheduled` or `cancelled`: every other status was given as `scheduled`.

Only published, public events are returned; password-protected events and (from 1.4) events [hidden from lists](/docs/events/visibility/#hide-an-event-from-lists) are never included.

Events, venues and organizers are also in WordPress's normal REST routes (`/wp/v2/datelark_event`, `/wp/v2/datelark_venue`, `/wp/v2/datelark_organizer`), with their Datelark fields in `meta`, following WordPress's usual permissions. The reason for a change of status (`_datelark_status_reason`, from 1.4) is only given to users who can edit the event, and so are an organizer's phone and email (from 1.10).

## Hooks for developers

Datelark has stable filters and actions for add-ons: views, queries, details rows, calendar links, binding fields and more. They are documented in [docs/extending.md](https://github.com/ElevenMou/Datelark/blob/main/docs/extending.md) on GitHub.
