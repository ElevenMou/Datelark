---
title: "Changing one date of a series"
description: "Change the time, venue, status or text of a single date of a repeating event, without touching the others."
sidebar:
  order: 6
---

Sometimes one date of a repeating event is different: it moves to another room, starts later, has a guest speaker or is cancelled. **Edit only this date** handles that.

If every date from a certain day on is different, use [Change this and later dates](/docs/events/change-later-dates/) (from 1.4).

## Edit one date

1. Open the repeating event and save it if you have unsaved changes. (The button only shows on a saved event; otherwise the panel says *Save the event first to edit a single date or to change later dates.*)
2. In **Next dates**, click **Edit only this date** next to the date.
3. Datelark makes a copy of the event for that date and opens it in the editor, as a **draft**. A blue note at the top of the panel says *This is the … date of "…". Changes here affect only this date.*
4. Change what you need: title, text, time, venue, status, image, anything.
5. Click **Publish**.

While the copy is a draft, visitors still see the normal date. Once it is published, it replaces that date everywhere: calendars, lists and feeds. The date's old page address sends visitors to the new page.

![The panel of a one-date copy, with the blue note that says which date and which event it belongs to](../../../assets/screens/panel-one-date.png)

The one-date copy cannot repeat; the Repeat part of the panel is replaced by the note.

If the event starts [more than once that day](/docs/events/skip-and-extra-dates/#days-with-more-than-one-time), the copy replaces all the times of the day.

## Find and manage edited dates

- On the main event, the **Edited dates** list shows every date you changed, with **Open** to edit it. A draft shows *(draft, not shown yet)*.
- From a one-date copy, the **Open the whole series** link in the note goes back to the main event.

## Undo a one-date change

Move the one-date copy to the Trash (or set it back to Draft). The normal date of the series comes back.

## What happens when you change the series later

- Changes to the main event (title, text, venue, times) do **not** reach dates you edited on their own. Those keep what you gave them.
- Moving the main event to the Trash also moves its edited dates to the Trash. Restoring it restores them too. Edited dates that belong to a [later event that took over](/docs/events/change-later-dates/) stay.

## Cancel just one date

1. Click **Edit only this date** on that date.
2. In the copy, set **Status** to **Cancelled**.
3. Publish.

Visitors see the date crossed out with a *Cancelled* label, and calendar apps that subscribe to your feed mark it as cancelled. This is clearer than skipping, which removes the date without a word.
