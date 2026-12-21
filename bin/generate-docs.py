"""Generate the static GitHub Pages guides. Run python bin/generate-docs.py."""
from pathlib import Path
from html import escape

PAGES = [
("index", "Documentation", "Find a guide to setting up and managing your events calendar.", """
<p>Datelark is a free, block-editor-first events calendar for WordPress. Create events, publish repeating dates and let visitors add events to their calendars.</p>
<h2>Start here</h2>
<p>Install the plugin, publish your first event and add a calendar to a page.</p>
<p><a class="docs-action" href="getting-started.html">Getting started</a></p>
<h2>Browse the guides</h2>
{{guides}}
<h2>Free and Pro</h2>
<p>The free plugin includes recurring events, calendar and list blocks, feeds and migration. Datelark Pro is a separate add-on with week and photo views, a filter bar, public submissions and custom fields. These guides cover the free plugin.</p>
"""),
("getting-started", "Getting started", "Install Datelark and publish your first event calendar.", """
<h2>Requirements</h2>
<p>WordPress 6.9 or newer and PHP 8.1 or newer.</p>
<h2>Install the plugin</h2>
<ol>
<li>In WordPress, open <strong>Plugins &gt; Add New Plugin</strong> and search for <strong>Datelark</strong> if it is listed in the directory.</li>
<li>Install and activate it. Alternatively, <a href="https://github.com/ElevenMou/Datelark/releases/latest/download/datelark.zip">download the latest ZIP</a>, choose <strong>Upload Plugin</strong>, select the ZIP, then select <strong>Install Now</strong> and <strong>Activate</strong>.</li>
</ol>
<h2>Publish your first event</h2>
<ol>
<li>Open <strong>Datelark &gt; Add New Event</strong>.</li>
<li>Enter a title and describe the event in the editor.</li>
<li>In <strong>Event details</strong>, set the start, end and time zone. Enable <strong>All-day event</strong> if appropriate.</li>
<li>Optionally add a venue, organizers, cost, website, category and featured image.</li>
<li>Publish the event and open its page to review the details.</li>
</ol>
<h2>Add a calendar to a page</h2>
<ol>
<li>Create or edit a page in the block editor.</li>
<li>Insert <strong>Event Calendar (Month)</strong> or <strong>Upcoming Events</strong> using the block inserter.</li>
<li>Select the block and adjust its settings in the sidebar. Publish or update the page.</li>
</ol>
<p>You can also insert the <strong>Events page</strong> pattern. The event archive is normally at <code>/events/</code>.</p>
<figure><img src="../assets/screenshot-3.png" alt="Event details panel with dates and a weekly repeat" loading="lazy"><figcaption>Set dates and repeats in the event editor.</figcaption></figure>
"""),
("events", "Manage events", "Set dates, locations, organizers, categories and event details.", """
<h2>Edit an event</h2>
<p>Open <strong>Datelark</strong> in the dashboard and select an event. Use the editor for the title, description, excerpt and featured image. Open <strong>Event details</strong> for the event-specific fields.</p>
<h2>When and time zone</h2>
<p>Set <strong>Starts</strong> and <strong>Ends</strong>, or enable <strong>All-day event</strong>. The end cannot precede the start. The time zone initially follows the site setting. Choose a different zone for events elsewhere. Calendar apps can display the corresponding local time for each visitor.</p>
<h2>Where and who</h2>
<p>Choose a <strong>Venue</strong> and one or more <strong>Organizers</strong>. Search by name or add a new one from the picker. You can also enter an <strong>Online meeting link</strong>. New records created from the picker start as drafts. Open <strong>Datelark &gt; Venues</strong> or <strong>Organizers</strong> to edit and publish them. Only published records appear in public event details.</p>
<h2>Status, tickets and links</h2>
<p>Choose Scheduled, Cancelled, Postponed, Moved online or Sold out. Enter cost as text, such as <code>Free</code> or <code>€10</code>, and add an event website if needed. Enable <strong>Featured event</strong> to label it in calendars and lists and include it in featured-only lists.</p>
<h2>Categories</h2>
<p>Assign event categories in the editor. Under <strong>Datelark &gt; Categories</strong>, create or edit categories and set their colors. Enable <strong>Show category colors</strong> in the calendar block to display them.</p>
<h2>Reuse an event</h2>
<p>Use <strong>Duplicate event</strong> in the editor to create a separate copy, then review its details before publishing. For a change to just one occurrence, follow the <a href="recurrence.html">recurring events guide</a>.</p>
"""),
("recurrence", "Recurring events", "Configure repeats, skip dates, add dates and edit one occurrence.", """
<h2>Set a repeat rule</h2>
<ol>
<li>Set the first start and end in <strong>Event details</strong>.</li>
<li>Under <strong>Repeat</strong>, choose Daily, Weekly, Monthly or Yearly. Choose <strong>Does not repeat</strong> for a single event.</li>
<li>Set the interval under <strong>Repeat every</strong>. For weekly repeats, select the days. For monthly or yearly repeats, choose a day of the month or a weekday position. Yearly rules also let you choose the month.</li>
<li>Under <strong>Ends</strong>, choose Never, On a date, or After a number of times. Review <strong>Next dates</strong> and save.</li>
</ol>
<p>A rule for the 31st skips months without a 31st. Choose <strong>Last day</strong> for the last day of every month. The initial start date remains an occurrence even if it differs from the repeat rule.</p>
<h2>Skip or restore a date</h2>
<p>Under <strong>Next dates</strong>, select <strong>Skip</strong> beside a date. To put it back, select <strong>Restore</strong> under <strong>Skipped dates</strong>. Save the event.</p>
<h2>Add an extra date</h2>
<p>Use <strong>Add an extra date</strong> in the dates section. The extra date uses the event's start time, or is all-day for an all-day event. Select <strong>Remove</strong> under <strong>Extra dates</strong> to remove it, then save.</p>
<h2>Change just one date</h2>
<ol>
<li>Save the series first.</li>
<li>Under <strong>Next dates</strong>, select <strong>Edit only this date</strong> beside the occurrence.</li>
<li>Make your changes in the separate editor and publish the one-date edit. Use <strong>Open the whole series</strong> to return to the series.</li>
</ol>
<p>The other dates keep their schedule. The series editor lists one-date changes under <strong>Edited dates</strong>. Each occurrence has its own address, such as <code>/events/yoga/2027-03-14/</code>.</p>
"""),
("blocks", "Blocks and views", "Choose calendar views, list layouts and display settings.", """
<h2>Event Calendar (Month)</h2>
<p>Insert the block on a page and select it to open <strong>Calendar settings</strong>. Visitors can navigate between months without reloading the page.</p>
<ul>
<li><strong>Views to show</strong> enables Month, List, Day and Summary. Keep at least one view enabled.</li>
<li><strong>Default view</strong> sets the initial view. Day shows one day's events, and Summary groups short entries by date.</li>
<li><strong>Week starts on</strong> uses the site setting or a chosen starting day.</li>
<li><strong>Events shown per day</strong> controls how many appear in a month cell.</li>
<li><strong>Show events that have ended</strong>, <strong>Show category colors</strong> and <strong>Show subscribe links</strong> control those features.</li>
<li>Use <strong>Categories</strong> to limit the calendar to selected categories.</li>
</ul>
<p>On narrow screens the calendar uses a list-friendly presentation. Visitors can use the enabled view switcher.</p>
<figure><img src="../assets/screenshot-1.png" alt="Month calendar with category colors" loading="lazy"><figcaption>The month calendar on a site.</figcaption></figure>
<h2>Upcoming Events</h2>
<p>Insert <strong>Upcoming Events</strong> and open <strong>List settings</strong>. Set events per page and choose List, Compact or Summary. The List layout also offers featured image, venue and excerpt toggles.</p>
<p>Turn on <strong>Only featured events</strong> for a highlights section. Use <strong>Categories</strong> to filter the list, and choose whether to show the See all events and subscribe links.</p>
<figure><img src="../assets/screenshot-2.png" alt="Upcoming Events list with images and subscribe links" loading="lazy"><figcaption>The list can show featured images and subscription links.</figcaption></figure>
<h2>Event Details and individual fields</h2>
<p>Use <strong>Event Details</strong> in an event template to show date, time, repeat, venue, organizers, cost and links. Choose full or compact layout and whether to show calendar links. Search the inserter for <strong>Event Date</strong>, <strong>Event Venue</strong>, <strong>Event Organizer</strong> or <strong>Event Cost</strong> for individually styled fields.</p>
<p>Other inserter options include Event Date and Time, Event Time, Event Venue Address, Add to Calendar Buttons and Event Website Button.</p>
<p>For custom template layouts, supported text and button blocks can use the <strong>Datelark event</strong> binding source. See <a href="patterns.html">patterns and templates</a>.</p>
"""),
("patterns", "Patterns and templates", "Build an events page or customize event page layouts.", """
<h2>Use a pattern</h2>
<p>In the block editor, open the inserter's <strong>Patterns</strong> tab and look for the <strong>Events</strong> category. Available patterns depend on the editor context.</p>
<ul>
<li><strong>Events page</strong> provides an introduction and a paginated upcoming events list.</li>
<li><strong>Event summary</strong> provides bound date, venue and cost text with calendar buttons for event content or templates.</li>
<li><strong>Single event</strong> provides a full event page layout in the template editor.</li>
</ul>
<h2>Customize a block theme</h2>
<p>In the Site Editor, open the event template and arrange the blocks to match your theme. Datelark supplies templates for single events, the event archive and event categories. Available controls depend on your theme.</p>
<p>Insert an Event Date or other Datelark field variation to display event details dynamically. These variations use ordinary blocks with the <strong>Datelark event</strong> binding source. You can style them in the editor. Edit the underlying values in the event's details panel. Empty bound fields are omitted on the front end. A dated page shows the details for that occurrence.</p>
<h2>Classic themes</h2>
<p>Datelark automatically adds event details to event pages in classic themes. The theme controls the surrounding layout. For custom placement, developers can use the function documented in the plugin source.</p>
"""),
("calendar-apps", "Calendar apps", "Add a single date or subscribe to a changing calendar.", """
<h2>Add one event</h2>
<p>On an upcoming event's page, use the calendar links to add that date to Google Calendar, Outlook (Microsoft 365), Outlook.com or download an <code>.ics</code> file. Open the file in Apple Calendar or another compatible calendar app.</p>
<figure><img src="../assets/screenshot-4.png" alt="Event page showing details and Add to calendar links" loading="lazy"><figcaption>Each date has its own calendar links.</figcaption></figure>
<h2>Subscribe to updates</h2>
<p>Under the calendar or Upcoming Events block, open <strong>Subscribe to calendar</strong>. Choose a calendar app or copy the feed address into your app's subscription feature. Enable <strong>Show subscribe links</strong> in the block settings if the menu is hidden.</p>
<p>The main feed normally uses <code>/events/feed/datelark-ics/</code>. A category feed uses <code>/event-category/category-name/feed/datelark-ics/</code>. Replace the category name with its URL slug and use your site's domain.</p>
<p>Feeds include public published dates from the past 30 days through the coming year. Calendar apps refresh subscriptions on their own schedules, so changes may take time to appear. An imported <code>.ics</code> file is a snapshot and does not subscribe the app.</p>
<h2>Time zones</h2>
<p>Datelark uses the event's time zone to identify the moment of the event. The calendar app can display it in the subscriber's local time zone.</p>
"""),
("migration", "Import from The Events Calendar", "Preview, copy and review events from The Events Calendar.", """
<h2>Before importing</h2>
<p>Keep The Events Calendar and Datelark active while you review the migration. Take a site backup before changing a production site. The importer copies events, recurring series, venues, organizers and categories. Tickets and RSVPs are not copied.</p>
<h2>Run the importer</h2>
<ol>
<li>Open <strong>Datelark &gt; Import</strong>, or find <strong>The Events Calendar to Datelark</strong> under <strong>Tools &gt; Import</strong>.</li>
<li>Review what was found, then select <strong>Start a dry run</strong>. Review the proposed actions and warnings. The dry run does not write data.</li>
<li>Select <strong>Import now</strong> and wait for the report. Review the new events and their details.</li>
<li>When satisfied, follow the next steps to deactivate the old plugin. Its old event addresses redirect to the imported pages after deactivation.</li>
</ol>
<p>The old plugin's data stays untouched. While both plugins are active, the old plugin keeps the <code>/events/</code> address.</p>
<h2>Undo or keep the import</h2>
<p>Use <strong>Undo import</strong> to remove imported copies. The importer preserves copies edited since import by default. <strong>Keep the import</strong> ends the available undo operation. Review the report before choosing either action.</p>
<h2>Command line</h2>
<p>For a large site, use WP-CLI from the WordPress installation directory. Preview first, then run the import when ready.</p>
<pre><code>wp datelark import-tec --dry-run
wp datelark import-tec</code></pre>
<p>To undo an import, use <code>wp datelark import-tec --undo</code>. The <code>--also-edited</code> option also deletes edited copies when used with <code>--undo</code>. Use it only when you intend to remove those edits.</p>
"""),
("faq", "Troubleshooting and FAQ", "Find answers to common setup, display and calendar questions.", """
<h2>My events do not appear</h2>
<p>Check that the event is published and its date is within the calendar's visible range. For Upcoming Events, check category filters and <strong>Only featured events</strong>. For the month calendar, check <strong>Show events that have ended</strong>.</p>
<h2>Why is a repeat date missing?</h2>
<p>Check the end condition, selected weekdays, skipped dates and any one-date edits. Months without the selected day are skipped. Review <strong>Next dates</strong> in the event editor.</p>
<h2>Why is the time different in my calendar app?</h2>
<p>Check the event's time zone and the calendar app's local zone. Calendar apps can show the same event in a different local time.</p>
<h2>Why has my subscription not updated?</h2>
<p>Calendar apps refresh feeds on their own schedules. Confirm you subscribed to the feed address and that the event is publicly published. A downloaded <code>.ics</code> file does not refresh.</p>
<h2>Does Datelark work with my theme?</h2>
<p>Block themes can customize Datelark's event templates. Classic themes receive automatic event details. See <a href="patterns.html">Patterns and templates</a> for layout options.</p>
<h2>What about search engines and privacy?</h2>
<p>Datelark outputs event structured data for each date and integrates with Yoast SEO and Rank Math. Feeds exclude drafts, private, scheduled and password-protected events. The plugin does not set visitor cookies or load external scripts, fonts or images.</p>
<h2>Where can I get help?</h2>
<p>Ask usage questions in <a href="https://github.com/ElevenMou/Datelark/discussions">GitHub Discussions</a> or report a bug in <a href="https://github.com/ElevenMou/Datelark/issues">GitHub Issues</a>. Include your WordPress, PHP and Datelark versions and steps to reproduce the problem. For sensitive reports, email <a href="mailto:contact@moussasaidi.dev">contact@moussasaidi.dev</a> privately.</p>
"""),
("developer", "Developer reference", "Find extension hooks, source documentation and command-line tools.", """
<h2>Extend Datelark</h2>
<p>Read the <a href="https://github.com/ElevenMou/Datelark/blob/main/docs/extending.md">extension reference</a> for supported actions, filters, field bindings and occurrence queries. It includes argument descriptions and examples. Internal classes may change between releases.</p>
<h2>WP-CLI</h2>
<ul>
<li><code>wp datelark import-tec --dry-run</code> previews the migration.</li>
<li><code>wp datelark import-tec</code> copies events and related records.</li>
<li><code>wp datelark import-tec --undo</code> removes imported copies, preserving edited copies by default.</li>
<li><code>wp datelark tec-report</code> reports counts and recurrence shapes for migration troubleshooting.</li>
</ul>
<h2>Source and releases</h2>
<p>See <a href="https://github.com/ElevenMou/Datelark/blob/main/docs/development.md">development instructions</a>, <a href="https://github.com/ElevenMou/Datelark/blob/main/docs/release.md">release instructions</a> and <a href="https://github.com/ElevenMou/Datelark/releases">published releases</a>.</p>
"""),
]

def main():
    output = Path(__file__).resolve().parent.parent / "site" / "docs"
    output.mkdir(parents=True, exist_ok=True)
    for index, (slug, title, description, body) in enumerate(PAGES):
        nav = "\n".join(
            '<li><a href="{}"{}>{}</a></li>'.format(
                "./" if key == "index" else key + ".html",
                ' aria-current="page"' if key == slug else "", escape(label)
            ) for key, label, _, _ in PAGES
        )
        guides = "\n".join(
            '<a class="guide-card" href="{}.html"><strong>{}</strong><span>{}</span></a>'.format(
                key, escape(label), escape(summary)
            ) for key, label, summary, _ in PAGES[1:]
        )
        next_link = '<a href="./">Back to documentation</a>'
        if index + 1 < len(PAGES):
            key, label, _, _ = PAGES[index + 1]
            next_link = '<a href="{}.html">Next guide: {} →</a>'.format(key, escape(label))
        breadcrumb = "" if index == 0 else " / " + escape(title)
        body = body.replace("{{guides}}", '<div class="guide-grid">' + guides + "</div>")
        html = f"""<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{escape(title)} | Datelark</title>
<meta name="description" content="{escape(description)}">
<link rel="icon" type="image/png" href="../assets/favicon.png">
<link rel="stylesheet" href="../style.css">
<link rel="stylesheet" href="docs.css">
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<header class="site-header"><div class="wrap header-inner">
<a class="brand" href="../"><img src="../assets/icon.png" alt="" width="40" height="40"><span>Datelark</span></a>
<nav aria-label="Main"><ul><li><a href="../">Home</a></li><li><a href="./">Documentation</a></li><li><a href="https://github.com/ElevenMou/Datelark">GitHub</a></li></ul></nav>
</div></header>
<div class="docs-layout wrap">
<nav class="docs-nav" aria-label="Documentation"><p>Documentation</p><ul>{nav}</ul></nav>
<main id="main" class="docs-content">
<p class="breadcrumb"><a href="./">Documentation</a>{breadcrumb}</p>
<h1>{escape(title)}</h1>
<p class="docs-lead">{escape(description)}</p>
{body.strip()}
<div class="next-guide">{next_link}</div>
</main>
</div>
<footer class="site-footer"><div class="wrap"><p><a href="../">Datelark home</a> · <a href="https://github.com/ElevenMou/Datelark/discussions">Get help</a></p></div></footer>
</body>
</html>
"""
        (output / (slug + ".html")).write_text(html, encoding="utf-8")

if __name__ == "__main__":
    main()
