---
title: "Submit Event form"
description: "Let visitors send you events from a form on your site, review them, and publish the good ones."
sidebar:
  order: 7
---

The **Submit Event Form** block lets visitors suggest events. Every event sent waits as **pending** until you review and publish it. Nothing appears on your site on its own.

## Set it up

1. Create a page, for example *Suggest an event*.
2. Add the **Submit Event Form** block (search *submit*).
3. In the block settings, under **Form**:
   - **Only logged-in users**: on to accept events only from people with an account on your site; others see a **Log in** link.
   - **Image size limit (MB)**: the largest image a visitor may upload (default 2 MB).
4. Publish the page.

## What visitors fill in

| Part | Fields |
| --- | --- |
| **The event** | Event title *, Description, Start date *, Start time (or **All day**), End date, End time, Category |
| **Where** | Venue (choose from your venues), or **Venue name** for a new place |
| **More details** | Your [custom fields](/docs/pro/custom-fields/), if any |
| **Image** | One JPEG, PNG, GIF or WebP picture |
| **About you** | Your name *, Your email * (not shown on the site) |

Fields marked * are required. If something is wrong, the form comes back with a list of problems at the top and each field's message, and keeps what was typed (except the image, which must be chosen again for safety).

After sending, visitors see *Thank you, your event was sent. We will check it and publish it soon.*

Times are read in your site's time zone.

:::caution[Update to Pro 1.0.3]
In Pro 1.0.2 and older, a visitor who made a mistake in the form, such as leaving out the start time, got *Page not found* instead of the list of problems, and lost what they had typed. Update to 1.0.3. If you use a page cache, empty it after the update, so visitors get the new form.
:::

## Review submitted events

1. You get an email for each event: *[Site name] New event to review: …* with a link. It goes to the address in **Settings > General > Administration Email Address**.
2. Go to **Datelark > All Events** and click the **Submitted** tab.
3. Open the event. A **Submitted by** box shows the sender's name and email, and when it was sent.
4. Check and complete the event (repeat, organizers, cost…), then **Publish**. Or move it to the Trash.

If the visitor typed a **new venue**, it is created as a **pending** venue. Publish it too in **Datelark > Venues**, or pick an existing venue instead, otherwise the event page shows no venue.

## Spam protection

The form stops most spam without a CAPTCHA:

- a hidden field that only robots fill in,
- forms sent within 5 seconds of loading are refused,
- each visitor can send 5 events per hour,
- every event waits for your review.

## Privacy

- The sender's name and email are stored with the event, never shown on the site, and used only to contact them about the event.
- To limit spam, a coded (hashed) form of the visitor's IP address is kept for one hour; it cannot be turned back into the address.
- **Tools > Export Personal Data** and **Tools > Erase Personal Data** include submitted events: erasing removes the name and email from them.
- **Settings > Privacy** offers a paragraph for your privacy policy explaining this.
