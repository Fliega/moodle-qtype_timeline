# Changelog

All notable changes to the Timeline question type are listed here.

## 2.0.5

### Fixed

- Deleting a question left the pictures and other files of its cards on the server. They are now deleted with it, and the
  update removes those that earlier versions left behind. Files of existing questions are not touched.

## 2.0.4

### Changed

- Every template and stylesheet names its copyright holder and licence, as Moodle asks for. Nothing changes in use.

## 2.0.3

### Fixed
- Titles of cards, names of tracks and labels of arrows were cut at a "<": "Low if p<0.05" became "Low if p". They now stay
  as typed, in the form, in the import table, in Moodle XML and on the page of the student. Titles that were cut when they
  were saved have to be typed again.
- A second finger on the canvas pulled the dragged card away from the first one.
- Holding Enter at the end of an arrow started the next arrow, and holding E switched between the card and its end.
- After a period was taken off the axis, by Undo or in the form, the arrow keys still moved its end when it was placed again.
- An arrow could be started from a card whose title was removed meanwhile.
- *Try it as a student*: when the server did not answer, a window with a technical message opened. Now a note says so, the
  cards stay, and the check can be repeated. A result that arrives after the answer was changed is no longer shown.
- The keyboard focus was lost after *Check answer* and *Change the answer*.
- The notes below "Worth a look" could show the result of an earlier check.
- A form whose session has ended asks nothing any more while its tab is in the background. Such a request could end the new
  login in another tab.
- Tables saved by a spreadsheet program in the Windows character set lost their umlauts and accents.

## 2.0.2

### Security
- The addresses of pictures in cards contained the numbers under which the cards are stored. These follow the order in
  which the author entered them, which is often the right one. The addresses now contain the place of the card in the
  shuffled bank. Questions and attempts need no change.
- Files of a card are given out only for cards of the question in the attempt, and files of feedback only for cards whose
  feedback is shown at that moment.

### Fixed
- The editing form showed tolerance 0 and weight 1 for every card and weight 1 for every arrow, whatever was stored. Who
  opened a question and saved it, even without a change, replaced the stored values and so changed the marks. Now the form
  shows what is stored. **Please check the tolerance and the weights of questions that were edited since they were first
  created:** values that were replaced cannot be recognised by the update. An earlier version of the question in the
  question bank still has them. After a correction, regrade the quiz.
- An axis without minor ticks got minor ticks at a distance of 1 when the question was opened and saved.
- In a quiz with several tries, "Clear incorrect responses" emptied the whole canvas for the next try and also lost the
  cards that were right. Now only wrong cards and arrows go back. The update repairs answers that were stored damaged;
  attempts that were already graded get their marks back when they are regraded.
- The editing form stays open when the session has ended. Until now the check in the background sent the author to the
  login page, and everything typed was lost. Requests to a server that does not answer end after a minute.
- *Try it as a student* and the checks work with titles such as "pH<7". They failed on Moodle 4.5, and Moodle 5.3 showed
  the title cut off.
- *Try it as a student* uses the scoring methods chosen on the form. It always graded with the standard methods.
- Feedback for arrows, and feedback from a pasted or imported table, is no longer cut at a "<", as in "p<0.05".
- The quiz statistics show "&" in card titles instead of "&amp;amp;".
- On Moodle 4.5, the messages for screen readers were visible below the canvas, states had no colour, and the buttons of
  the toolbar touched each other. The question, the review and the form look the same as on Moodle 5.3 now.
- Every move of a card wrote an error to the browser console.

## 2.0.1

### Security
- Card titles and preset names are escaped in the lists of the editing form. A prepared link to that form could run a
  script in the browser of a teacher or administrator who opened it. Updating is recommended for every site.
- The feedback list shows how far a card is off only when "Right answer" is shown, and the status of cards and arrows
  only when "Whether correct" is shown. The feedback written by the author still follows "Specific feedback".
- During an attempt, cards are numbered by their place in the shuffled card bank. The page used to contain their numbers
  in the question, which could reveal the order in which the author entered them. Answers from earlier attempts keep
  their meaning and their marks, and attempts in progress can go on.

## 2.0.0

### Added
- Cards keep a stable key across question versions, backup, restore and Moodle XML. Existing cards are keyed by their
  number.
- Attempts can be regraded with a version whose cards were added, removed or reordered. Answers follow their cards by
  key; only a change of mode still blocks regrading.
- Scoring methods per question: for positions the standard rules, all or nothing per card, or order only (rank
  correlation); for arrows precision and recall, or exact match only. Questions that name a method this site does not
  have are graded with the standard one, and teachers see a notice.
- Quiz statistics tell too early from too late, out of order and wrong lane, and list every expected arrow as its own
  part (drawn, wrong label, reversed, missing), plus a part for unexpected arrows.

### Changed
- The single statistics part for all arrows is replaced by one part per arrow.

## 1.3.0

### Added
- Samples to start a new question from: history, project plan, pathway and incident log.
- Cards from a table: paste rows from a spreadsheet or upload a CSV file, check them, then add them as cards. Rows with
  errors are listed with the reason and are not added.
- Arrow label presets, set by the administrator, applied with one click.
- Change the tolerance, lane or weight of several cards at once, and sort cards by position.
- Try the question as a student on the form, without saving, and see the score per card.
- Advice while editing: targets outside the axis, targets that cannot be reached, overlapping tolerance windows and
  arrows that are missing.

## 1.2.0

### Added
- Date and time axis: positions in exact minutes, written as 2026-03-01 08:30 or, for a single day, as 08:30.
  Intervals and tolerances take a unit: 15 min, 2 h, 1 d or 1 w. The date axis in years is unchanged.
- Cards with an end stand for a period. Students drag the card and the handle at its end, or press E to move the end with
  the arrow keys. Each end has its own tolerance.
- Scoring of periods: start and end separately (default), or by overlap with the right period. Order credit compares the
  starts.
- Review shows how far both ends are off and the right period as a dashed outline.
- Backup, restore, Moodle XML and the visual editor carry the new fields. Questions, files and answers from 1.1 and earlier
  keep working and keep their grades.

## 1.1.0

### Fixed
- With snapping on, a target between two ticks with a small tolerance could not be reached, so even the right answer
  lost marks. The form now refuses such a card and names the nearest tick, Moodle XML import warns about it, and
  grading measures from the nearest tick when the target itself cannot be reached. Regrading repairs older attempts.
- Values with decimals, such as a minor tick of 0.25, keep their decimals on the canvas and in the form.
- New questions start with a minor tick of one year, so every year can be used as a target.

### Added
- Orientation setting: horizontal, vertical, or automatic, which turns the axis upright on narrow screens.
- Touch layout for phones: the card bank becomes a sheet at the bottom, controls are at least 44 pixels, and a card is
  placed by tapping it and then the canvas.
- Undo and redo for students and authors, with buttons, Ctrl+Z and Ctrl+Shift+Z, announced to screen readers.
- Arrow keys follow the direction of the axis.

## 1.0.0

### Added
- Interactive canvas for students: drag and drop, zoom, pan and overview strip, cards that stack instead of overlapping,
  arrows drawn with two clicks, and full keyboard control with screen reader announcements.
- Visual editor on the question form: drag cards to set targets, drag handles to set tolerances, draw the expected arrows.
  The canvas and the form fields always show the same data.
- Review overlay with coloured pins, outlines at the right position, distances and missing arrows. All of it is also
  available as text.
- Light and dark mode, using the colours of the theme.
- Backup, restore and duplication of questions with their swimlanes, cards, arrows and files. Identical questions of a shared
  question bank are reused on restore.
- Tests for attempts, form validation, Moodle XML import and export, and Behat features for authors and students.

## 0.1.0

### Added
- Database schema for options, swimlanes, event cards and expected arrows, with a first upgrade step that renames
  tables left by an earlier build with another schema and recreates them from `install.xml`.
- Question type and question classes for the four modes: proportional scale, multi-track swimlanes, causal chain and
  hybrid causal timeline.
- Grading engine: tolerance window with linear falloff, swimlane multiplier, relative order fallback, arrow precision and
  recall (F1) with label and transitive credit, hybrid weighting and distractor penalties.
- Site defaults and limits in the admin settings, privacy provider for the author preferences.
- Repository files, CI on Moodle 4.5 LTS to 5.3 and main, release workflow.
