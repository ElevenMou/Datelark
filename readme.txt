=== Datelark ===
Contributors: elevenmou
Donate link: https://ko-fi.com/moussasaidi
Tags: events, calendar, event calendar, recurring events, ical
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.9.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A light events calendar made for the block editor: repeating events, month, list, day and summary views, and calendar feeds.

== Description ==

Datelark is an events calendar built for the block editor. It adds events, venues and organizers to your site and shows them with blocks that take your theme's colors and fonts.

Documentation: [the Datelark user guide](https://datelark.moussasaidi.dev/docs/) explains every screen, block and setting.

= Events that repeat =

* Repeat daily, weekly, monthly or yearly, with end dates, skipped dates and extra dates
* Change one date, or that date and all later ones, without touching the rest
* Every date has its own page and address
* Each event keeps its own time zone
* Say why an event is cancelled or postponed, hide an event from lists, or feature it

= Blocks =

* **Event Calendar (Month)**: a month grid that changes month without reloading the page, with List, Day and Summary views and category colors. On phones, tap a day to see its events.
* **Upcoming Events**: a list of the next events, with pages and three layouts, for every date or once per event, or featured events only
* A search box in both, which finds events by title, description, venue or city, and a "Go to date" field above the calendar
* **Event Details**: date, time, venue with map, directions, phone and website, organizers, cost and links
* **Event Navigation**: links to the previous and next event
* Event Date, Venue, Organizer and Cost blocks and "Add to calendar" buttons, built on block bindings
* "Events page", "Single event" and "Event summary" patterns
* `[datelark_calendar]` and `[datelark_events]` shortcodes, for classic themes, text widgets and page builders

= Calendar apps =

* "Add to calendar" for each date: Google Calendar, Outlook (Microsoft 365), Outlook.com, and an .ics file for Apple Calendar and others
* A subscribe feed of all your events, and one for each category and event series
* **Event series**: put different events that belong together, such as a course or a festival, on a page of their own
* Subscribe links for Google Calendar, Apple Calendar, Outlook (Microsoft 365) and Outlook.com under the calendar and list blocks

= Search engines =

Each event date tells Google what it is, where and when it takes place, and whether it is cancelled, postponed, moved online or sold out (schema.org Event data). With Yoast SEO or Rank Math, the event joins their data.

= Switching from The Events Calendar =

The importer copies events, recurring series, series pages, venues, organizers and categories from The Events Calendar. Series keep their repeat rule when it matches their dates, and search titles and descriptions from Yoast SEO and Rank Math come along. A dry run comes first, the old plugin's data is only read, old event addresses lead to the new pages, its main calendar and list shortcodes keep working, and the import can be undone. Tickets are not copied.

= Importing a file =

Add events from a CSV spreadsheet or a calendar file (.ics). A dry run shows every event, and each row it cannot read with the reason. Each import can be undone, and importing the file again keeps the events you edited. Up to 5 MB and 5,000 events per file.

= Light =

No page builder, no notices outside Datelark's own screens, no tracking. The calendar loads about 2.2 KB of script, and the search box about 1.2 KB.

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

From others, export a CSV or .ics file and go to Datelark > Import > From a file. Images and guests are not imported.

= Can I use it without the block editor? =

Yes. Put `[datelark_calendar]` or `[datelark_events]` in a classic editor page, a text widget or a page builder's shortcode element. The user guide lists their options.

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
5. The month calendar on a phone, with the chosen day's events.

== External services ==

Datelark does not connect to any outside service from your server, and its pages load nothing from outside until a visitor clicks one of these links:

* **Google Calendar** ("Add to Google Calendar" and "Google Calendar" subscribe link): the link carries the event's title, date, place and address, or the address of your calendar feed. [Terms](https://policies.google.com/terms), [Privacy policy](https://policies.google.com/privacy).
* **OpenStreetMap** ("Show map" link on event and venue pages, shown when the venue has a map position): a click loads the map in the page. OpenStreetMap then gets the position, your site's address and the visitor's IP address, and may set a cookie. [Terms](https://osmfoundation.org/wiki/Terms_of_Use), [Privacy policy](https://osmfoundation.org/wiki/Privacy_Policy).
* **Google Maps** ("Get directions" link on event and venue pages, "Show map" link for a venue with an address but no map position, and "Find on the map" link in the venue editor): the link carries the venue's name and address, or its map position. [Terms](https://www.google.com/help/terms_maps/), [Privacy policy](https://policies.google.com/privacy).
* **Outlook.com** (subscribe link): the link carries the address of your calendar feed and its name. [Terms](https://www.microsoft.com/servicesagreement), [Privacy statement](https://privacy.microsoft.com/privacystatement).
* **Apple Calendar** (subscribe link and .ics files): these open the calendar app on the visitor's own device. Nothing is sent to Apple.
* **Freemius** (the "See plans and buy" button on Datelark > Get Pro, shown to administrators only): the button opens Freemius's checkout for Datelark Pro in a new tab. Nothing is sent from your site; the checkout only receives what the administrator types there. [Terms](https://freemius.com/terms/), [Privacy policy](https://freemius.com/privacy/).

Calendar apps that subscribe to your feed fetch it from your site, like any visitor.

== Privacy ==

Datelark stores no personal data about your visitors and sets no cookies. Its feeds only contain published events, never drafts, private, scheduled or password-protected ones. A suggested paragraph for your privacy policy is in Settings > Privacy.

== Building from source ==

The compiled scripts and styles in the build folder are made from the files in the src folder, which ships with the plugin, using @wordpress/scripts. To build them yourself, run `npm install` and then `npm run build` in the plugin folder. The PHP code needs no build step. The source, build tools and tests are at [github.com/ElevenMou/Datelark](https://github.com/ElevenMou/Datelark).

== Trademark ==

Datelark's code is free software under the GPL. The Datelark name and logo are trademarks of Moussa Saidi and are not covered by the GPL.

== Changelog ==

= Unreleased =
* New: every venue and organizer has a page of its own, at /venue/name/ and /organizer/name/, with its text and picture, its upcoming events and a link to its past ones. A venue page has the address, directions, map, phone and website; an organizer page has the website. Block themes get a "Venue" and an "Organizer" template; classic themes show the same in the page.
* Your notes stay private: a text or picture you gave a venue or organizer before this version is not on its page until you turn on "Show this text and picture on the page" in its editor. Texts and pictures copied from The Events Calendar show, as they did there, unless you changed them after the import. New venues and organizers show theirs.
* New: on event pages, the names of the venue and the organizers link to their pages.
* New: "Show phone and email to visitors" in the organizer editor. It is off for every organizer, also imported ones, until you turn it on.
* New: old venue and organizer addresses from The Events Calendar lead to the copied venue or organizer, also after you rename it. They used to lead to the events list.
* New: a venue or organizer page with no text and no upcoming events stays out of search engines and sitemaps. The event data for Google has the page address of the venue and organizers.
* Changed: WordPress's public REST routes no longer give out the phone number and email address of organizers, nor a text or picture that is not shown. Editors still get them.
* A page of yours at one of the new addresses goes first, and while The Events Calendar is active its own venue and organizer pages stay as they are.

= 1.9.0 =
* New: event series. Put different events that belong together, such as a course or a festival, on a page of their own, with past events and a subscribe feed.
* New: the event page links to the event's series, and the Upcoming Events block and shortcode can list one.
* New: the importer copies the series pages of The Events Calendar Pro, and their old addresses lead to the new pages. If you imported before, run the import again.
* New: makes the day, time and series filters of Datelark Pro 1.1.0 possible.

Older versions and changes for developers are in changelog.txt.

== Upgrade Notice ==

= 1.9.0 =
Adds event series: a page for events that belong together. Update Datelark before Datelark Pro 1.1.0. If you use a page cache, empty it.
