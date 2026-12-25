---
title: "Switch-over checklist"
description: "A step-by-step list to move a live site from The Events Calendar to Datelark without surprises."
sidebar:
  order: 5
---

Print this page or tick it off as you go.

## Before

- [ ] Back up the site (files and database).
- [ ] Update WordPress to 6.9 or newer and check PHP is 8.1 or newer (**Tools > Site Health > Info**).
- [ ] Install and activate Datelark. Keep The Events Calendar active.
- [ ] In **Settings > General**, check the **Timezone** is a city, not a UTC offset.

## Import

- [ ] **Datelark > Import**: read **What was found**, note the pages that still use the old calendar.
- [ ] Run the **dry run** and read **Worth a look**.
- [ ] Click **Import now**.
- [ ] Download the **report (CSV)**.
- [ ] Leave **Send old event addresses to the new pages** ticked.

## Check

- [ ] Open three or four copied events in the editor: dates, venue, organizers, cost, categories.
- [ ] Read **Repeating series** in the report, and open a repeating event: do **Next dates** match? Set a repeat on series with no end that kept only their dates.
- [ ] If you use Yoast SEO or Rank Math: open one event that had its own search title and check it is there. Set the plugin's default title for Datelark's events.
- [ ] Open the pages of a few venues and organizers. Their text and picture show as on your old site. If you changed them after the import, they stay hidden until you turn on **Show this text and picture on the page**.
- [ ] Check items listed in **Worth a look** (time zones, missing venues).
- [ ] Give categories a **Calendar color** (**Datelark > Categories**).

## Build the new pages

- [ ] Create your events page with the [Events page pattern](/docs/display/patterns/) or the [Event Calendar block](/docs/display/calendar-block/).
- [ ] In the importer's report, look at **Your old calendar address** and decide: the events list, or a page with a calendar.
- [ ] Change the pages the importer lists as needing a change. Pages it lists as working by themselves can stay as they are.
- [ ] Look through your widgets, theme files and page builder templates for old shortcodes: the importer checks pages and posts only.
- [ ] Update menu links if they pointed to old calendar views like `/events/month/`.
- [ ] Block theme: look at **Appearance > Editor > Templates > Single event** and adjust it if you like.

## Switch

- [ ] If you added events in The Events Calendar since the import, click **Run the import again**.
- [ ] Deactivate The Events Calendar (and its add-ons, except any ticket plugin you still use).
- [ ] Visit `/events/`, an old event address, an old category address and an old series address (`/series/…/`): they should show or lead to Datelark's pages.
- [ ] If addresses show "Page not found", go to **Settings > Permalinks** and click **Save Changes**.
- [ ] Clear any page cache (caching plugin, host or CDN).

## After

- [ ] People who subscribed to your old calendar keep getting your events by themselves. Give new subscribers the new address: `yoursite.com/events/feed/datelark-ics/`.
- [ ] After a few weeks without problems, click **Keep the import** and delete The Events Calendar.
