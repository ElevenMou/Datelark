---
title: "Privacy"
description: "What Datelark stores, what it sends, and the text for your privacy policy."
sidebar:
  order: 2
---

## The free plugin

- **Stores no personal data about visitors.** No accounts, no forms, no logs.
- **Sets no cookies.**
- **Loads nothing from outside your site** when a page opens: no outside scripts, fonts or images.
- **Contacts no outside server.**
- **Feeds only contain published events.** Drafts, private, scheduled and password-protected events are never included.

The "Add to calendar" and "Subscribe" links are plain links. Nothing is sent to Google, Microsoft or Apple when a page loads. When a visitor **clicks** one, their browser opens that service, which receives the event or feed address. Apple Calendar links and .ics files open the visitor's own app and send nothing to Apple.

The **Get directions** link on event and venue pages works the same way: only when a visitor clicks does their browser open Google Maps, which receives the venue's name and address, or its map position.

The **Show map** link (from 1.5) loads a map from **OpenStreetMap** in the page, only when a visitor clicks it. OpenStreetMap then receives the visitor's IP address, the venue's position, your site's address and what a browser sends to any website. It may set a cookie of its own that lasts one hour. See its [privacy policy](https://osmfoundation.org/wiki/Privacy_Policy). From 1.8, a venue with an address but no map position has the same link, and it opens **Google Maps** in a new tab. Google then receives the venue's name and address, and nothing before the click. If you do not want these links, turn **Show map** off in the [Event Details block](/docs/display/details-block/#map).

The **Get Pro** page in the dashboard (administrators only) has a button that opens the Freemius checkout in a new tab. Nothing is sent from your site.

## Your privacy policy

Go to **Settings > Privacy** and open the **Policy Guide**. Datelark offers a suggested paragraph:

> Our events calendar does not store any information about you. Its calendar feed only lists events we have published.
>
> Next to our events you will find "Add to calendar" and "Subscribe" links for Google Calendar, Outlook.com and Apple Calendar. Nothing is sent to these services when you view a page. Only when you click one of these links does your browser open that service, which then receives the address of the event or calendar, along with the information your browser sends to any website. Their own privacy policies apply from then on.
>
> Event pages can have a "Get directions" link. Only when you click it does your browser open Google Maps, which then receives the name and address of the venue, along with the information your browser sends to any website. The privacy policy of Google applies from then on.
>
> Event pages can have a "Show map" link. Only when you click it does your browser load a map from OpenStreetMap, which then receives your IP address, the position of the venue, the address of our website, and the other information your browser sends to any website, and may set a cookie. The privacy policy of the OpenStreetMap Foundation applies to it. For some venues the link opens Google Maps in a new tab instead, which then receives the name and address of the venue.

The paragraph about the map is there from 1.5, and its last sentence from 1.8. If your policy already has the paragraph, add that sentence.

Copy the text into your policy and adjust it.

## Datelark Pro

- The **Submit Event form** stores the sender's name and email with the event, and a hashed form of their IP address for one hour. Export and erase work through **Tools > Export Personal Data** and **Erase Personal Data**. See [Submit Event form](/docs/pro/submit-form/#privacy).
- **License checks** go to Freemius: when you activate a license, Freemius receives the license key, site address, WordPress, PHP and plugin versions, and the administrator's name and email.

Pro adds its own paragraph to **Settings > Privacy**.
