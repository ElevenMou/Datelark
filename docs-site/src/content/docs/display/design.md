---
title: "Matching your design"
description: "Colors, fonts, spacing and category colors in Datelark's blocks."
sidebar:
  order: 9
---

Datelark's blocks take your theme's fonts, colors and link styles, so they fit in without work. When you want to change something:

## Block styles

Select a calendar or list block and open the **Styles** tab of the sidebar (the half-filled circle). Depending on your theme you can set:

- **Color**: text, background and link colors,
- **Typography**: font size and line height,
- **Dimensions**: padding and margin.

The **Align** button in the block toolbar makes the Event Calendar **wide** or **full width**, if your theme supports it.

## Theme-wide styles

In a block theme, **Appearance > Editor > Styles > Blocks** lets you style every Event Calendar or Upcoming Events block at once.

## Category colors

The color bars beside events come from each category's **Calendar color**. Pick colors that can be told apart and are strong enough to see; Datelark warns you when one is too pale. See [Categories and colors](/Datelark/docs/events/categories/).

## Dark themes

Datelark's lines and borders are drawn from the text color, so they work on light and dark backgrounds alike.

## Custom CSS

Each part has a class starting with `datelark-`, for example `.datelark-month`, `.datelark-list` and `.datelark-details`. In a block theme, add CSS in **Appearance > Editor > Styles > ⋮ > Additional CSS**; in a classic theme, in **Appearance > Customize > Additional CSS**.

Example: make the "Featured" label orange.

```css
.datelark-featured {
	background: #f60;
	color: #fff;
}
```

Class names can change between major versions; the changelog says when.
