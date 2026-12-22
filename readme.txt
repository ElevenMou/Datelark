=== Datelark ===
Contributors: elevenmou
Donate link: https://ko-fi.com/moussasaidi
Tags: events, calendar, event calendar, recurring events, ical
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.3.0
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
* A "Featured" label for the events you pick

= Blocks =

* **Event Calendar (Month)**: a month grid that changes month without reloading the page, with List, Day and Summary views and category colors. On phones it becomes a list.
* **Upcoming Events**: a list of the next events, with pages, in a list, compact or summary layout, or featured events only
* A search box in both, which finds events by title, description, venue or city
* **Event Details**: date, time, venue with directions, phone and website, organizers, cost and links
* Event Date, Venue, Organizer and Cost blocks and "Add to calendar" buttons, built on block bindings
* "Events page", "Single event" and "Event summary" patterns
* `[datelark_calendar]` and `[datelark_events]` shortcodes, for classic themes, text widgets and page builders

= Calendar apps =

* "Add to calendar" for each date: Google Calendar, Outlook (Microsoft 365), Outlook.com, and an .ics file for Apple Calendar and others
* A subscribe feed of all your events, and one for each category
* Subscribe links for Google Calendar, Apple Calendar, Outlook (Microsoft 365) and Outlook.com under the calendar and list blocks

= Search engines =

Each event date tells Google what it is, where and when it takes place, and whether it is cancelled, postponed, moved online or sold out (schema.org Event data). With Yoast SEO or Rank Math, the event joins their data.

= Switching from The Events Calendar =

The importer copies events, recurring series, venues, organizers and categories from The Events Calendar. Series keep their repeat rule when it matches their dates, and search titles and descriptions from Yoast SEO and Rank Math come along. A dry run comes first, the old plugin's data is only read, old event addresses lead to the new pages, its main calendar and list shortcodes keep working, and the import can be undone. Tickets are not copied.

= Light =

No page builder, no notices outside Datelark's own screens, no tracking. The calendar loads about 1.4 KB of script, and the search box about 1.2 KB.

= Datelark Pro =

Datelark is complete on its own, and everything in it stays free. Datelark Pro is a separate plugin, sold by Moussa Saidi, that adds a week view, a photo view, a filter bar, a public event submission form and custom fields. Datelark > Get Pro shows what it includes.

== Installation ==

1. In your dashboard, go to Plugins > Add New Plugin and search for "Datelark".
2. Install and activate it.
3. Go to Datelark > Add New Event, set the date in the Event details panel, and publish.
4. Add the Event Calendar (Month) or Upcoming Events block to any page, or use the "Events page" pattern.

Your events are also listed at yoursite.com/events/.

Until Datelark is listed on WordPress.org, download datelark.zip from [GitHub](https://github.com/ElevenMou/Datelark/releases) and upload it under Plugins > Add New Plugin > Upload Plugin.

== Frequently Asked Questions ==

= Where is the documentation? =

In the [Datelark user guide](https://datelark.moussasaidi.dev/docs/).

= Can I move my events from another calendar plugin? =

From The Events Calendar, yes: go to Tools > Import, or Datelark > Import. The old plugin's data is left untouched, so you can compare both before you switch. While both are active, the old one keeps answering at /events/; once you deactivate it, Datelark's list takes over. For big sites, run `wp datelark import-tec` from the command line.

= Can I use it without the block editor? =

Yes. Put `[datelark_calendar]` or `[datelark_events]` in a classic editor page, a text widget or a page builder's shortcode element. The user guide lists their options.

= How do I hide a venue's phone, website or directions link? =

Since version 1.3, event pages show them when the venue has them filled in. Turn each one off in the Event Details block, or empty the field in the venue.

= How are time zones handled? =

Each event has its own time zone, set in the Event details panel; it starts with your site's time zone. Dates are shown in the event's time zone. Calendar apps get the exact moment, so visitors see the right local time.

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

The compiled scripts and styles in the build folder are made from the files in the src folder, which ships with the plugin, using @wordpress/scripts. To build them yourself, run `npm install` and then `npm run build` in the plugin folder. The PHP code needs no build step. The source, build tools and tests are at [github.com/ElevenMou/Datelark](https://github.com/ElevenMou/Datelark).

== Trademark ==

Datelark's code is free software under the GPL. The Datelark name and logo are trademarks of Moussa Saidi and are not covered by the GPL.

== Changelog ==

= 1.3.0 =
* New: a search box on the Event Calendar and Upcoming Events blocks finds events by title, description, venue or city. It is on in new blocks; in blocks you already have, turn on "Show search box".
* New: event pages, also those you already have, show a "Get directions" link (Google Maps) and the venue's phone and website, which were not shown before. The FAQ says how to hide them.
* New: `[datelark_calendar]` and `[datelark_events]` shortcodes.
* Importer: repeating series from The Events Calendar Pro keep their repeat rule when it matches their dates. Run the import again to give series you copied earlier their rule.
* Importer: search titles and descriptions from Yoast SEO and Rank Math are copied.
* Importer: pages with `[tribe_events]` or `[tribe_events_list]` keep working once the old plugin is off, and the import screen lists the ones that need a change.
* Fixed: old addresses of a date you edited on its own lead to that date's page.
* Fixed: "Add to calendar" links no longer make an event page wider than a small phone's screen.

Older versions and changes for developers are in changelog.txt.

== Upgrade Notice ==

= 1.3.0 =
Event pages now show the venue's phone, website and a directions link when they are filled in. To hide them, use the Event Details block's settings. Also new: a search box, shortcodes and a better importer.
