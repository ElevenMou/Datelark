---
title: "Cost, tickets and the event website"
description: "Show a price and link to tickets or the event's own website."
sidebar:
  order: 9
---

## Cost

Under **Status, tickets and links**, type the price in **Cost**. It is shown exactly as you type it, so you choose the wording:

- *Free*
- *€10*
- *$15, $10 for students*
- *Pay what you can*

Leave it empty to show no cost line.

The cost shows on the event page in the **Cost** row and can be placed anywhere with the **Event Cost** block (see [Single-field blocks](/docs/display/field-blocks/)). Search engines get the price in the event data when Datelark can read one:

![The Cost and Event website fields in the Status, tickets and links part of the panel](../../../assets/screens/panel-status.png)

| You type | Google is told |
| --- | --- |
| *Free* | price 0 |
| *€15* or *15 EUR* | 15, in euros |
| *$10 – $20* | 10 (the lowest), in dollars |
| *Pay what you can* | no price |

Write the currency symbol or its three-letter code (EUR, USD, GBP, MAD…) so Google knows which currency it is. If the event's **Status** is **Sold out**, Google is told tickets are sold out.

## Event website

Paste a full address starting with `https://` in **Event website**: a ticket shop, a registration form, the festival's own site.

- On the event page it shows in a **Website** row, as a link.
- The **Event Website Button** block shows it as a button, for example *Get tickets*. See [Single-field blocks](/docs/display/field-blocks/).

If the address does not start with `http://` or `https://`, the panel shows *Enter a full web address, starting with https://* and saving is paused until you fix it.

## Selling tickets

Datelark does not sell tickets itself. It works well next to any ticket or form tool: put the link in **Event website**. Good choices are WooCommerce, a form plugin, or an outside ticket service.
