---
title: "Questions and answers"
description: "Short answers to common questions about Datelark."
sidebar:
  order: 2
---

## Is Datelark really free?

Yes. The free plugin is complete and stays free, under the GPL license. Datelark Pro adds extra views and tools for those who need them.

## Does it work with my theme?

Yes. Block themes get event templates you can edit in the Site Editor; classic themes show the event details on event pages automatically. See [Block themes and classic themes](/docs/display/themes/).

## Does it work with page builders?

Yes, with a shortcode (from 1.3): put `[datelark_calendar]` or `[datelark_events]` in the builder's shortcode element. It is tested with Elementor. See [Shortcodes](/docs/display/shortcodes/).

## Can visitors buy tickets?

Not inside Datelark. Link to your ticket page with **Event website**, or keep your ticket plugin. See [Cost, tickets and the event website](/docs/events/cost-and-website/).

## Can I show events from another site or Google Calendar?

No. Datelark shows events you create on your site (or import from a [CSV file](/docs/events/import-csv/), a [calendar file](/docs/events/import-ics/) or from The Events Calendar). It does give your visitors feeds to follow your events in their own calendar apps.

## Does it support several languages?

Datelark is ready for translation, and its words appear in your site's language once a translation is available. With a multilingual plugin, translate events like any post.

## Is it accessible?

Datelark aims for WCAG 2.1 AA and is tested against it on every change, with automated checks plus tests for keyboard use, zoom and reflow. It has keyboard use, screen reader names and announcements, visible focus, color contrast checks for category colors, and reduced motion. See [Calendar views: Accessibility](/docs/display/calendar-views/#accessibility).

## How many events can it handle?

Thousands. Dates are stored in their own indexed table, and months are kept ready. Imports of big sites run from the command line.

## Will my events be lost if I delete Datelark?

No. Deleting the plugin keeps your events unless you turned on data removal first. See [Install Datelark](/docs/getting-started/install/#deactivating-and-deleting).

## Is there an API?

A public, read-only REST route lists event dates. See [REST API](/docs/reference/rest-api/).

## Where do I suggest a feature?

In [GitHub Discussions](https://github.com/ElevenMou/Datelark/discussions). Ideas from users shape what comes next.
