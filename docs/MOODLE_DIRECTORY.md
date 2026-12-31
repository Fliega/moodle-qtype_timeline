# Listing for the Moodle Marketplace

## Name

Timeline: chronology and cause-effect question type

## Short summary

A Moodle quiz question about when things happened and what caused them. Students place events on a time axis and draw arrows between them. Marked automatically, and a near miss still earns part of the marks. For Moodle 4.5 to 5.3.

## Description

Ask a class to put four events of an outbreak in order: first case, market closure, peak, start of vaccination. Many will get it right, and you still do not know whether they think the market closed after ten days or after two weeks, or whether they believe the closure caused the peak.

Timeline is a question type for exactly that. Students drag the events onto an axis with real distances and connect them with arrows. Moodle marks the answer.

**An example, with marks**

Say the market closed on day 10, and a student puts it on day 14. You allowed two days either way and let the marks run out over the next four. The student gets half the marks for that card. The first case and the peak are in the right place and get full marks. Vaccination was forgotten and gets none.

The arrows are marked separately. You expected three, the student drew two, and one is right. That gives 40% for the arrows. Drawing arrows everywhere does not pay, because wrong ones lower the result. How much cards and arrows count is up to you.

Afterwards the student sees the axis again, with the right places, the distance in days and the missing arrows. The same is there as text. When it is shown depends on the review options of your quiz.

**Other subjects**

A geology question needs millions of years, a chemistry question needs pH values, a nursing question needs the hours of a shift. The axis takes dates, times, numbers or plain steps, and an event may have a start and an end. Lanes put politics, science and culture side by side. For a metabolic pathway or a fault in a network, leave out the axis and use only cards and arrows.

If you would rather keep it strict, mark each card all or nothing, or count only the order.

**How long does it take to write one?**

That depends on your material. If the events are in a spreadsheet, paste the rows. Then drag each card to its place and pull the handles until the tolerance is right. You can answer the question on the same form before saving and see the marks. If you find a mistake after the test, correct the question and regrade; answers stay with their cards.

**Keyboard, screen reader, phone**

Everything can be done with the keyboard, and changes are announced to screen readers. On a phone the axis runs from top to bottom, and tapping replaces dragging.

**What it cannot do**

It does not work in the Moodle app, and it needs JavaScript. Dates follow the Gregorian calendar and ignore time zones. There are no logarithmic axes. In a chain without an axis only the arrows are marked, not where the cards lie. Once students have answered, changing the mode of a question rules out a regrade.

**For the person who installs it**

No other plugin is needed, no outside service is contacted, and there are no new permissions: whoever may write questions can use it. Defaults and limits, such as 40 cards for each question, are under Site administration > Plugins > Question types > Timeline.

**Personal data**

Answers are part of the quiz attempt and are exported and deleted with it. The plugin itself only remembers the last form settings of each author, and the Privacy API exports them.

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Timeline. When did it happen? And what led to what? A marked answer about an outbreak: two cards in place, one four days late, one not placed, one arrow right and one not expected.
2. A quiz question with a timeline from 1950 to 2000 and three tracks. The learner drags events such as the moon landing to their year.
3. The answer after submitting: events within the tolerance are green, a late one gets partial credit, and missing arrows between cause and effect are named.
4. The editor with a cause and effect diagram about blood sugar: cards, arrows, and whether they activate or inhibit.
5. The editor of a timeline: the teacher drags each event to its year and sets with green handles how exact an answer has to be.

## Tags

question type, timeline, chronology, history, cause and effect, drag and drop, sequencing, quiz

## Links

- Source code: https://github.com/Fliega/moodle-qtype_timeline
- Documentation: https://github.com/Fliega/moodle-qtype_timeline#readme
- Issue tracker: https://github.com/Fliega/moodle-qtype_timeline/issues
