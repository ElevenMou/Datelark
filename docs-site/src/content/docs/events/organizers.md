---
title: "Organizers"
description: "Add the people or groups who run your events."
sidebar:
  order: 12
---

An organizer is a person, club or company that runs an event. An event can have several.

## Add organizers while editing an event

1. In the **Event details** panel, under **Where and who**, click in **Organizers**.
2. Type a name. Pick an existing organizer, or choose **Add organizer: …** to create a new one. It is published straight away, or saved as a draft if your role cannot publish organizers.
3. Repeat to add more. Each chosen organizer shows below the field with a **Remove** button.

![Two chosen organizers listed under the Organizers field, each with a Remove button](../../../assets/screens/panel-organizers.png)

## Manage organizers

**Datelark > Organizers** lists all organizers. Click a name to edit it, or **Add New Organizer** to create one. *The Organizer details panel is new in Datelark 1.2.*

In the organizer editor, the **Organizer details** panel in the sidebar has:

| Field | Notes |
| --- | --- |
| **Phone** | As you want it shown |
| **Email** | Must look like *name@example.com* |
| **Website** | Must start with `https://` |

The title is the organizer's name. The content area and featured image show on [the organizer's page](#the-organizers-page). To keep them to yourself, turn off **Show this text and picture on the page** in the panel.

![The Organizer details panel in the organizer editor, with phone, email and website filled in](../../../assets/screens/organizer-details.png)

## What visitors see

On the event page, the **Organizer** row (or **Organizers** when there are several) lists their names. The **Event Organizer** block places them anywhere in your design.

From version 1.10, each name is a link to the organizer's own page. The phone and email are not shown on event pages. Search engines get each organizer's name, and its website when it has one.

A draft or trashed organizer is not shown.

## The organizer's page

*New in Datelark 1.10.*

Every published organizer has a page at `/organizer/organizer-name/` with its name, featured image, text and website, its upcoming events, and a **Past events** link when there are any. In a block theme you can change the layout in **Appearance > Editor > Templates > Organizer**.

A page with no text and no upcoming events is kept out of search engines and your sitemap until it has one of them.

A text or picture you gave an organizer before version 1.10 stays hidden until you turn on **Show this text and picture on the page** in the **Organizer details** panel. It works [as for venues](/docs/events/venues/#texts-from-before-version-110).

### Phone and email

They are often a person's own, so visitors do not see them until you say so. In the **Organizer details** panel, turn on **Show phone and email to visitors**. It is off for every organizer, also for those copied from The Events Calendar. The email address is written in a way that many address collectors cannot read.
