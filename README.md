# Datelark

A free, light events calendar for WordPress, made for the block editor.

Repeating events are included. Calendars take your theme's colors and fonts. Moving from The Events Calendar takes one click, with a dry run first, an undo button, and the old plugin's data left untouched.

[![Watch the 32-second Datelark video on YouTube](.github/video-thumbnail.jpg)](https://youtu.be/qn0dVJ3H8Yw)

**[Download Datelark](https://github.com/ElevenMou/Datelark/releases/latest/download/datelark.zip)** · [Website](https://datelark.moussasaidi.dev/) · [Documentation](https://datelark.moussasaidi.dev/docs/) · [Try it in your browser](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/ElevenMou/Datelark/main/playground/blueprint.json) · [Release notes](https://github.com/ElevenMou/Datelark/releases/latest) · [Questions and ideas](https://github.com/ElevenMou/Datelark/discussions)

## What you get

- **Events, venues and organizers**, with event categories.
- **Repeating events**: daily, weekly, monthly or yearly, with end dates, skipped dates and extra dates. Change one date, or one date and all later ones, without touching the rest. Every date has its own page.
- **Blocks**: Event Calendar (Month), Upcoming Events, Event Details, and Date, Venue, Organizer and Cost blocks, plus ready-made page patterns. Calendars and lists have a **search box**, and there are **shortcodes** for classic themes and page builders.
- **Status and visibility**: say why an event is cancelled or postponed, or hide an event from lists and share it by link.
- **Import from a file**: a CSV spreadsheet or an .ics calendar file, with a dry run and an undo for each import.
- **Calendar apps**: "Add to Google Calendar" and .ics links on each date, and subscribe feeds for all events or one category that Google Calendar, Apple Calendar and Outlook keep up to date.
- **Search engines**: schema.org event data on every date, working with Yoast SEO and Rank Math.
- **Time zones**: each event keeps its own, and calendar apps show it at the right local time.
- **Light**: no page builder, no notices outside Datelark's own screens, no tracking. The month calendar loads about 1.4 KB of script, and the search box about 1.2 KB.

## Install

1. [Download datelark.zip](https://github.com/ElevenMou/Datelark/releases/latest/download/datelark.zip).
2. In WordPress, go to **Plugins > Add New Plugin > Upload Plugin**, choose the file, then **Install Now** and **Activate**.
3. Go to **Datelark > Add New Event**, set the date in the **Event details** panel and publish.
4. Add the **Event Calendar (Month)** or **Upcoming Events** block to any page, or use the "Events page" pattern. Your events are also listed at `yoursite.com/events/`.

Needs WordPress 6.9 or newer and PHP 8.1 or newer. Once Datelark is listed on WordPress.org, sites that installed the zip get updates from there automatically.

## Switching from The Events Calendar

Go to **Datelark > Import** (also under **Tools > Import**).

- A **dry run** shows what will be copied before anything happens.
- Events, recurring series, venues, organizers and categories are copied. The old plugin's data is only read, never changed, so you can compare both side by side.
- Once you turn the old plugin off, **old event addresses redirect** to the new pages.
- The import can be **undone**.

Tickets are not copied. For big sites, run `wp datelark import-tec` from the command line.

## Help and feedback

- Questions, ideas and "how do I...": [Discussions](https://github.com/ElevenMou/Datelark/discussions)
- Something broken: [open an issue](https://github.com/ElevenMou/Datelark/issues)
- Security problems: email contact@moussasaidi.dev instead of posting in public. See [SECURITY.md](SECURITY.md).

If Datelark saves you time, you can support it on [Ko-fi](https://ko-fi.com/moussasaidi).

## For developers

Running Datelark from source, building it and running its tests: [docs/development.md](docs/development.md). Releasing: [docs/release.md](docs/release.md).

## License

GPL-2.0-or-later. The Datelark name and logo are trademarks of Moussa Saidi and are not covered by the code license.
