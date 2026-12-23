# Authoring Timeline questions

Tools for creating and changing questions. The scoring rules are described in [Grading](grading.md).

## Visual editor

Drag cards to their targets, drag the handles to widen the tolerance, and draw the expected arrows. The same values can
be typed into the form. Undo and redo are available as buttons and with Ctrl+Z and Ctrl+Shift+Z.

New questions can start from a sample. The tolerance, lane or weight of several cards can be changed at once, and cards
can be sorted by position. Arrow labels can be taken from the presets of the site.

## Axes and periods

A date and time axis measures exact minutes, from a single day (08:00 to 18:00) to several weeks, with intervals such as
15 min, 2 h or 1 d. Long timelines can run from top to bottom, always or only on narrow screens.

A card with an end stands for a period, such as a shift, a reign or an incubation period. Students drag both ends or use
the keyboard, and each end has its own tolerance.

Cards that are close together are stacked above their pins. Zoom, panning and an overview strip help with dense
timelines.

## Cards from a table

Paste rows from a spreadsheet into *Cards from a table*, or upload a CSV file. The first row may name the columns:
`title`, `position`, `end`, `tolerance`, `lane`, `distractor` and `feedback`. Without it, the columns are read in that
order. Commas, semicolons and tabs work as separators.

*Check rows* shows what would be added and why a row would be skipped. *Add cards* adds the cards after the last filled
card.

## Trying a question

The question can be answered on the form before it is saved. The form shows the score and what each card earned, and
gives advice during editing, for example on tolerance windows that overlap.

## Regrading after changes

Every card keeps a key across question versions, backups and Moodle XML. When cards are added, removed or reordered and
attempts are regraded with the new version, answers follow their cards by key: removed cards are left out, and new cards
count as not placed. Only a change of the mode prevents regrading.
