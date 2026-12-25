---
title: "A tour of the Datelark menu"
description: "What each item of the Datelark menu in the dashboard does."
sidebar:
  order: 4
---

Datelark adds one menu to the dashboard, called **Datelark**, with a calendar icon, just below Comments.

| Menu item | What it does | Learn more |
| --- | --- | --- |
| **All Events** | Every event, with tabs for Upcoming, Past, Recurring and Featured events, and columns for date, venue and status | [The events list](/docs/events/events-list/) |
| **Add New Event** | Opens the block editor for a new event | [The Event details panel](/docs/events/event-details-panel/) |
| **Tags** | Ordinary WordPress tags, shared with your posts | |
| **Categories** | Event categories, each with an optional calendar color | [Categories and colors](/docs/events/categories/) |
| **Series** (from 1.9) | Groups of different events, each with its own page | [Event series](/docs/events/event-series/) |
| **Venues** | The places where events happen | [Venues](/docs/events/venues/) |
| **Organizers** | The people or groups who run events | [Organizers](/docs/events/organizers/) |
| **Import** | Adds events from a CSV or .ics file (from 1.4), or copies them from The Events Calendar | [Import a CSV file](/docs/events/import-csv/), [Import a calendar file](/docs/events/import-ics/), [Switching from The Events Calendar](/docs/switching/overview/) |
| **Get Pro** | Shows what Datelark Pro adds. Only for administrators; gone once Pro is active | [Datelark Pro](/docs/pro/overview/) |

With Datelark Pro active, the menu also has **Datelark Pro** (license and account), **Custom fields**, and a **Submitted** tab in All Events.

## Other places Datelark appears

- **Tools > Import**: the same importers as Datelark > Import, one entry for each.
- **Settings > Privacy**: a suggested paragraph about Datelark for your privacy policy. See [Privacy](/docs/seo-privacy/privacy/).
- **Plugins**: Datelark's row has **Documentation** and **Donate** links and, without Pro, a **Get Pro** link.
- **Appearance > Editor > Templates** (block themes): Single event, Events list, Event category and Event series templates.
- The block inserter: a **Datelark** group of blocks and an **Events** group of patterns.

![The Plugins screen with Datelark's row, showing the Documentation, Donate and Get Pro links](../../../assets/screens/plugins-row.png)

## Who can do what

Datelark uses WordPress's normal roles:

- **Authors** and **Contributors** can write events like posts (contributors need an editor to publish).
- **Editors** can manage all events, venues, organizers and categories.
- **Import** needs the *import* permission, which administrators have.
- **Get Pro** is only shown to administrators.
