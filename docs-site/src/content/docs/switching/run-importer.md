---
title: "Run the importer"
description: "The importer screen step by step, from the dry run to the report."
sidebar:
  order: 2
---

Open the importer from **Datelark > Import** or **Tools > Import > The Events Calendar to Datelark**. Both open the same screen. From 1.4 the screen has two tabs: this importer is under **From The Events Calendar**. You need to be an administrator.

If The Events Calendar's data is found, a notice on Datelark's screens says *Events from The Events Calendar were found on this site* with a **Copy them into Datelark** link. Click **Hide this notice** if you do not want it.

## 1. What was found

The screen first shows what is on your site:

- how many events (upcoming and past), repeating series, venues, organizers and categories, and (from 1.9) event series pages;
- how many tickets or RSVPs (these will not be copied);
- **Pages that still show the old calendar**: pages and posts holding The Events Calendar's blocks or shortcodes, in two lists. Some **keep working by themselves**, because Datelark answers the old shortcode. The others **need a change** before you turn the old plugin off, and the list says why. See [Old calendar blocks and shortcodes](/docs/switching/redirects/#old-calendar-blocks-and-shortcodes).

![The import screen listing the events, venues and organizers it found, with a Start a dry run button](../../../assets/screens/import-found.png)

## 2. Dry run

Click **Start a dry run**. Datelark goes through everything and works out what it would do, **without writing anything**. A progress bar shows *Checked … of … items*.

When it says *Dry run done. Nothing was written.*, the table shows each item and **What happens** to it:

| What happens | Meaning |
| --- | --- |
| **New copy** | Will be created |
| **Copy updated** | Was copied before and will be refreshed |
| **Already copied, no change** | Nothing to do |
| **Kept your changes** | Was copied before, you edited the copy, so it is left alone |
| **Uses the one you already have** | A Datelark category or event series with the same address name exists and will be used. Before 1.9 this read *Uses your existing category* |
| **Skipped** | Cannot be copied (the reason is shown) |

Under the table, **Repeating series** says for each series whether its repeat rule is kept, or why only its dates are copied. See [Recurring events](/docs/switching/overview/#recurring-events). If you use Yoast SEO or Rank Math, a line says how many events get their search title and description copied. From 1.5, another line says how many venues have no map position; you can [add one](/docs/events/venues/#add-a-map) to each. From 1.8, those with an address have a link to Google Maps until then.

The **Worth a look** list flags items to check afterwards, such as a time zone that was not a named zone, a series with no end that keeps only its dates, or a deleted venue.

![The dry run table: every item with what will happen to it, and a note about a time zone](../../../assets/screens/import-dry-run.png)

## 3. Import

Click **Import now**. Datelark copies in this order: categories, event series, venues, organizers, then events, in small batches so it never times out. Keep the page open until it says *Import done.*

If the page is closed or the connection drops, come back to the importer: it says *An import was stopped before it finished.* Click **Continue** and it picks up where it stopped.

The copies are published like the originals: published events stay published, drafts stay drafts.

## 4. Report

The **Report** lists every item and what happened to it, with the same **Repeating series** list and links to edit the new events. Click **Download the report (CSV)** to keep it or open it in a spreadsheet. Very long reports show the first items on screen and the rest in the CSV.

![The import report with links to the new events, the redirects box and the Keep the import and Undo import buttons](../../../assets/screens/import-report.png)

## 5. Redirects

The box **Send old event addresses to the new pages (permanent redirects)** is ticked by default. Keep it ticked. It takes effect once The Events Calendar is turned off. See [Old addresses and redirects](/docs/switching/redirects/).

From version 1.8, **Your old calendar address** says where the old calendar's own address will lead, and can make a page with a calendar for it. See [The old calendar's own address](/docs/switching/redirects/#the-old-calendars-own-address).

## 6. Next steps

The screen ends with the next steps:

- *Check a few of the new events.*
- *Deactivate The Events Calendar by hand when you are happy. Datelark never turns it off or deletes it.*
- *Run the import again at any time: new old events are added, untouched copies updated, and your edits kept.*

Then choose:

- **Keep the import**: you are happy. The import can then no longer be undone (your events are now simply Datelark events).
- **Undo import**: see [Undo an import](/docs/switching/undo/).
- **Run the import again**: copies events added in The Events Calendar since.

## Running it again

While both plugins are active, you can keep using The Events Calendar and run the import again before the final switch. Each run:

- adds events that are new in The Events Calendar,
- updates copies you have not edited, including series that an older version of Datelark copied without their repeat rule,
- keeps copies you edited, untouched.

## Big sites

For thousands of events, the command line is faster and cannot time out: `wp datelark import-tec`. See [WP-CLI commands](/docs/reference/wp-cli/).
