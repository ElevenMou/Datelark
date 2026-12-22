---
title: "Install Datelark"
description: "What Datelark needs, how to install it, and how updates reach your site."
sidebar:
  order: 1
---

## What you need

- WordPress **6.9** or newer
- PHP **8.1** or newer
- Any theme. Block themes (such as Twenty Twenty-Five) get ready-made event templates; classic themes work too, see [Block themes and classic themes](/Datelark/docs/display/themes/).

Datelark has no other requirements: no page builder, no extra plugin, no account.

## Install from GitHub (today)

Datelark is waiting for its WordPress.org listing. Until then, you install it from a zip file:

1. Open the [latest Datelark release on GitHub](https://github.com/ElevenMou/Datelark/releases/latest) and download **datelark.zip**. Do not download "Source code": that is the developer copy and is not ready to install.
2. In your WordPress dashboard, go to **Plugins > Add New Plugin** and click **Upload Plugin** at the top.
3. Click **Choose file**, pick `datelark.zip`, then click **Install Now**.
4. Click **Activate Plugin**.

A new **Datelark** menu appears in the dashboard, with a calendar icon.

## Install from WordPress.org (once listed)

1. Go to **Plugins > Add New Plugin**.
2. Search for **Datelark**.
3. Click **Install Now**, then **Activate**.

## Updates

- Once Datelark is on WordPress.org, your site gets updates from there, like any other plugin, also if you first installed it from GitHub. Both use the same `datelark` folder, so nothing needs to move.
- Until then, to update by hand: download the new `datelark.zip`, go to **Plugins > Add New Plugin > Upload Plugin**, upload it, and choose **Replace current with uploaded** when WordPress asks. Your events and settings are kept.

## What happens when you activate it

- Datelark creates one database table that stores the dates of your events, so calendars stay fast even with many repeating events.
- It adds the addresses `/events/` and `/event-category/…/` to your site. If you already have a page called "events", see [Event pages and addresses](/Datelark/docs/display/addresses/).
- If The Events Calendar is installed, a notice on Datelark's own screens offers to copy your events. Nothing is copied until you ask. See [Switching from The Events Calendar](/Datelark/docs/switching/overview/).

Datelark shows no notices outside its own screens and sends nothing to any outside server.

## Deactivating and deleting

- **Deactivate** keeps all your events. Reactivate at any time and everything is back.
- **Delete** (on the Plugins screen, after deactivating) removes Datelark's files but **keeps your events, venues, organizers and categories**, so you can reinstall later without losing anything.

To remove all Datelark data as well when you delete the plugin, turn on the removal setting first. It has no screen on purpose; run this with [WP-CLI](https://wp-cli.org/) before deleting:

```bash
wp option update datelark_remove_data_on_uninstall 1
```

Then deleting the plugin also deletes every event, venue, organizer and event category, and Datelark's table. This cannot be undone, so make a backup first.

## Next step

[Create your first event](/Datelark/docs/getting-started/first-event/).
