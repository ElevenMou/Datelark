# Screen reader check: month calendar

A five-minute check with NVDA and Firefox on Windows. Automated tests already
cover axe, focus and the announcement text; this checks how they sound.

Setup: start the dev site (`npm run env:start`), seed a month with
`npx wp-env run cli wp eval-file wp-content/plugins/datelark/tests/fixtures/month-seed.php 40`,
then open http://localhost:8888/calendar-check/ in Firefox with NVDA running.

1. Press `T` to jump to the table. NVDA should say the caption (the month and
   year), "table with 7 columns", and the number of rows.
2. Move with `Ctrl+Alt+Right` and `Ctrl+Alt+Down`. Each cell should read the
   full day name from the column header, then the full date ("Tuesday 2
   December"), then the events in it. Today's cell should say "current date".
3. On a multi-day event, the link should end with its first and last day, for
   example "Seed event 1, 1 December to 3 December".
4. On a busy day, "+N more" should read "N more events on <day>". Activate it:
   the list should open with focus on that day's heading.
5. `Shift+Tab` back to the header. The next button should read "Next month,
   <month>". Press `Enter`: NVDA should say "Now showing <month>" once, and
   focus should stay on the button.
6. Press `Alt+Left` (Back). The previous month comes back and is announced.
7. On the last month with events, the next button should read as unavailable
   or dimmed, and `Enter` should do nothing.
8. Tab to "List" and press `Enter`: NVDA should say "Now showing <month> as a
   list". Press `H` to move through the day headings.

9. Make the window as narrow as a phone (under 600 px), go back to Month view
   and press `T`. Each cell should read its date and "3 events" or "no
   events", and no event names. Press `Enter` on a day with events: focus goes
   to that day's heading below the table, and `Down` reads its events.
10. Press `Enter` on a day without events: NVDA should say the date and "no
   events" once.

Write down anything read twice, read in the wrong order, or not read at all.
