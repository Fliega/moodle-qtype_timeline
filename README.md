# Timeline question type for Moodle

A question type in which students place events on a scaled timeline, sort them into lanes and connect causes with
effects.

[![CI](https://github.com/Fliega/moodle-qtype_timeline/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-qtype_timeline/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-qtype_timeline?include_prereleases&label=release)](https://github.com/Fliega/moodle-qtype_timeline/releases)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Quality](#quality) · [Installation](#installation) · [Grading](docs/grading.md) ·
[Authoring](docs/authoring.md) · [Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Review of a hybrid question with placed cards, tolerances and correct, unexpected and missing arrows](docs/screenshots/review.png)

## Overview

An ordering question assesses only the sequence of events. Timeline also assesses how far apart events are, to which
track they belong and which event led to which. Students work on one canvas, and answers close to the target earn
partial credit.

The question type works with the question bank, quiz statistics, hints and multiple tries of Moodle. It runs within the
Moodle page and loads no external scripts or services.

## Features

| Mode | Task of the student | Examples |
| --- | --- | --- |
| Proportional scale | Place cards on an axis of dates, times, numbers or steps | History, geology, pH values, a conference day |
| Multi-track swimlanes | Choose the position and the lane | Politics, science and culture side by side |
| Causal chain | Connect cards with arrows on a free canvas | Metabolic pathways, troubleshooting |
| Hybrid causal timeline | Place cards on the axis and connect them | Outbreaks, chains of liability |

### Questions

- Axes with dates, exact times of day, numbers or steps, horizontal or upright
- Periods: a card can have a start and an end, each with its own tolerance
- Distractor cards that should stay in the card bank, with a configurable penalty
- Images, audio and formulas on cards

### Grading and review

- Full credit within the tolerance and decreasing credit outside it, with optional credit for the right order and
  reduced credit for the wrong lane
- Arrows graded by precision and recall, with optional credit for a wrong label or an indirect link
- Alternative scoring methods: all or nothing for each card, order only, or exact match of the arrows
- Review on the canvas and as text, with the distance of misplaced cards and missing arrows
- Response analysis for each card and each expected arrow in the quiz statistics

### Authoring

- Visual answer key: targets, tolerances and expected arrows are set by dragging, or typed into the form
- Samples, cards from a spreadsheet table or CSV file, presets for arrow labels, and changes to several cards at once
- Trial of the question on the form before saving, with the score of each card and advice on problems such as
  overlapping tolerances

## Screenshots

**Swimlanes**

![Answering a question with cards in several lanes](docs/screenshots/swimlanes.png)

**Visual editor**

![Visual editor with targets and tolerances of the cards](docs/screenshots/author.png)

**Causal chain**

![Causal chain with cards connected by labelled arrows](docs/screenshots/causal.png)

**Dark mode**

![Review of a hybrid question in dark mode](docs/screenshots/review-dark.png)

## Compatibility

| | |
| --- | --- |
| Component | `qtype_timeline` |
| Install path | `question/type/timeline` |
| Moodle | 4.5 LTS to 5.3 LTS |
| PHP | 8.1 or later, as required by the Moodle release |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 2.0.2 (stable) |
| Dependencies | None |

## Quality

| What | How much, version 2.0.2 |
| --- | --- |
| Unit tests | 192 tests with 1,855 checks, on Moodle 4.5 (PostgreSQL) and 5.3 (PostgreSQL, MariaDB) |
| Browser tests | 15 scenarios with 266 steps in Chrome on Moodle 5.3, among them keyboard, touch and an accessibility check |
| Trial with realistic data | 300 students, 12 questions of all modes, two quizzes with about 300 attempts each: marks, reports, regrading, backup and two restores, copy, course reset and deletion of personal data. 26,000 answers of four question types regraded together, only marks of damaged answers changed |
| Update | Update from 2.0.1 with 298 attempts per quiz: marks and texts compared before and after, only damaged answers changed; 50,000 damaged answers repaired in 48 seconds |
| Outages | Slow, hanging and refusing server and an ended session while the editing form is open: no request sent twice, nothing typed is lost |
| Security | Pages, reports and web services called as teacher, tutor of one group, teacher without a group, student and visitor; broken, invented and very large answers sent to the site |

Not tested: Safari, screen readers in this version, Moodle on Windows servers, and more than 300 students at the same
moment. The figures do not replace a trial on your own site. The [test
plan](https://github.com/Fliega/moodle-qtype_timeline/blob/main/docs/TEST_PLAN.md) describes all cases, the test data
and the measured times.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-qtype_timeline/releases) and upload
   it under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to
   `question/type/timeline` (`public/question/type/timeline` in Moodle 5.1 and later).
2. Open *Site administration > Notifications* and complete the installation.

## Configuration

*Site administration > Plugins > Question types > Timeline*

| Setting | Default | Purpose |
| --- | --- | --- |
| Default mode | Proportional scale | Mode of new questions |
| Credit in the wrong lane | 50% | Default for new questions |
| Credit for correct order | 40% | Default minimum credit if the order rule is on |
| Credit for a wrong label | 50% | Default for new questions |
| Credit for an indirect link | 50% | Default if the indirect link rule is on |
| Penalty per placed distractor | 25% | Default for new questions |
| Maximum cards per question | 40 | Between 2 and 100 |
| Maximum lanes per question | 8 | Between 2 and 12 |
| Arrow label presets | Biology, law, root cause, project dependencies | One preset on each line, as `Name: label \| label` |

## Quick start

1. Add a question of type *Timeline* in a question bank.
2. Choose the mode and the start and end of the axis.
3. Give the cards titles, and drag them to their targets in the visual editor.
4. Set the tolerance and the falloff margin under *Grading*, and preview the question.

[Authoring](docs/authoring.md) describes cards from tables, trying a question and regrading after changes.

## Grading

A card earns full credit within its tolerance. Outside it, the credit falls in a straight line to 0% at the falloff
margin. The position score is the weighted mean of all cards. The arrow score is the F1 value of the drawn arrows
against the expected ones. Hybrid questions combine both with a weight, and each placed distractor is deducted at the
end.

[Grading](docs/grading.md) contains the formulas, the rules for periods and the alternative scoring methods.

## Web services

| Function | Access | Purpose |
| --- | --- | --- |
| `qtype_timeline_check_draft` | Permission to add or edit questions in the context | Check the question on the editing form. Stores nothing. |
| `qtype_timeline_try_draft` | Permission to add or edit questions in the context | Grade a trial answer on the editing form. Stores nothing. |

## Security and privacy

The plugin defines no capabilities of its own; the question bank permissions of Moodle apply. Answers are stored by the
question engine. The last used form defaults of an author are stored as user preferences, which the Privacy API exports.

## Backup and restore

Backup, restore and Moodle XML are supported. Every card keeps a key across question versions, backups and Moodle XML,
so that answers can be assigned to their cards when attempts are regraded.

## Accessibility

Every action can be carried out with the keyboard, and changes are announced to screen readers. The review is also
available as text. On narrow screens the axis is upright, and cards are placed by tapping a card and then its position.
Undo and redo are available for students and authors.

## Known limitations

- Dates use the Gregorian calendar. Date axes are measured in years; date and time axes in minutes, without time zones
  or daylight saving time.
- Positions on the free canvas of a causal chain are not graded, only the arrows and distractors.
- Attempts cannot be regraded with a version that has another mode.
- Answering needs JavaScript. Without it, students see their saved answer as text but cannot change it.

## Roadmap

- Moodle App support
- Broken and logarithmic axes
- Free grouping of cards on the canvas

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](https://github.com/Fliega). Licensed under the [GNU General Public License v3 or
later](LICENSE). Provided without warranty; use at your own risk.
