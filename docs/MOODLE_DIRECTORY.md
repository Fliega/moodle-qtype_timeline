# Listing for the Moodle plugins directory

## Name

Timeline: chronology and cause-effect question type

## Short summary

Timeline question type for Moodle quizzes (4.5 to 5.3): students drag events onto a scaled axis, sort them into lanes and draw arrows from causes to effects. Marked automatically, with partial credit for near misses.

## Description

Most history students can put four events in order. Fewer can say that the first two are a year apart and the last two half a century. An ordering question does not show the difference, and it cannot ask which event led to which.

Here the distance counts. An answer that is two years off can still earn part of the marks, and one that is fifty years off earns none. You set the limits.

### Tasks you can build

- One axis, for the dates of a revolution, geological periods, pH values or the timetable of a conference day
- Several lanes side by side, for example politics, science and culture, where the lane counts too
- A causal chain without an axis, for metabolic pathways or the search for a fault
- An axis with arrows, for the course of an outbreak or a chain of liability

The axis can show dates, exact times, numbers or simple steps. A card can stand for a moment or for a period with a start and an end. Cards may contain images, audio and formulas, and you can mix in distractors that belong nowhere.

### How marking works

Marking is automatic. Each card has a tolerance: inside it, the student gets full credit. Outside, the credit falls evenly until it reaches zero at a margin you choose. On top of that, you can

- give some credit for the right order when the position is wrong
- reduce the credit for a card in the wrong lane
- deduct marks for each distractor that was placed
- accept an arrow with a wrong label, or an indirect link, for part of the marks

Expected arrows that are missing and arrows that should not be there both lower the arrow score. Stricter methods are available too: all or nothing for each card, order only, or an exact match of the arrows.

The review shows the answer on the axis, together with a text version that says how far a card was off. What students see depends on the review options of the quiz. In the quiz statistics, each card and each expected arrow has its own analysis, which shows whether a class tends to place an event too early or too late.

### Preparing a question

1. In a question bank, add a question of the type Timeline and choose the mode.
2. Enter the start and end of the axis.
3. Add cards by hand, paste them from a spreadsheet or upload a CSV file. Samples for history, project plans, pathways and incident logs are included.
4. Drag the cards to their right places and set the tolerance.
5. Try the question as a student on the same form. You see the score of each card before you save.

### Access without a mouse

Every step works with the keyboard, and changes are announced to screen readers. On narrow screens the axis stands upright, and a card is placed by tapping it and then the position. Students can undo and redo.

### For administrators

Install the plugin under Site administration > Plugins > Install plugins. Under Plugins > Question types > Timeline you can set default credits, the maximum number of cards (40) and lanes (8), and lists of arrow labels for your subjects. No other plugin is required, and nothing is loaded from other sites.

There are no new capabilities: whoever may write questions can use this type. Student answers belong to the quiz attempt in Moodle and are exported and deleted with it. Beyond that, only the last form settings of each author are stored, as user preferences that the Privacy API can export.

### Known limits

- The Moodle app cannot show this question type yet.
- Answering needs JavaScript.
- Dates follow the Gregorian calendar, and times ignore time zones.
- In a causal chain without an axis, the arrows are marked but the position of the cards is not.
- After a change of mode, earlier attempts cannot be regraded.

## Tags

question type, timeline, chronology, history, cause and effect, drag and drop, sequencing, quiz

## Links

- Source code: https://github.com/Fliega/moodle-qtype_timeline
- Documentation: https://github.com/Fliega/moodle-qtype_timeline#readme
- Issue tracker: https://github.com/Fliega/moodle-qtype_timeline/issues
