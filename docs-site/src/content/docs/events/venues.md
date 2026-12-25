---
title: "Venues"
description: "Create venues, pick them for events, and what visitors see about a venue."
sidebar:
  order: 11
---

A venue is a place where events happen. You create it once and pick it for every event held there.

## Add a venue while editing an event

1. In the **Event details** panel, under **Where and who**, click in **Venue**.
2. Start typing the name. Matching venues appear as you type, so this works with 5 or 5,000 venues.
3. Pick one, or, for a new place, choose **Add venue: …** with the name you typed. Datelark creates and publishes the venue straight away. If your role cannot publish venues (for example a Contributor), the venue is saved as a draft and the field says so; an editor must publish it in **Datelark > Venues** before it shows on the event page.

![Typing in the Venue field: matching venues are listed first, then the Add venue choice](../../../assets/screens/panel-venue.png)

After creating a venue this way, add its address: see below.

To remove the venue from the event, choose **No venue**.

## Manage venues

**Datelark > Venues** lists all venues. Click a name to edit it, or **Add New Venue** to create one.

*The Venue details panel is new in Datelark 1.2.*

In the venue editor, open the sidebar's **Venue** tab and find the **Venue details** panel:

| Field | Example |
| --- | --- |
| **Address** | *12 Park Lane* |
| **City** | *Casablanca* |
| **State or region** | *Casablanca-Settat* |
| **Postcode** | *20250* |
| **Country** | *Morocco* |
| **Phone** | *+212 5 22 00 00 00* |
| **Website** | *https://citypark.example* (must start with `https://`) |
| **Map position** (from 1.5) | *33.5931, -7.6203*, or a map link, see below |

Fill in what you know and click **Save**. The title is the venue's name. The content area and featured image show on [the venue's page](#the-venues-page), not on event pages. To keep them to yourself, turn off **Show this text and picture on the page** in the panel.

![The Venue details panel in the venue editor, with address, phone and website filled in](../../../assets/screens/venue-details.png)

Fill in the address as fully as you can: it shows on event pages, goes into calendar files, and Google needs it to show your events in search results.

## Add a map

*New in Datelark 1.5.*

Give a venue a map position once, and every event held there gets a **Show map** link that opens a map in the page. You need no key and no account.

From version 1.8, a venue with only an address has a **Show map** link as well. It opens Google Maps in a new tab and looks the address up there. Check that it finds the right place: Google decides what it shows.

1. Find the place on [openstreetmap.org](https://www.openstreetmap.org) or in Google Maps. From version 1.8, the **Find on the map** link next to **Map position** looks up the address you filled in.
2. Copy the address from your browser's address bar. On OpenStreetMap, right-click the exact spot and choose **Show address** first, or zoom in until the spot is in the middle.
3. Paste it in **Map position** in the venue editor. The link turns into two numbers, the latitude and the longitude.
4. Click **Save**.

You can also type the numbers yourself, latitude first, with a point for decimals: *33.5931, -7.6203*.

![The Map position field, below the phone and website of a venue](../../../assets/screens/venue-map-position.png)

- **Short links** (such as *maps.app.goo.gl*) do not hold the position. Open the short link in your browser, then copy the long address it leads to.
- **Directions links** go from one place to another, so they are refused. Open the place itself.
- Datelark only reads the text of the link. It never opens it.
- To remove the position, empty the field. If the venue has an address, **Show map** then opens Google Maps.

**Datelark > Venues** has a **Map position** column that shows which venues have one. Venues copied from The Events Calendar keep the position they had there.

## What visitors see

On the event page, the **Venue** row shows the venue's name and, when the venue has one, its address on the next line, with a **Get directions** link that opens Google Maps (from 1.3). A venue with a map position also has a **Show map** link (from 1.5): the map opens in the page when a visitor clicks it. A venue with only an address has that link from 1.8, and it opens Google Maps in a new tab. The venue's **phone** and **website** have rows of their own when they are filled in (from 1.3). You can hide each of these: see [Event Details block](/docs/display/details-block/#hide-the-directions-link-phone-or-website). The **Event Venue** and **Event Venue Address** blocks place them anywhere in your design.

From version 1.10, the venue's name is a link to its own page.

## The venue's page

*New in Datelark 1.10.*

Every published venue has a page at `/venue/venue-name/`. It shows:

- the name, the featured image and the text you wrote in the editor;
- the address with **Get directions** and **Show map**, the phone and the website;
- the upcoming events held there, ten to a page, and a **Past events** link when there are any.

Events that are drafts, have a password or are hidden from lists do not show there. With a password on the venue itself, its details and events show once a visitor types it.

In a block theme you can change the layout in **Appearance > Editor > Templates > Venue**. If a page of your site already has the same address, your page shows instead, and event pages do not link the name. See [Event pages and addresses](/docs/display/addresses/).

A venue with no text and no upcoming events is kept out of search engines and your sitemap until it has one of them.

### Texts from before version 1.10

Before version 1.10, the text and featured image of a venue showed nowhere, so you may have kept notes there. The update does not publish them:

- A venue that already had a text or picture keeps them hidden. Its page shows everything else. The editor says so at the top.
- A venue copied from The Events Calendar shows its text and picture, as it did on your old site. If you changed them after the import, they are hidden too.
- A venue you add from now on shows them.

To show or hide them, open the venue, turn **Show this text and picture on the page** on or off in the **Venue details** panel, and click **Save**. While they are hidden, they are also left out of feeds, search results, the public REST API and what Yoast SEO, Rank Math and similar plugins tell search engines and social sites. A description you wrote yourself in Yoast SEO or Rank Math still shows. The image file itself stays in your media library, where anyone with its address can open it.

A hidden text counts as no text for the rule above about search engines.

Search engines get the venue's name and address in the event data, which Google needs to show an event in its results.

## Deleting a venue

Moving a venue to the Trash removes it from the event pages that used it; the events themselves are not changed. Restore it from the Trash to bring it back.
