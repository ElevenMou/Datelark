---
title: "Event data for Google"
description: "How Datelark describes your events to search engines, and how it works with Yoast SEO and Rank Math."
sidebar:
  order: 1
---

Google can show events in its results, with date, place and a link, when the page describes them in a standard format (schema.org *Event*). Datelark adds this description to every event page automatically. You do nothing.

## What is included

For each date page:

| Information | From |
| --- | --- |
| Name, description, image | The event's title, excerpt and featured image |
| Start and end, with time zone | The date |
| Status | Scheduled, cancelled, postponed, moved online |
| Place | The venue's name, address, page (from 1.10) and website; or *online* with the meeting link; or both for hybrid events |
| Organizer | Organizers' names, pages (from 1.10) and websites |
| Offer | The price read from **Cost**, the **Event website** as ticket link, and *sold out* when the status says so |

## Repeating events

Each **date** is described on its own page (`/events/yoga/2027-03-14/`), so Google can show the right date. The main page of a series does not repeat the description.

## With an SEO plugin

- **Yoast SEO**: the event joins Yoast's own data graph, as one piece, instead of a second block.
- **Rank Math**: the event joins Rank Math's data, unless Rank Math already describes an Event on that page (for example with its own Event schema), in which case Datelark steps back.
- **Others or none**: Datelark prints the description itself.

So your pages never describe the same event twice.

## Check it

Paste an event date's address in Google's [Rich Results Test](https://search.google.com/test/rich-results). It should find one **Event**. Warnings about optional fields (like *performer*) are fine.

## Help Google show your events

- Give venues a full address.
- Add a featured image to events.
- Fill in **Cost** with a currency (*€10*, *Free*).
- Keep cancelled events with the **Cancelled** status instead of deleting them.

Google decides by itself whether to show an event; correct data makes it possible, not certain.
