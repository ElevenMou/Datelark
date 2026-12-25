---
title: "Custom fields"
description: "Add your own event fields, show them on event pages, use them in blocks and in the filter bar."
sidebar:
  order: 7
---

Custom fields add your own details to events: an age range, a dress code, a language, the speaker's name. They show in the event editor, on event pages, in block bindings and in the filter bar.

## Create fields

1. Go to **Datelark > Custom fields**.
2. Click **Add field**.
3. Fill in:
   - **Label**: the name, for example *Audience*.
   - **Type** (see below).
   - **Description (optional)**: help shown under the field in the event editor.
   - **Choices**: for Dropdown and Checkboxes, one per line (up to 50).
   - **Show on event pages**: show the value in the Event Details block.
   - **Offer in the filter bar**: for Dropdown and Checkboxes, offer it as a filter.
4. Click **Save fields**.

Use **Move up** and **Move down** to set the order. Each field shows its **Key**, which stays the same when you rename the label.

You can have up to 50 fields.

## Types

| Type | For | Example |
| --- | --- | --- |
| **Text** | A short line | Speaker: *Dr Amina Haddad* |
| **Long text** | Several lines | What to bring |
| **Number** | A number | Minimum age: *12* |
| **Web address** | A link | Slides: *https://…* |
| **Dropdown** | One choice from your list | Language: *English* |
| **Checkboxes** | Several choices from your list | Accessibility: *Step-free access, Hearing loop* |

Changing a field's type later hides values that do not fit the new type; they are not deleted.

## Fill them in

In the event editor, a **Custom fields** panel appears in the **Event** tab of the sidebar, below Event details. Fill in what applies; empty fields are not shown on the site.

A [duplicate](/docs/events/duplicate/), a [date edited on its own](/docs/events/edit-one-date/) and the event made by [Change this and later dates](/docs/events/change-later-dates/) start with the same values. This needs Datelark Pro 1.0.2 and Datelark 1.4 or newer; with older versions, fill them in there.

## Show them

- **Event pages:** fields with **Show on event pages** appear as rows in the Event Details block, after the standard rows.
- **Anywhere:** connect a paragraph or heading to a field through block bindings (**Attributes** panel > **Datelark event** > your field). See [Single-field blocks](/docs/display/field-blocks/).
- **Filter bar:** Dropdown and Checkboxes fields with **Offer in the filter bar**. See [Filter bar](/docs/pro/filter-bar/).
- **Submit Event form:** visitors can fill in your fields when they send an event.

## Removing a field

Click **Remove** next to it, then **Save fields**. Values already stored on events are kept, so adding the field back with the same key brings them back.

## Importing from The Events Calendar Pro

If The Events Calendar Pro had **Additional fields**, the importer copies them into Datelark custom fields, with their values on each event, as long as Datelark Pro is active when you run the import. The old data is only read.
