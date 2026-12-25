---
title: "Subscribe feeds"
description: "Let visitors follow all your events, one category or one series, in their calendar app, with automatic updates."
sidebar:
  order: 2
---

"Add to calendar" saves one date. **Subscribing** adds your whole calendar to the visitor's app, and keeps it up to date: new events appear, changed times move, cancelled events are marked.

## The Subscribe menu

The Event Calendar and Upcoming Events blocks show a **Subscribe to calendar** menu underneath (turn it off with **Show subscribe links**). It offers:

| Link | For |
| --- | --- |
| **Google Calendar** | Adds the feed to Google Calendar |
| **Apple Calendar** | Opens Calendar on iPhone, iPad or Mac, which asks to subscribe |
| **Outlook (Microsoft 365)** | Work and school Microsoft accounts |
| **Outlook.com** | Personal Microsoft accounts |
| **Feed address** with a **Copy feed address** button | Any other app: paste the address where it asks for "a calendar from the internet" or "a subscribed calendar" |

![The Subscribe to calendar menu, open, with links for each calendar app and the feed address](../../../assets/screens/subscribe-menu.png)

## Which feed a block offers

- A block showing **all** categories, or several, offers the feed of **all events**.
- A block showing exactly **one** category offers **that category's** feed.
- An Upcoming Events block showing exactly **one** [event series](/docs/events/event-series/) offers **that series'** feed (from 1.9).

The calendar appears in the visitor's app under your site's name, or *Site name: Category* for the feed of a category or series.

## Feed addresses

- All events: `yoursite.com/events/feed/datelark-ics/`
- One category: `yoursite.com/event-category/category-name/feed/datelark-ics/`
- One series: `yoursite.com/event-series/series-name/feed/datelark-ics/`

You can share these addresses anywhere, for example in a newsletter.

## What a feed contains

- Every **published** event date from **30 days ago to 12 months ahead**, up to 500 dates.
- Each date with its title, time (exact moment, correct in every time zone), place, description and a link to its page.
- From version 1.4.1, the [status](/docs/events/status/) before the title when an event is cancelled, postponed, moved online or sold out, for example *Cancelled: Yoga class*.
- Never drafts, private, scheduled or password-protected events.

## How often apps update

The feed asks apps to check again every **6 hours**. Each app decides for itself, though:

- **Apple Calendar** follows the setting you choose when subscribing (every hour, day, week…).
- **Outlook** usually checks every few hours.
- **Google Calendar** checks on its own schedule, which can take **12 to 24 hours** or more. This is a Google limit; nothing on your site can speed it up.

So a change you make now can take a while to show in a visitor's app. The event page on your site is always up to date.

## People who subscribed with The Events Calendar

If you [switched from The Events Calendar](/docs/switching/redirects/#old-subscribe-links), people who subscribed to your calendar back then keep getting your events. Their old address is sent to the matching Datelark feed.

## Testing your feed

Open the feed address in a browser. You should get a file download (or text starting with `BEGIN:VCALENDAR`). If you get "Page not found", see [Troubleshooting](/docs/help/troubleshooting/).
