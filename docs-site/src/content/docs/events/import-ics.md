---
title: "Import events from a calendar file (.ics)"
description: "Bring events over from Google Calendar, Outlook or Apple Calendar: how to export them, what is copied, repeating events and time zones."
sidebar:
  order: 16
---

*From 1.4.*

Google Calendar, Outlook, Apple Calendar and most other calendars can save their events as a calendar file, which ends in `.ics`. Datelark adds those events to your site. A dry run shows every event before anything is written, and each import can be undone.

This copies the events once. It does not follow the other calendar afterwards. To bring in later changes, export again and [import the new file](#import-the-calendar-again).

You need the *import* permission, which administrators have.

## Get the file

### Google Calendar

On a computer; the phone app cannot export.

- **One calendar:** under **My calendars**, point at the calendar and click **More > Settings and sharing**. Under **Calendar settings**, click **Export calendar**.
- **All your calendars:** click **Settings**, then **Import & export > Export**. This gives a `.zip` file. Unzip it first: there is one `.ics` file inside for each calendar.

You need the *Make changes and manage sharing* permission on a calendar that is not yours. More in [Google's help](https://support.google.com/calendar/answer/37111).

### Outlook

- **Classic Outlook for Windows:** open the calendar, select it, then **File > Save Calendar**. Under **More Options**, choose the dates and how much detail to save. More in [Microsoft's help](https://support.microsoft.com/en-us/outlook/export-an-outlook-calendar-to-google-calendar).
- **New Outlook, Outlook on the web and Outlook.com:** open **Settings > Calendar > Shared calendars**. Under **Publish a calendar**, choose the calendar and *all details*, then **Publish**. Open the **ICS** link to download the file. Anyone who has that link can see the calendar, so click **Unpublish** when you have the file.

### Apple Calendar on a Mac

Click the calendar's name, then **File > Export > Export**. Do not choose *Calendar Archive*: that file only works in Apple Calendar. More in [Apple's help](https://support.apple.com/guide/calendar/import-or-export-calendars-icl1023/mac).

## Import the file

1. Open **Datelark > Import** and stay on **From a file**.
2. Click **Choose a CSV file or an .ics file**, or drop the file on the card.
3. Choose whether new events are **published** or **drafts**, and whether to **skip events that are over**. A repeating event is over only when all its dates are.
4. Click **Start a dry run**. Refused events come first, with their line in the file and the reason. Then every event, with what will happen to it.
5. Click **Import**. Keep the page open until the report appears. If it is closed halfway, come back and click **Continue**.

The limits are the same as for a CSV file: 5 MB and 5,000 events, where each changed date of a repeating event counts as one.

## Check for private things first

A personal calendar holds more than a website should show. Look through the dry run before you import, or import as **drafts**.

- Events marked **private** or **confidential** always arrive as drafts.
- **Guests, the organizer's email address, attachments and reminders are never imported.** Neither are the separate meeting links calendars add for Zoom, Teams or Google Meet.
- A meeting link that somebody typed **in the description or the place** is kept, because it may be meant for visitors. The dry run says so next to the event.

## What is copied

| In the calendar | On your site |
| --- | --- |
| Title, start, end, all day | The same |
| Description | The description, with its line breaks. Scripts are removed |
| Place | The text before the first comma is the venue's name, the rest its address. A web address becomes the online link |
| Categories | Event categories, created when missing |
| Link | The event's website |
| Cancelled | The *cancelled* status |
| The status of an event in Datelark's own files | The same status, with the title as it was (from version 1.4.1) |
| Not confirmed (tentative) | A normal event, with a note in the dry run |

Venues and categories are found by name, as with [a CSV file](/docs/events/import-csv/#venues-organizers-and-categories).

## Repeating events

A repeating event stays one event with its repeat rule, and:

- **skipped and extra dates** are kept;
- **a date that was changed on its own** becomes a [change of that one date](/docs/events/edit-one-date/), tied to the series;
- **a date that was cancelled on its own** is skipped;
- **a change to "this and following" dates**, where the file has one, becomes a [change from that date on](/docs/events/change-later-dates/).

Some rules cannot be kept in Datelark, such as "every year in week 20". Their dates for the next two years are then saved one by one, and the dry run says so. They do not go on by themselves after that: import the file again later to add more.

When a changed date does not match any date of its series, it is refused with the reason. When the file has the changed date but not its series, it is added as an ordinary event.

## Time zones

Datelark never guesses a time zone.

- A zone named in the file is used, also when it has one of Outlook's own names, such as *W. Europe Standard Time*.
- **An unknown zone:** the event is refused, with the name.
- **Times without a zone** are read in the calendar's own zone if the file names one, and otherwise in your site's. The dry run says which.
- **Times in universal time (UTC)** are shown in the calendar's zone, or your site's. A *repeating* event in UTC stays in UTC. In a zone with summer time, its later dates would otherwise move by an hour.

## Import the calendar again

Export the calendar again and import the new file:

- Events you have **not touched** since are brought up to date, and so are their changed dates.
- Events and dates you **edited** stay as you left them, and so do dates you changed by hand.
- When a date is no longer changed in the calendar, it goes back to what the series says, unless you edited it here or it is over.
- An event that is no longer in the file stays on your site. Delete it yourself if it is off.

If a file holds the same event twice, the newest version is used and the other one is listed as refused.

[Undoing an import](/docs/events/import-csv/#undo-an-import) works as for a CSV file. It removes the changed dates and later parts the import added, and keeps those you made yourself.

## Files made by Datelark

A Datelark calendar feed or **Add to calendar** file has one entry for each date. Imported on another site, it gives the same dates, but each as an event of its own and not as one repeating event.

## From the command line

`wp datelark import-file calendar.ics` does the same. See [WP-CLI commands](/docs/reference/wp-cli/#wp-datelark-import-file).
