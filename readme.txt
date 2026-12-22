=== Datelark ===
Contributors: elevenmou
Donate link: https://ko-fi.com/moussasaidi
Tags: events, calendar, event calendar, recurring events, ical
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A light events calendar made for the block editor: repeating events, month, list, day and summary views, and calendar feeds.

== Description ==

Datelark is an events calendar built for the block editor. It adds events, venues and organizers to your site and shows them with blocks that take your theme's colors and fonts.

Documentation: [the Datelark user guide](https://datelark.moussasaidi.dev/docs/) explains every screen, block and setting.

= Events that repeat =

* Repeat daily, weekly, monthly or yearly, with end dates, skipped dates and extra dates
* Change one date of a series without touching the others
* Every date has its own page and address
* Each event keeps its own time zone
* Mark an event as featured to give it a "Featured" label in lists and calendars

= Blocks =

* **Event Calendar (Month)**: a month grid that changes month without reloading the page, with List, Day and Summary views, a list for small screens and category colors. Choose which views visitors can switch between.
* **Upcoming Events**: a list of the next events, with pages, in a list, compact or summary layout, or featured events only
* A search box in both, which finds events by title, description, venue or city
* **Event Details**: date, time, venue with directions, organizers, cost and links
* Event Date, Venue, Organizer and Cost blocks, plus "Add to calendar" buttons, built on block bindings
* "Events page", "Single event" and "Event summary" patterns

= Calendar apps =

* "Add to calendar" for each date: Google Calendar, Outlook (Microsoft 365), Outlook.com, and an .ics file for Apple Calendar and others
* A subscribe feed of all your events, and one for each category, that calendar apps refresh on their own
* Subscribe links for Google Calendar, Apple Calendar, Outlook (Microsoft 365) and Outlook.com under the calendar and list blocks

= Search engines =

Each event date tells Google what it is, where and when it takes place, and whether it is cancelled, postponed, moved online or sold out (schema.org Event data). With Yoast SEO or Rank Math active, the event joins their data instead of being added twice.

= Switching from The Events Calendar =

Tools > Import has an importer that copies events, recurring series, venues, organizers and categories from The Events Calendar. Series keep their repeat rule when it matches their dates, and search titles and descriptions from Yoast SEO and Rank Math come along. A dry run shows what will happen first, the old plugin's data is only read and never changed, old event addresses send visitors to the new pages, and the import can be undone. Tickets are not copied.

= Light =

No page builder, no notices outside Datelark's own screens, no tracking. The calendar loads about 1.4 KB of script, and the search box about 1.2 KB.

= Datelark Pro =

Datelark is complete on its own, and everything in it stays free. Datelark Pro is a separate plugin, sold by Moussa Saidi, that adds a week view, a photo view, a filter bar, a public event submission form and custom fields. Datelark > Get Pro shows what it includes; that page loads nothing from outside your site and disappears once Pro is active.

== Installation ==

1. In your dashboard, go to Plugins > Add New Plugin and search for "Datelark".
2. Install and activate it.
3. Go to Datelark > Add New Event, set the date in the Event details panel, and publish.
4. Add the Event Calendar (Month) or Upcoming Events block to any page, or use the "Events page" pattern.

Your events are also listed at yoursite.com/events/.

= Installing from GitHub =

Until Datelark is listed on WordPress.org, download datelark.zip from the latest release on [GitHub](https://github.com/ElevenMou/Datelark/releases), then go to Plugins > Add New Plugin > Upload Plugin, choose the file and activate it. Once Datelark is on WordPress.org, your site gets updates from there.

== Frequently Asked Questions ==

= Where is the documentation? =

The [Datelark user guide](https://datelark.moussasaidi.dev/docs/) has step-by-step pages for creating events, showing them with blocks, calendar apps and moving from another plugin. The Plugins screen also links to it, in Datelark's row.

= Can I move my events from another calendar plugin? =

From The Events Calendar, yes: go to Tools > Import, or Datelark > Import. It copies your events, venues, organizers and categories and leaves the old plugin's data untouched, so you can compare both before you switch. While both plugins are active, the old one keeps answering at /events/; once you deactivate it, Datelark's list takes over and old event addresses redirect to the new pages. For big sites, run `wp datelark import-tec` from the command line.

= How are time zones handled? =

Each event has its own time zone, set in the Event details panel; it starts with your site's time zone. Dates are shown in the event's time zone. Calendar files and feeds give calendar apps the exact moment, so each visitor's calendar shows the event at the right local time, also across daylight saving changes.

= How do visitors subscribe to my calendar? =

The month calendar and upcoming events blocks show "Subscribe to calendar" links. The feed is at yoursite.com/events/feed/datelark-ics/, and each category has its own at yoursite.com/event-category/category-name/feed/datelark-ics/. It lists dates from the past 30 days to a year ahead, and calendar apps check it about every 6 hours.

= Does it work with my theme? =

Yes. Block themes get templates for events, and classic themes show the event details on event pages automatically.

= How do I report a security issue? =

Please email contact@moussasaidi.dev and do not post it in the forums. You will get an answer within 7 days.

== Screenshots ==

1. The month calendar on the front of a site, with category colors.
2. The upcoming events list with images and subscribe links.
3. Setting dates and a weekly repeat in the Event details panel.
4. An event page with its details and "Add to calendar" links.
5. The month calendar as a list on a phone.

== External services ==

Datelark does not connect to any outside service from your server, and it loads no outside scripts, fonts or images.

Some links send your visitors to an outside service, only when a visitor clicks one:

* **Google Calendar** ("Add to Google Calendar" and "Google Calendar" subscribe link): the link carries the event's title, date, place and address, or the address of your calendar feed. [Terms](https://policies.google.com/terms), [Privacy policy](https://policies.google.com/privacy).
* **Google Maps** ("Get directions" link on event pages, shown when the venue has an address): the link carries the venue's name and address. It opens in a new tab and needs no key or account. [Terms](https://www.google.com/help/terms_maps/), [Privacy policy](https://policies.google.com/privacy).
* **Outlook.com** (subscribe link): the link carries the address of your calendar feed and its name. [Terms](https://www.microsoft.com/servicesagreement), [Privacy statement](https://privacy.microsoft.com/privacystatement).
* **Apple Calendar** (subscribe link and .ics files): these open the calendar app on the visitor's own device. Nothing is sent to Apple.
* **Freemius** (the "See plans and buy" button on Datelark > Get Pro, shown to administrators only): the button opens Freemius's checkout for Datelark Pro in a new tab. Nothing is sent from your site; the checkout only receives what the administrator types there. [Terms](https://freemius.com/terms/), [Privacy policy](https://freemius.com/privacy/).

Calendar apps that subscribe to your feed fetch it from your site, like any visitor.

== Privacy ==

Datelark stores no personal data about your visitors and sets no cookies. Its feeds only contain events you have published; drafts, private, scheduled and password-protected events are never included. A suggested paragraph for your privacy policy is in Settings > Privacy.

== Building from source ==

The compiled scripts and styles in the build folder are made from the files in the src folder, which ships with the plugin, using @wordpress/scripts. To build them yourself, run `npm install` and then `npm run build` in the plugin folder. The PHP code needs no build step.

= Development =

Datelark is developed on GitHub at [github.com/ElevenMou/Datelark](https://github.com/ElevenMou/Datelark), with its source, build tools and tests.

== Trademark ==

Datelark's code is free software under the GPL. The Datelark name and logo are trademarks of Moussa Saidi and are not covered by the GPL.

== Changelog ==

= 1.3.0 =
Not released yet.

* New: search box on the Event Calendar and Upcoming Events blocks. It finds events by title, description, venue name or city, in every view, without reloading the page, and also works without JavaScript. New blocks and the "Events page" pattern have it on; on blocks already on your site it is off until you turn on "Show search box".
* The Occurrences REST route's `search` argument also matches the venue's name and city.
* New: the `datelark_show_search` filter, for add-ons with their own search field.
* Importer: repeating series from The Events Calendar Pro keep their repeat rule, with skipped and extra dates, when it matches the dates the old plugin stored. Series with no end now go on. When the rule does not match, the dates are copied one by one as before. The dry run and the report say which, and why.
* Importer: running the import again gives series copied by an older version their repeat rule. Copies you edited stay as they are.
* Importer: search and social titles and descriptions written in Yoast SEO or Rank Math are copied, and the choice to hide an event from search engines.
* Old addresses of a date you edited on its own now lead to that date's page.
* New: `[datelark_calendar]` and `[datelark_events]` shortcodes, for classic themes, text widgets and page builders. They show the same calendar and list as the blocks.
* Importer: after an import, pages with The Events Calendar's `[tribe_events]` and `[tribe_events_list]` shortcodes keep working once that plugin is off. The import screen lists which pages keep working and which need a change, and why.
* New: event details show a "Get directions" link (Google Maps) under a venue's address, and the venue's phone and website.
* Please note: these three also appear on event pages you already have, wherever the venue has them filled in. A venue's phone and website were not shown before. To hide one, turn it off in the Event Details block, or empty the field in the venue. In classic themes, see "datelark_event_details_rows" in docs/extending.md.
* New: the `datelark_directions_url` filter, to use another map service or remove the link.
* New: the `datelark_old_shortcodes` and `datelark_old_shortcode_block` filters, and a `keyword` argument for occurrence queries.

= 1.2.0 =
* New: Outlook (Microsoft 365) and Outlook.com buttons next to Google Calendar and Download .ics on every upcoming event date, and an Outlook (Microsoft 365) entry in the Subscribe menu. Two new block-binding fields for them, and the `datelark_calendar_links` filter.
* New: Day view in the Event Calendar block: one day's events, with previous and next day. Day numbers in the month grid open that day.
* New: Summary view in the Event Calendar block: the month as a short list grouped by date, each event on one line. The Upcoming Events block has a matching Summary layout.
* New: "Views to show" setting on the Event Calendar block. Day and Summary are shown on existing calendars; untick them to hide them.
* New: Featured events. A "Featured event" setting in the event panel, a "Featured" label in lists, calendars and on the event page, a Featured tab in the events list, and "Only featured events" on the Upcoming Events block. The REST route takes `featured=1`.
* Importer: The Events Calendar's featured events are now copied as featured.
* New: Venue details panel (address, phone, website) when editing a venue, and Organizer details panel (phone, email, website) when editing an organizer.
* "Add venue" and "Add organizer" in the event panel now publish the new venue or organizer, so it shows on the event page at once. For users who cannot publish, it is saved as a draft and the panel says so.
* The Upcoming Events block now marks cancelled events: a "Cancelled" label and a crossed-out title.
* The view switch now also shows on narrow screens.

= 1.1.0 =
* New: Datelark > Get Pro page, which describes Datelark Pro, and a "Get Pro" link on the Plugins screen. Both go away when Pro is active.
* New: the Occurrences REST route takes a `search` argument that matches event titles and descriptions.
* New: hooks for add-ons: `datelark_loaded`, `datelark_calendar_views`, `datelark_occurrence_query_args`, `datelark_event_details_rows`, `datelark_binding_fields`, `datelark_binding_values` and `datelark_imported_event`. See docs/extending.md on GitHub.

= 1.0.0 =
First public release.

* Events, venues and organizers, with event categories.
* Repeating events: daily, weekly, monthly or yearly, with skipped and extra dates, and changes to a single date.
* Event Calendar (Month) block and Upcoming Events block.
* Event Details, Date, Venue, Organizer and Cost blocks, plus Events page, Single event and Event summary patterns.
* Add to calendar links (Google Calendar and .ics) and subscribe feeds for all events and for each category.
* schema.org Event data on every event date, working with Yoast SEO and Rank Math.
* Importer from The Events Calendar, with a dry run, undo and redirects from old event addresses.
