---
title: "Changelog"
description: "What changed in each version of Datelark and Datelark Pro."
sidebar:
  order: 5
---

## Datelark (free)

### 1.12.0

- **New:** an [open layout](/docs/display/calendar-block/#layout) for the calendar. The search and the views share one bar, a **Today** button sits beside the arrows, and the List view has month headings, a column for the date, and each event's photo, address and a short text. New calendars have it. Calendars you already have stay as they are until you change **Layout**.
- **Better:** the [switch with an AI agent](/docs/switching/ai-agent/) gives you a few old and new event links to compare, and its counts no longer mix up repeating events and event series.
- **Better:** the [calendar page](/docs/switching/redirects/#the-old-calendars-own-address) made after a switch is wide, if your theme allows it, and opens in the same view as your old calendar.

### 1.11.0

- **New:** an AI agent such as Claude or ChatGPT can [do the switch from The Events Calendar with you](/docs/switching/ai-agent/), or add the events of a CSV or `.ics` file. It uses the same importer, with a dry run first and an undo.
- Only administrators can let an agent do this, and Datelark opens no connection by itself.

### 1.10.0

- **New:** every [venue](/docs/events/venues/#the-venues-page) and [organizer](/docs/events/organizers/#the-organizers-page) has a page of its own, with its text and picture, its upcoming events and a link to its past ones. Event pages link to them.
- **Your notes stay private:** a text or picture you gave a venue or organizer before this version [is not on its page until you say so](/docs/events/venues/#texts-from-before-version-110). Those copied from The Events Calendar show, as they did there.
- **New:** [**Show phone and email to visitors**](/docs/events/organizers/#phone-and-email) for each organizer. Off until you turn it on.
- **New:** old venue and organizer addresses from The Events Calendar [lead to the copied venue or organizer](/docs/switching/redirects/).
- **New:** venue and organizer pages with no text and no upcoming events stay out of search engines, and the [event data for Google](/docs/seo-privacy/google-event-data/) has the address of the others.
- **Changed:** the public [REST API](/docs/reference/rest-api/) no longer gives out the phone number and email address of organizers, nor a text or picture that is not shown.

If you use a page cache, empty it after the update.

### 1.9.0

- **New:** [event series](/docs/events/event-series/). Put different events that belong together, such as a course or a festival, on a page of their own, with a description, past events and a subscribe feed.
- **New:** the event page has a **Part of** row that links to the event's series.
- **New:** the [Upcoming Events block](/docs/display/upcoming-block/) and the [shortcode](/docs/display/shortcodes/) can list chosen series.
- **New:** the importer copies the [series pages](/docs/switching/overview/) of The Events Calendar Pro, and their old addresses lead to the new pages. If you imported before, run the import again.
- **New:** makes the day, time and series filters of Datelark Pro 1.1.0 possible.

If you use a page cache, empty it after the update.

### 1.8.1

- **Fixed:** an event that starts [more than once on a day](/docs/display/addresses/#one-page-per-date) now has a page for each time. They used to share one page, which showed the first time only. No address changes: the first time keeps the address of the day.
- **Fixed:** the page of such an event links to the other times that day, and **Next dates** shows the times.
- **Fixed:** calendar apps that subscribe to your feed could show only one of the times of a day.
- **Fixed:** old addresses from The Events Calendar that end in a number, such as `/event/yoga/2027-03-14/2/`, [lead to the right time](/docs/switching/redirects/).
- **Fixed:** with Datelark Pro, the calendar's **Week** and **Photo** links keep the filter you chose.
- The editor says when [skipping or editing a date](/docs/events/skip-and-extra-dates/#days-with-more-than-one-time) affects several times.

If you use a page cache, empty it after the update.

### 1.8.0

- **New:** the calendar's [List view](/docs/display/calendar-block/#the-list-view) can show the next events, 10 to a page, instead of one month. New calendars do. Calendars you already have keep one month until you change **List shows**.
- **New:** a venue with an address but no map position has a [**Show map** link](/docs/display/details-block/#map) that opens Google Maps in a new tab. The venue editor has a **Find on the map** link.
- **New:** after a switch, the [old calendar's own address](/docs/switching/redirects/#the-old-calendars-own-address), such as `/events2/`, leads to the events list. The importer can also make a page with a calendar there.
- **Fixed:** in the Day view, *Next day with events* could lead to an empty day when an event ended at midnight.

Event pages of venues with an address show the new link right after the update. To hide it, turn off **Show map** in the Event Details block. If you use a page cache, empty it.

### 1.7.0

- **New:** on phones, the calendar's Month view is a [small grid with dots](/docs/display/calendar-block/#on-phones). Tap a day to see its events below. The long list is still there as the List view.
- **Changed:** in the [Month view](/docs/display/calendar-views/#month), events that run on from an earlier day come last in the day.
- **Changed:** the Upcoming Events list shows the whole featured image instead of cutting it.
- **Fixed:** the importer names the [other venues](/docs/switching/overview/#events-with-several-venues) of an event that has more than one. Run the import again to add them to events you have not edited.
- **Fixed:** the importer's first scan counted too few upcoming events when a series had started in the past.

If you added your own CSS for the calendar on phones, check it after the update. If you use a page cache, empty it.

### 1.6.0

- **New:** the Upcoming Events block can show [day numbers and month headings](/docs/display/upcoming-block/#day-numbers-and-month-headings) in the List layout, like a wall calendar. It is off unless you turn it on.
- **Fixed:** the Twenty Twenty-One theme stretched event images in the list.

If you use a page cache, empty it after the update.

### 1.5.2

- **Fixed:** a page of your own at [`/events/`](/docs/display/addresses/#if-events-is-already-used) opens there. Datelark's list used to take its place. If you have such a page and want the list back, change the page's address.
- **Fixed:** pages under it, such as `/events/hall-rental/`, open instead of *Page not found*.
- **Fixed:** an event that [starts and ends at the same time](/docs/events/dates-and-times/#events-without-an-end-time) shows one time.
- The [Upcoming Events](/docs/display/upcoming-block/) list and the [Day view](/docs/display/calendar-views/#day) show the start of the description of an event without an excerpt. **Show excerpt** turns it off in the list.
- The [calendar](/docs/display/calendar-views/) writes the month first when your site's date format does, such as *Wednesday, February 3*.
- Classic themes show an event's categories on its page. The [Event Details block](/docs/display/details-block/) has a **Show categories** setting.

If you use a page cache, empty it after the update.

### 1.5.1

- **Fixed:** in Chrome and Firefox, the [map on event pages](/docs/events/venues/#add-a-map) showed *Access blocked* instead of the map. If you use a page cache, empty it after the update.

### 1.5.0

- **New:** a [map on event pages](/docs/events/venues/#add-a-map), for venues with a map position. It comes from OpenStreetMap and loads only after a visitor clicks **Show map**.
- **New:** event pages link to the [previous and next event](/docs/display/event-navigation/), by date. If you changed the *Single event* template yourself, [add the block](/docs/display/event-navigation/#add-it-to-a-template-you-changed) to it.
- **New:** a [**Go to date**](/docs/display/calendar-block/#go-to-date) field above the Event Calendar. It is on for new blocks and off for calendars you already use.
- **New:** the Upcoming Events block can [show repeating events once](/docs/display/upcoming-block/#repeating-events), with the next date and how the event repeats.
- The [events page](/docs/getting-started/events-page/) and category pages say how an event repeats.
- [**Get directions**](/docs/display/details-block/) also shows for a venue with a map position but no address.
- **Fixed:** two sites on the same database server with the same table prefix could block each other's imports, and slow down saving an event.
- **Fixed:** in right-to-left languages such as Arabic, the arrows above the Event Calendar pointed the wrong way.

### 1.4.2

- **Fixed:** on WordPress 6.9, 7.0 and 7.1, changing the month, the day or the view of the [Event Calendar](/docs/display/calendar-block/) emptied the calendar until the page was loaded again. The same happened when searching in a calendar or in the [Upcoming Events list](/docs/display/upcoming-block/). WordPress 7.2 was not affected. If you use a page cache, empty it after the update.

### 1.4.1

- **Fixed:** people who [subscribed to your calendar with The Events Calendar](/docs/switching/redirects/#old-subscribe-links) keep getting your events after the switch. Its old calendar addresses now lead to the matching Datelark feed or .ics file.
- **Fixed:** old category addresses that end in a view or a date, such as `/events/category/music/list/`, lead to the category.
- **Fixed:** postponed, moved online and sold out events are [labelled](/docs/events/status/) in every calendar view and in the Upcoming Events list. Only cancelled events are crossed out.
- Calendar apps show the status before the title, for example *Postponed: Summer fair*.
- **Fixed:** the [Upcoming Events list](/docs/display/upcoming-block/#what-it-lists) shows the last day of an event over several days.
- **Fixed:** calendars and lists show the [time zone](/docs/events/time-zones/#what-visitors-see) of an event that is not in your site's own zone.
- **Fixed:** password-protected events are left out of the events page, category pages and RSS feeds.
- The [occurrences REST route](/docs/reference/rest-api/) returns every status.

### 1.4.0

- **New:** a [reason for a change of status](/docs/events/status/#say-why). The event page shows it after the status, for example *Cancelled: the teacher is ill*.
- **New:** [**Hide from lists**](/docs/events/visibility/#hide-an-event-from-lists) leaves an event out of calendars, lists, archives, search boxes and feeds. Its own page still works for anyone with the link.
- **New:** [**Change this and later dates**](/docs/events/change-later-dates/) changes a repeating event from one date on. The earlier dates stay as they were, and moving the new event to the Trash undoes it.
- **New:** [**import events from a CSV file**](/docs/events/import-csv/), from a spreadsheet, Google Calendar or another calendar. You check the columns, see every event in a dry run, and can undo each import. Also as `wp datelark import-file`.
- **New:** [**import events from a calendar file (.ics)**](/docs/events/import-ics/) of Google Calendar, Outlook or Apple Calendar, on the same screen and with the same command. Repeating events keep their rule, skipped dates and changed dates.
- **Importer:** the reason for a cancelled or postponed event and the "hide from event listings" choice of The Events Calendar are copied. Run the import again to add them to copies you have not edited.
- **Fixed:** the calendar's view buttons wrap on narrow phones when Datelark Pro adds Week and Photo, instead of making the page wider than the screen.
- **Fixed:** deleting Datelark with [data removal](/docs/getting-started/install/) on now also removes events in the Trash and the event categories.

### 1.3.0

- **New:** search box on the Event Calendar and Upcoming Events blocks. It finds events by title, description, venue name or city, in every view. New blocks and the Events page pattern have it on; on blocks you already use, turn on "Show search box".
- The occurrences REST route's search also matches the venue's name and city.
- **Importer:** repeating series from The Events Calendar Pro keep their repeat rule, with skipped and extra dates, when it matches the stored dates. Series with no end now go on. Run the import again to give series copied by an older version their rule.
- **Importer:** search and social titles and descriptions from Yoast SEO and Rank Math are copied, and the noindex choice.
- The dry run and the report say for each series whether its rule was kept, and why not.
- **New:** event details show a **Get directions** link (Google Maps) under a venue's address, and the venue's phone and website.
- **Please note:** these three also appear on event pages you already have, wherever the venue has them filled in. A venue's phone and website were not shown before. See [how to hide them](/docs/display/details-block/#hide-the-directions-link-phone-or-website).
- **New:** `[datelark_calendar]` and `[datelark_events]` shortcodes, for classic themes, text widgets and page builders.
- **Importer:** after an import, pages with The Events Calendar's `[tribe_events]` and `[tribe_events_list]` shortcodes keep working once that plugin is off. The importer lists which pages keep working and which need a change.
- **Fixed:** "Add to calendar" links wrap on narrow phones instead of making the event page wider than the screen.

### 1.2.0

- **New:** Outlook (Microsoft 365) and Outlook.com buttons next to Google Calendar and Download .ics on every upcoming event date, and an Outlook (Microsoft 365) entry in the Subscribe menu.
- **New:** Day view in the Event Calendar block: one day's events, with previous and next day. Day numbers in the month grid open that day.
- **New:** Summary view in the Event Calendar block: the month as a short list grouped by date. The Upcoming Events block has a matching Summary layout.
- **New:** "Views to show" setting on the Event Calendar block.
- **New:** Featured events: a setting in the event panel, a "Featured" label in lists, calendars and on the event page, a Featured tab in the events list, and "Only featured events" on the Upcoming Events block.
- Importer: featured events from The Events Calendar stay featured.
- The view switch now also shows on narrow screens.

### 1.1.0

- **New:** Datelark > Get Pro page and a "Get Pro" link on the Plugins screen, both gone when Pro is active.
- **New:** search in the occurrences REST route.
- **New:** hooks for add-ons.

### 1.0.0

First public release: events, venues, organizers and categories; repeating events; Event Calendar (Month), Upcoming Events and Event Details blocks; single-field blocks and patterns; Add to calendar and subscribe feeds; event data for Google; importer from The Events Calendar.

## Datelark Pro

### 1.2.0

- **New:** the [week by the hour](/docs/pro/week-view/#by-the-hour), with events at their time and overlapping ones side by side. New Week blocks start this way. Blocks you already have stay a list until you change **Layout**.
- **New:** the [Related Events](/docs/pro/related-events/) block, with upcoming events that share a category, an event series or a venue with the event on the page.
- **New:** [**Show the whole picture**](/docs/pro/photo-view/#posters-and-other-tall-pictures) in the Event Photos settings, for posters that must not be cropped.
- **New:** subscribe links below the Week and Photo views. On in new blocks, off in the ones you already have. In the Event Calendar switch they follow that block's own setting, so **its Week and Photo views show them now too**. To hide them, turn off **Show subscribe links** in the Event Calendar block.
- **New:** a **Week and Photo views** panel in the settings of the Event Calendar block.

If you use a page cache, empty it after the update.

### 1.1.0

- **New:** the [filter bar](/docs/pro/filter-bar/) can offer **Day**, **Time** and **Series**. They are off until you turn them on in the block settings, and need the free Datelark 1.9.0 or newer.
- **New:** [fold the filters](/docs/pro/filter-bar/#fold-the-filters-on-phones) behind a **Filter events** button on phones. Off until you turn it on.
- **Fixed:** with Datelark Pro active, an **Upcoming Events** list could be as wide as the whole page instead of your theme's content width. Such a list becomes **narrower** after the update. To keep it wide, choose *Wide width* or *Full width* in the block's toolbar.

If you use a page cache, empty it after the update.

### 1.0.5

- **Fixed:** with a [filter bar](/docs/pro/filter-bar/), choosing a filter after going to another week, month or day brought the calendar back to where it was opened. It now stays where you are.
- **Fixed:** in the [Week view](/docs/pro/week-view/), the links to the other views keep the filter you chose. For the links of the other views, update the free Datelark to 1.8.1 too.
- **Fixed:** on WordPress 6.9, the **Add field** button on the Custom fields screen was hard to read.
- The Week view writes its dates in the order of your site's date format.

### 1.0.4

- **Fixed:** on WordPress 6.9, 7.0 and 7.1, going to another week in the [Week view](/docs/pro/week-view/) emptied it until the page was loaded again, and the [filter bar](/docs/pro/filter-bar/) lost its line with the number of matching events. WordPress 7.2 was not affected. Update the free Datelark to 1.4.2 too, which fixes the same in the other calendar views and lists. If you use a page cache, empty it after the update.

### 1.0.3

- **Fixed:** a visitor who made a mistake in the [Submit Event form](/docs/pro/submit-form/) got *Page not found* and lost what they had typed. The form now comes back with the problems marked, as intended. If you use a page cache, empty it after the update.
- **Fixed:** the Week and Photo views label postponed, moved online and sold out events, not only cancelled ones.
- **Fixed:** the Week view shows the time zone of an event that is not in your site's own zone. For events on one day, this needs the free Datelark 1.4.1.

### 1.0.2

- **Fixed:** words typed in the search box of one calendar or list no longer filter others on the page that have no search box. With a [filter bar](/docs/pro/filter-bar/) on the page, a search still filters all of them.
- [Custom fields](/docs/pro/custom-fields/) are kept when you duplicate an event, edit one date of a series, or use **Change this and later dates**. Needs the free Datelark 1.4 or newer.

### 1.0.1

- Works with the [search box](/docs/display/calendar-block/#search-box) of the free Datelark 1.3: one search field on a page with a filter bar, and changing a filter keeps the words searched for.
- The Week and Photo views of a calendar show its search box, and follow its settings for featured events, keyword and start date.
- **Fixed:** in the Week and Photo views, the Month button now works on calendars that open on the Day or Summary view.

### 1.0.0

- Week view, Photo view, Filter bar, Custom fields, Submit Event form.
- Licenses and updates through Freemius.
