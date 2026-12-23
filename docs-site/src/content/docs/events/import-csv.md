---
title: "Import events from a CSV file"
description: "Add many events at once from a spreadsheet or another calendar: the columns, the dry run, importing again and undoing."
sidebar:
  order: 15
---

*From 1.4.*

If your events are in a spreadsheet, or another calendar can save them as a CSV file, you can add them all in one go. A dry run shows every event before anything is written, and each import can be undone.

Does your calendar export an `.ics` file? See [Import events from a calendar file](/docs/events/import-ics/).

Coming from The Events Calendar on this same site? Use [its own importer](/docs/switching/overview/) instead: it copies more.

You need the *import* permission, which administrators have.

## Import a file

1. Open **Datelark > Import** and stay on **From a file**. (**Tools > Import** leads there too.)
2. Click **Choose a CSV file or an .ics file**, or drop the file on the card. No file yet? **Download a template** gives you one with every column and two example events.
3. **Check the columns.** Each column of your file is listed with its first value and the field it goes to. Change any that is wrong, or choose **Leave out**.
4. Choose whether new events are **published** or **drafts**, and whether to **skip events that are over**. That is on at first. A repeating event with dates to come is not over.
5. Click **Start a dry run**. Refused rows come first, with their row number in the spreadsheet and the reason. Then every event, with what will happen to it.
6. Click **Import**. Keep the page open until the report appears.

If the page is closed halfway, come back to **Datelark > Import** and click **Continue**. No event is added twice.

In a spreadsheet program, save or download the sheet as **CSV** first. In Excel, choose **CSV UTF-8**, so accents and other letters come out right.

## Limits

- 5 MB and 5,000 events per file. Your host may allow less than 5 MB. Split a longer list into several files.
- Commas, semicolons and tabs between columns all work, and so do UTF-8, UTF-16 and older Windows files.
- The first row holds the column names.
- Pictures are not imported.

## The columns

Only **Title** and **Start date** are needed. Datelark also knows the column names of Google Calendar's and The Events Calendar's CSV files, so those are matched by themselves.

| Column | What to write |
| --- | --- |
| ID | Anything that is different for each event. It lets a later file [update the event](#import-the-same-file-again), even with a new title or date |
| Title | The name of the event |
| Start Date, End Date | `2027-03-04` is always clear. See [Dates](#dates) for others |
| Start Time, End Time | `19:00` or `7:00 PM` |
| All Day | `yes` or `no` |
| Time Zone | A name such as `Europe/Paris`. Empty means your site's time zone |
| Description, Excerpt | Text or simple HTML. Scripts are removed, and shortcodes and blocks do not run |
| Venue | The name. A web address here becomes the online link |
| Venue Address, Venue City, Venue Region, Venue Postcode, Venue Country | Used when the venue is new |
| Organizers, Categories, Tags | One or more names, with commas between them |
| Cost | Free text, such as `£15` or `Free` |
| Website, Online Link | Full addresses that start with `https://` or `http://` |
| Status | `scheduled`, `cancelled`, `postponed`, `moved online` or `sold out` |
| Status Reason | See [Say why](/docs/events/status/#say-why) |
| Featured | `yes` or `no` |
| Hidden from lists | `yes` or `no`. See [Hide an event from lists](/docs/events/visibility/#hide-an-event-from-lists) |
| Repeat Rule | An iCalendar rule, such as `FREQ=WEEKLY;COUNT=6` for six weeks in a row |
| Private | `yes` makes the event a draft, whatever you chose for the others |

Two more fields have no column in the template: **Currency symbol** and **Currency position**, for files that keep the symbol apart from the cost.

## Dates

`03/04/2027` is 3 April in some countries and March 4 in others. Datelark reads the whole file first: one date such as `25/04/2027` settles it for all. If nothing in the file does, the screen shows both readings of one of your dates and asks. It never guesses.

A date that cannot be read or does not exist, such as `31/04/2027`, is refused with its row number. So are years with two digits.

When something is left out of the file:

- **No time at all:** an all-day event.
- **A start time but no end time:** the event lasts one hour.
- **An end time before the start time, and no end date:** the event ends the next day.

The dry run says so next to each of these events.

## Venues, organizers and categories

They are found by name, and created when there is none. One you already have is only linked to the event: its address and other details are never changed. If the file gives another address for a venue you have, the dry run points it out.

New ones are published with your events. If you import **drafts**, the new venues and organizers are drafts too, and each is published by itself together with the first event that uses it.

## Import the same file again

Correct your file and import it again as often as you like:

- Events you have **not touched** since are brought up to date.
- Events you **edited** stay as you left them.
- Events that are not here yet are added.
- Events in the Trash stay there.

An event is recognized by its **ID**. Without one, by its title and start together, so an event with a new title or date then counts as another event. If you use several files, use an ID only once across all of them. Two rows with the same ID, or the same title and start, in one file: the second is refused.

A column that is not in the later file leaves that field as it is. An empty cell empties it. An event keeps its status, published or draft, unless the row is now marked private.

## Undo an import

**Past imports**, at the bottom of the screen, lists your last 20 imports. Older ones can no longer be undone.

Click **Undo import**, then **Delete these events**. The events are deleted for good. This removes the events that import **added**, and the venues, organizers, categories and tags it created that nothing else uses. It keeps:

- events you edited, or that have new comments, unless you tick the box for them;
- venues, organizers, categories and tags you had before.

**An event belongs to the import that added it.** If a second file updated it, undoing the second import leaves the event as it is. Undoing the first removes it.

Undoing a file never touches events copied from The Events Calendar, and the other way round.

## What happens to the file

The file is not kept in your Media Library or uploads folder. Its rows are held in the database while you work and deleted when the import is finished or you choose another file, and after a day at the latest.

## From the command line

`wp datelark import-file` does the same. See [WP-CLI commands](/docs/reference/wp-cli/#wp-datelark-import-file).
