---
title: "Your first event in five minutes"
description: "A guided walk-through. Create an event, publish it, and show it in a calendar on a page."
sidebar:
  order: 2
---

This walk-through takes you from an empty site to a calendar that visitors can use. You need Datelark installed and active (see [Install Datelark](/docs/getting-started/install/)).

## 1. Create the event

1. In the dashboard, go to **Datelark > Add New Event**.
2. Type a title, for example *Saturday yoga in the park*.
3. In the content area, write what the event is about, as you would in a post. You can use any block: images, lists, buttons.

## 2. Set the date

Open the settings sidebar on the right (the **Settings** button at the top right of the editor if it is closed) and make sure the **Event** tab is selected, not **Block**. Scroll to the **Event details** panel.

![The event editor with the settings sidebar open on the Event tab and the Event details panel showing Starts and Ends](../../../assets/screens/event-editor.png)

1. Under **When**, click the date next to **Starts**. A date picker opens. Pick the day and type the time.
2. Click the date next to **Ends** and set the end time. A new event starts at the next whole hour and lasts one hour, so you often only need to change the start: the end moves with it.
3. If the event lasts all day, turn on **All-day event** instead of setting times.

:::tip
Datelark will not let you save an event that ends before it starts. If the **Publish** button is greyed out, look for a red message in the Event details panel.
:::

## 3. Make it repeat (optional)

Under **Repeat**, choose **Weekly** in the **Repeats** menu. Datelark ticks the week day of your start date. Leave **Ends** on **Never**, or pick an end. The list of **Next dates** below shows exactly which dates the event will have.

Everything about repeats is in [Repeating events](/docs/events/repeating/).

## 4. Add a place (optional)

Under **Where and who**, click in **Venue** and type the place's name, for example *City Park*. If it does not exist yet, choose **Add venue: City Park** and Datelark creates it for you.

## 5. Publish

Click **Publish**. Your event now has its own page at `yoursite.com/events/saturday-yoga-in-the-park/`, and appears in the list at `yoursite.com/events/`. Click **View Event** to see it.

## 6. Show a calendar on a page

1. Go to **Pages > Add New Page** and call it *Calendar*.
2. Click the **+** block inserter, search for **Event Calendar**, and add the **Event Calendar (Month)** block.
3. Publish the page and view it.

Visitors now see a month grid with your event. They can go to the next month, switch to the List, Day or Summary views, open the event, add it to their own calendar, or subscribe to all your events.

## What next

- Learn every field of the [Event details panel](/docs/events/event-details-panel/).
- Make a [proper events page](/docs/getting-started/events-page/) with the Events page pattern.
- Change the calendar's settings: [Event Calendar block](/docs/display/calendar-block/).
