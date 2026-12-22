---
title: "Switching from The Events Calendar"
description: "Move your events, venues, organizers and categories to Datelark safely, with a dry run and an undo."
sidebar:
  order: 1
---

Datelark has a built-in importer that copies your events from The Events Calendar. It is made to be safe:

- **The old data is only read.** Nothing in The Events Calendar is changed or deleted, whether it is active or not.
- **A dry run comes first.** You see exactly what will happen before anything is written.
- **Both plugins can run side by side** while you compare.
- **Old addresses keep working.** Links to your old event pages send visitors to the new ones.
- **The import can be undone**, and run again as often as you like.

## The switch in five steps

1. **Back up your site.** Your host's backup tool or a backup plugin. (The importer changes nothing in the old data, but a backup is always wise.)
2. **Install Datelark** next to The Events Calendar. Keep the old plugin active. See [Install Datelark](/Datelark/docs/getting-started/install/).
3. **Run the importer**: dry run, then import. See [Run the importer](/Datelark/docs/switching/run-importer/).
4. **Check and adjust**: look at a few events, swap the old calendar blocks or shortcodes on your pages for Datelark blocks, set up your events page. See the [switch-over checklist](/Datelark/docs/switching/checklist/).
5. **Deactivate The Events Calendar** when you are happy. From then on, `/events/` and your old event addresses are served by Datelark. See [Old addresses and redirects](/Datelark/docs/switching/redirects/).

Keep The Events Calendar installed (deactivated) for a few weeks, so you can go back if needed.

## What is copied

| From The Events Calendar | Becomes in Datelark |
| --- | --- |
| Events (title, content, excerpt, featured image, author, dates, all-day, time zone, cost, website, status, featured flag) | Events |
| Recurring events (Pro) | Events with their dates, see below |
| Venues (name, description, address, city, region, postcode, country, phone, website, map position) | Venues |
| Organizers (name, description, phone, email, website) | Organizers |
| Event categories, including parent categories | Event categories |
| Tags | Tags |
| Additional fields (Pro) | Custom fields, with Datelark Pro active. See [Custom fields](/Datelark/docs/pro/custom-fields/#importing-from-the-events-calendar-pro) |

The old plugin's detail blocks (date, venue, organizer, price…) are removed from the content of the copies, because Datelark's event page already shows those details. All your other blocks and text stay as they are.

## What is not copied

- **Tickets and RSVPs.** The dry run counts them. Keep your ticket plugin for events that sell tickets, and put the ticket page in **Event website**.
- **The reason given for a cancellation or postponement.** The status is copied; the report shows the reason so you can add it to the description.
- **"Hide from event listings".** Datelark has no such setting; such events show in lists. The report lists them.
- **Settings and design** of the old plugin: views, colors, templates. You set these up with Datelark's blocks.
- **Community or submitted events workflows**, **filter bars**, **virtual event settings** and other add-on features. Datelark Pro has its own [filter bar](/Datelark/docs/pro/filter-bar/) and [submission form](/Datelark/docs/pro/submit-form/).

## Recurring events

A recurring series from The Events Calendar Pro is copied as **one** Datelark event with all its stored dates, as a first date plus [extra dates](/Datelark/docs/events/skip-and-extra-dates/). Every date page, calendar entry and feed works the same.

Two things to check after the import:

- **Series without an end.** Only the dates The Events Calendar had already stored are copied. The report says *This series repeats with no end date…*: open the event and set a repeat under **Repeat** so it keeps going.
- **Dates with another length.** All dates of a Datelark event last as long as the first. Dates that lasted longer or shorter are listed in the report; use [Edit only this date](/Datelark/docs/events/edit-one-date/) to fix them.

A series keeps at most 1,000 dates: upcoming dates first, then the most recent past ones.

## Before you start: a check from the command line (optional)

On a big or unusual site, `wp datelark tec-report` describes your old data (counts, versions, time zones, repeat shapes) without changing anything and without showing any titles or personal details. It is safe to share with Datelark's developer if you need help. See [WP-CLI commands](/Datelark/docs/reference/wp-cli/).
