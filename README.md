<!-- Copyright 2026 Fliega (https://github.com/Fliega). GNU GPL v3 or later. -->
# Timeline

A question type for Moodle in which students place events on a scaled timeline, sort them into swimlanes and connect causes with effects.

![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
[![Moodle Plugin CI](https://github.com/Fliega/moodle-qtype_timeline/actions/workflows/ci.yml/badge.svg)](https://github.com/Fliega/moodle-qtype_timeline/actions/workflows/ci.yml)
![License GPL v3](https://img.shields.io/badge/license-GPL%20v3-blue)

An ordering question only asks what came first. `qtype_timeline` also asks how far apart things are, which track they belong to and what led to what. Students work on one canvas, and near misses earn partial credit.

Everything runs inside the Moodle page, with no external scripts or services, so it also works on locked-down exam networks.

## Modes

| Mode | Students | Example |
|---|---|---|
| Proportional scale | place cards on an axis of dates, times, numbers or steps | History, geology, pH values, a conference day |
| Multi-track swimlanes | choose the position and the lane | Politics, science and culture side by side |
| Causal chain | connect cards with arrows on a free canvas | Metabolic pathways, troubleshooting |
| Hybrid causal timeline | place cards on the axis and connect them | Outbreaks, chains of liability |

## Features

- **Visual answer key.** Drag cards to their target, drag the handles to widen the tolerance, draw the expected arrows. The same values can be typed into the form.
- **Fair grading.** Full credit inside the tolerance, falling credit outside it, optional credit for the right order, reduced credit for the wrong lane. Arrows are graded by precision and recall, with optional credit for a wrong label or an indirect link.
- **Times of day.** A date and time axis measures exact minutes, from a single day (08:00 to 18:00) to several weeks, with intervals such as 15 min, 2 h or 1 d.
- **Periods.** A card with an end stands for a shift, a reign or an incubation period. Students drag both ends, or use the keyboard, and each end has its own tolerance.
- **Distractor cards.** Plausible cards that should stay in the bank, with a penalty you choose.
- **Rich cards.** Images, audio and formulas in card content.
- **Readable when crowded.** Cards that are close together stack above their pins. Zoom, pan and an overview strip help with dense timelines.
- **Clear review.** Students see which cards are right, how far off the others are and which arrows are missing, on the canvas and as text.
- **Phones and tablets.** On a narrow screen the axis stands upright and the cards wait in a sheet at the bottom. Tap a card, then tap where it belongs; the page still scrolls normally.
- **Upright axis.** Long timelines can run from top to bottom, always or only on narrow screens.
- **Faster authoring.** Start a new question from a sample, paste or upload cards from a spreadsheet, pick a set of arrow labels, change the tolerance or lane of many cards at once and sort cards by position.
- **Try before saving.** Answer the question as a student right on the form, see the score and what each card earned, and get advice while editing, such as tolerance windows that overlap.
- **Undo and redo.** For students and authors, with buttons or Ctrl+Z and Ctrl+Shift+Z.
- **Keyboard and screen readers.** Every action works without a mouse, and changes are announced.
- **Light and dark mode.** Colours come from the theme.
- **Complete Moodle support.** Backup and restore, Moodle XML, question statistics, hints and multiple tries.

## Screenshots

Reviewing a hybrid question:

![Review of a hybrid timeline](docs/screenshots/review.png)

The same review in dark mode:

![Review in dark mode](docs/screenshots/review-dark.png)

Answering in swimlanes:

![Swimlanes](docs/screenshots/swimlanes.png)

Setting targets and tolerances in the visual editor:

![Visual editor](docs/screenshots/author.png)

Building a causal chain:

![Causal chain](docs/screenshots/causal.png)

## Requirements

- Moodle 4.5 LTS to 5.3, with the PHP version that Moodle release needs.
- JavaScript in the browser. Without it, students see their saved answer as text but cannot change it.

## Installation

1. Copy the plugin to `question/type/timeline`. On Moodle 5.1 and later that is `public/question/type/timeline`.
2. Visit *Site administration > Notifications*, or run `php admin/cli/upgrade.php`.
3. Optional: review *Site administration > Plugins > Question types > Timeline*.

### Quick start

1. Add a question of type *Timeline* in a question bank.
2. Choose the mode and the start and end of the axis.
3. Give the cards titles, then drag them to their targets in the visual editor.
4. Set the tolerance and the falloff margin under *Grading*, and preview the question.

### Settings

| Setting | Default | Purpose |
|---|---|---|
| Default mode | Proportional scale | Mode new questions start with. |
| Credit in the wrong lane | 50% | Default for new questions. |
| Credit for correct order | 40% | Default minimum credit when the order rule is on. |
| Credit for a wrong label | 50% | Default for new questions. |
| Credit for an indirect link | 50% | Default when the indirect link rule is on. |
| Penalty per placed distractor | 25% | Default for new questions. |
| Maximum cards per question | 40 | Between 2 and 100. |
| Maximum lanes per question | 8 | Between 2 and 12. |
| Arrow label presets | Biology, law, root cause, project dependencies | One preset per line, as `Name: label \| label`. |

### Cards from a table

Paste rows from a spreadsheet into *Cards from a table*, or upload a CSV file. The first row may name the columns:
`title`, `position`, `end`, `tolerance`, `lane`, `distractor` and `feedback`; without it the columns are read in that order.
Commas, semicolons and tabs work as separators. *Check rows* shows what would be added and why a row would be skipped;
*Add cards* adds the cards after the last filled card.

## Grading

For a card at distance *d* from its target, with tolerance *t* and falloff margin *f*:

- *d* ≤ *t*: 100%.
- *t* < *d* < *t* + *f*: falls in a straight line from 100% to 0%.
- beyond that: 0%, or the credit for correct order if that rule is on.

When cards snap to the ticks, the form refuses a target that no card can reach within its tolerance and names the nearest tick instead. Questions imported or saved before version 1.1.0 with such a target are graded from the nearest tick, so the right answer always earns full marks.

A card with an end is scored by both ends, each as above, and earns the mean of the two. Alternatively, choose overlap scoring: the card earns the share of the placed and the right period that overlaps, and full credit when both ends are within their tolerance.

The position score is the weighted mean of all cards. The arrow score is the F1 value of the arrows drawn against the arrows expected. Hybrid questions combine both with the weight you set, and each placed distractor is deducted at the end.

The rules above are the standard scoring. Under *Grading* you can choose another method for each part:

- **Positions, all or nothing per card:** full credit inside the tolerance window (both ends of a period, and the right lane where lanes count), nothing otherwise.
- **Positions, order only:** each pair of cards with different targets is checked; a card earns the share of its pairs placed in the right order. Distances, tolerances and lanes do not count.
- **Arrows, exact match only:** full credit when exactly the expected arrows are drawn, each with the right label; otherwise nothing.

### Regrading after edits

Every card keeps a key across question versions, backups and Moodle XML. When you add, remove or reorder cards and regrade attempts with the new version, answers follow their cards by key: removed cards drop out and new cards count as not placed. Only a change of mode still blocks regrading.

### Quiz statistics

The responses analysis lists each card as right, too early, too late, near its place but out of order, in the wrong lane or not placed. Each expected arrow is listed on its own (drawn, wrong label, reversed, missing), plus one line for arrows nobody expected.

## Capabilities, web services and privacy

The plugin adds no capabilities; the question bank permissions of Moodle apply. Two AJAX web services, `qtype_timeline_check_draft` and `qtype_timeline_try_draft`, check and grade the form while it is being edited. They store nothing and require the permission to add or edit questions in the context. It stores the last used form defaults of an author as user preferences, which the privacy provider exports. Answers are stored by the question engine of Moodle.

## Limitations

- Dates use the Gregorian calendar. Date axes are measured in years; date and time axes in minutes, without time zones or daylight saving time.
- Positions on the free canvas of a causal chain are not graded, only the arrows and distractors.
- Attempts cannot be regraded with a version that has another mode.

## Roadmap

- Moodle App support.
- Broken and logarithmic axes.
- Free grouping of cards on the canvas.

## Contributing and support

See [CONTRIBUTING.md](CONTRIBUTING.md), [SUPPORT.md](SUPPORT.md) and [SECURITY.md](SECURITY.md). Changes are listed in [CHANGELOG.md](CHANGELOG.md).

## License

Copyright 2026 [Fliega](https://github.com/Fliega). Released under the [GNU GPL v3 or later](LICENSE). Use at your own risk.
