---
title: "Undo an import"
description: "Remove the copies the importer made, and what is kept."
sidebar:
  order: 4
---

Until you click **Keep the import**, you can undo it.

1. Open **Datelark > Import**.
2. Click **Undo import**.
3. Optionally tick **Also remove events I edited since the import**.
4. Confirm.

Datelark deletes the copies it made: events, then venues, organizers, event series and categories. When it is done it says *Import undone* and how many items were removed.

![The import screen after an undo, saying how many copied items were removed](../../../assets/screens/import-undone.png)

## What is kept

To protect your work, some copies are **not** removed. The screen lists them:

- copies **you edited** after the import (unless you ticked the box above),
- events **visitors commented on** since the import,
- venues, organizers, event series and categories that **other events still use**, for example ones you created yourself,
- copies you **moved to the Trash** yourself (they stay in the Trash).

Things you created in Datelark yourself are never touched, and The Events Calendar's data is never changed.

## If the undo stops halfway

Come back to **Datelark > Import**. It says *An undo was stopped before it finished.* Click **Continue the undo**.

## From the command line

```bash
wp datelark import-tec --undo
wp datelark import-tec --undo --also-edited
```

## After "Keep the import"

Once kept, the copies are ordinary Datelark events and the undo button is gone (the message *This import was kept, so it can no longer be undone.*). You can still delete events by hand.
