---
title: "\"Add to calendar\" buttons"
description: "Let visitors save an event in Google Calendar, Outlook, Apple Calendar and other apps."
sidebar:
  order: 1
---

Every upcoming date gets four ways to land in a visitor's own calendar:

| Button | Opens |
| --- | --- |
| **Google Calendar** | Google Calendar in the browser, with the event filled in, ready to save |
| **Outlook (Microsoft 365)** | Outlook on the web for work and school accounts (*New in 1.2*) |
| **Outlook.com** | Outlook on the web for personal Microsoft accounts (Hotmail, Live, Outlook.com) (*New in 1.2*) |
| **Download .ics** | A calendar file. Opening it adds the event to Apple Calendar, Outlook on Windows or Mac, Thunderbird and almost any other calendar app |

The event arrives with its title, date and time (at the right moment in the visitor's own time zone), place and address, a short description and a link back to the event page. When it is postponed, moved online or sold out, the title says so (from version 1.4.1), for example *Sold out: Jazz night*.

## Where the buttons appear

- In the **Add to calendar** row of the [Event Details block](/docs/display/details-block/), on every event page.
- Wherever you place the **Add to Calendar Buttons** block (see [Single-field blocks](/docs/display/field-blocks/)).

![The Add to calendar row on an event page, with four links](../../../assets/screens/event-featured.png)

They are only shown for dates that have not ended.

On the page of one date of a repeating event, the buttons add **that date**. To get every date at once, visitors should [subscribe](/docs/calendar-apps/subscribe-feeds/) instead.

## Hide the buttons

- On the Event Details block: turn off **Show "Add to calendar" links** in its settings.
- To remove one of the four buttons from the Add to Calendar Buttons block, select it and delete it.
- Developers can change the links with the `datelark_calendar_links` filter, or hide the row everywhere, also in classic themes, with `datelark_show_calendar_links`.

## Which button should my visitors use?

A short guide you can copy to your site:

> - **On an iPhone, iPad or Mac:** tap **Download .ics**, then **Add to Calendar**.
> - **With Gmail or an Android phone:** use **Google Calendar**.
> - **With a work or school Microsoft account:** use **Outlook (Microsoft 365)**.
> - **With Hotmail, Live or Outlook.com:** use **Outlook.com**.
> - **Anything else:** **Download .ics** and open the file.

## Privacy

The buttons are plain links. Nothing is sent to Google or Microsoft when a page loads; only when a visitor clicks does their browser open that service with the event's details. See [Privacy](/docs/seo-privacy/privacy/).
