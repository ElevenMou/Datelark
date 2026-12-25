---
title: "Switching from The Events Calendar"
description: "Move your events, venues, organizers, categories and series to Datelark safely, with a dry run and an undo."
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
2. **Install Datelark** next to The Events Calendar. Keep the old plugin active. See [Install Datelark](/docs/getting-started/install/).
3. **Run the importer**: dry run, then import. See [Run the importer](/docs/switching/run-importer/).
4. **Check and adjust**: look at a few events, change the pages the importer lists as needing a change, set up your events page. See the [switch-over checklist](/docs/switching/checklist/).
5. **Deactivate The Events Calendar** when you are happy. From then on, `/events/` and your old event addresses are served by Datelark. See [Old addresses and redirects](/docs/switching/redirects/).

Keep The Events Calendar installed (deactivated) for a few weeks, so you can go back if needed.

Do you work with an AI agent such as Claude or ChatGPT? From version 1.11 it can [do the switch with you](/docs/switching/ai-agent/).

No technical person at your club, school or charity? Datelark's maker can [move your calendar for free](https://datelark.moussasaidi.dev/free-calendar-move.html).

## What is copied

| From The Events Calendar | Becomes in Datelark |
| --- | --- |
| Events (title, content, excerpt, featured image, author, dates, all-day, time zone, cost, website, status and its reason, featured flag, hidden from lists) | Events |
| Recurring events (Pro) | Repeating events with their rule, skipped dates and extra dates, see below |
| Venues (name, description, address, city, region, postcode, country, phone, website, map position) | Venues |
| Organizers (name, description, phone, email, website) | Organizers |
| Event categories, including parent categories | Event categories |
| Series pages of The Events Calendar Pro (from 1.9) | [Event series](/docs/events/event-series/), see [below](#series-pages) |
| Tags | Tags |
| Search title and description, and social title and description, from Yoast SEO or Rank Math | The same fields of the same SEO plugin, see below |
| Additional fields (Pro) | Custom fields, with Datelark Pro active. See [Custom fields](/docs/pro/custom-fields/#importing-from-the-events-calendar-pro) |

The old plugin's detail blocks (date, venue, organizer, price…) are removed from the content of the copies, because Datelark's event page already shows those details. All your other blocks and text stay as they are.

## What is not copied

- **Tickets and RSVPs.** The dry run counts them. Keep your ticket plugin for events that sell tickets, and put the ticket page in **Event website**.
- **Settings and design** of the old plugin: views, colors, templates. You set these up with Datelark's blocks.
- **Community or submitted events workflows**, **filter bars**, **virtual event settings** and other add-on features. Datelark Pro has its own [filter bar](/docs/pro/filter-bar/) and [submission form](/docs/pro/submit-form/).

## Status reasons and hidden events

From version 1.4, the reason given for a cancelled or postponed event is copied to Datelark's [**Reason**](/docs/events/status/#say-why) field, and events hidden from event listings get [**Hide from lists**](/docs/events/visibility/#hide-an-event-from-lists).

If you imported with an older version, run the import again: copies you have not edited get both. Copies you edited stay as they are.

## Series pages

From version 1.9, each published series of The Events Calendar Pro becomes an [event series](/docs/events/event-series/) with the same name and address name, and its events are put in it. Series without events are copied too. Drafts are not.

The description of an event series holds text and links only. When the old page had images or other content, the report says so: you can add them to the **Event series** template, or to a page of your own.

If you imported with an older version, run the import again. It adds the series and puts your copied events in them, and changes nothing else in those events. Events you edited are left alone: the report names their series, so you can add them in the event editor.

## Recurring events

A recurring series from The Events Calendar Pro is copied as **one** Datelark event that keeps its [repeat rule](/docs/events/repeating/), such as *every two weeks on Monday*. A series with no end keeps getting new dates. Dates that were skipped or added in the old plugin become [skipped dates and extra dates](/docs/events/skip-and-extra-dates/).

Datelark does not take the saved rule on trust. It works out the rule's dates and compares them with every date the old plugin stored. If they do not match, the dates are copied one by one instead, so you never lose one. The dry run and the report have a **Repeating series** list that says which it was for each series:

| The list says | What it means |
| --- | --- |
| **Repeat rule kept** | The event has the same rule, with the skipped and extra dates it needed |
| **no repeat rule was saved** | The old series was a plain list of dates |
| **Datelark has no repeat rule like the one saved** | For example a rule that leaves out a pattern of days |
| **it has several repeat rules** | A Datelark event has one |
| **some dates were moved to another time on the same day** | A rule with a skipped day cannot also have a date on that day |
| **they do not follow the saved repeat rule closely enough** | More than 1 date in 10 differs with no reason saved, or more than 1 in 3 counting the skips and extras the old plugin lists |
| **older dates would no longer fit** | An event keeps at most 1,000 dates, and the rule's new dates would push out past ones |

Three things to check after the import:

- **Series without an end that kept only their dates.** They stop after the last copied date. The report says *This series repeats with no end date…*: open the event and set a repeat under **Repeat** so it keeps going.
- **One date changed by hand.** A date moved to another day in the old plugin is copied as a skipped date and an extra date. Its own title or text is not copied: use [Edit only this date](/docs/events/edit-one-date/).
- **Dates with another length.** All dates of a Datelark event last as long as the first. Dates that lasted longer or shorter are listed in the report; use [Edit only this date](/docs/events/edit-one-date/) to fix them.

A series keeps at most 1,000 dates: upcoming dates first, then the most recent past ones.

If you imported with Datelark 1.2 or older, run the import again: series you have not edited get their rule. Series you edited stay as they are.

## Events with several venues

The Events Calendar Pro lets an event have more than one venue. A Datelark event has one. From version 1.7, the copy gets the first venue that still exists, and a line such as *Also at: Online via Zoom* at the end of the event's text names the others. Private or draft venues are left out of the text and named only in the report.

The first scan says how many events this concerns, and the report lists them. If you imported with an older version, run the import again: events you have not edited get the line.

## Search titles and descriptions

Titles and descriptions you wrote for one event in **Yoast SEO** or **Rank Math** are copied, for search results and for social networks. So is the choice to hide an event from search engines (*noindex*). It works even if the SEO plugin is turned off during the import. The report shows how many events had them.

- Canonical addresses, SEO scores, schema, social images and redirects are **not** copied. They belong to the old pages.
- Texts can hold placeholders such as `%%title%%`, and they keep working. The report lists the ones that use the old plugin's categories or fields: change those in your SEO plugin.
- The **default** title and description your SEO plugin uses for a whole kind of content are settings, not part of an event. Set them for Datelark's events in the SEO plugin.
- Run the import again and a text you changed on the copy is kept.

## Before you start: a check from the command line (optional)

On a big or unusual site, `wp datelark tec-report` describes your old data (counts, versions, time zones, repeat shapes) without changing anything and without showing any titles or personal details. It is safe to share with Datelark's developer if you need help. See [WP-CLI commands](/docs/reference/wp-cli/).
