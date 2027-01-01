# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Database: ______  Browser: ______

## Setup

- Moodle 4.5 to 5.3 with PHP 8.1 or later, PostgreSQL or MariaDB, on a site that is only for testing
- The plugin in `question/type/timeline` (from Moodle 5.1 on `public/question/type/timeline`) and installed under *Site
  administration > Notifications*
- *Site administration > Development > Debugging* on DEVELOPER, and `composer install` in the folder of Moodle. The
  script below needs both.
- Chrome or Firefox, and a phone or the phone view of the browser with 390 pixels width

From the folder of Moodle (below `public` from Moodle 5.1 on):

```bash
php question/type/timeline/tests/real/seed.php --students=300 --password=choose-one
```

The script takes about half a minute. It prints the addresses of the quizzes and the names of the people. Delete the
course afterwards to remove everything except the people.

## Test data

| Data | Content |
|---|---|
| Course | "Trial A & B: p<0.05 (timeline)", six separate groups, among them `Lab "B" & <i>co</i>` |
| Students | 300, names such as `<b>Ann</b>`, D'Arcy, 李 and Мария; every fiftieth is in no group |
| `...teacher` | teacher, sees all groups |
| `...tutor` | non-editing teacher, only in `Lab "B" & <i>co</i>` |
| `...nogroup` | non-editing teacher without a group |
| Quiz "Timeline: all kinds" | 12 questions, deferred feedback, one finished attempt per student |
| Quiz "Timeline: several tries" | the same questions, "Interactive with multiple tries" |
| Answers | for each question about 40 % right, 30 % partly right, 20 % wrong, 10 % empty |

| Question | Mode and setting |
|---|---|
| 1 to 5 | proportional scale: tolerance, all or nothing, order only, shuffled without snapping, numeric axis in pH |
| 6, 7 | tracks: tolerance; all or nothing on an upright axis |
| 8, 9 | periods: start and end; overlap |
| 10, 11 | arrows: with indirect links; exact |
| 12 | axis and arrows |

## Automatic tests

| What | Command | Passed when |
|---|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite qtype_timeline_testsuite` | no failures, no deprecations |
| One test | `vendor/bin/phpunit --filter test_titles_with_less_than` | no failures |
| Browser tests | `php admin/tool/behat/cli/run.php --tags=@qtype_timeline` | all scenarios pass |
| JavaScript tests | `node --test 'tests/js/*.test.mjs'` in the plugin, with Node 22.15 or newer | `fail 0` |
| One file of them | `node --test tests/js/answering.test.mjs` | `fail 0` |
| Style | `moodle-plugin-ci phpcs --max-warnings 0 question/type/timeline` | no output |
| JavaScript and styles | `npx grunt amd stylelint` in the plugin | no changes in `amd/build` |

Cases marked (automatic) are also covered by one of these tests. Try them by hand after changes to the page.

## Short round

- [ ] TP-01 Open "Timeline: all kinds" as `...teacher` and preview question 1. Four cards are in the card bank, the axis
  runs from 1700 to 1900. (automatic)
- [ ] TP-02 Drag "Declaration of Independence" to 1776 and submit. The review marks this card as right.
- [ ] TP-03 Press Tab until a card in the bank has the focus, then Enter. It is placed in the middle of the axis. The
  arrow keys move it, Delete returns it to the bank. (automatic)
- [ ] TP-04 Preview question 10 "Arrows: indirect links count". Draw an arrow from one card to another and give it a
  label. (automatic)
- [ ] TP-05 Edit question 1, choose *Try it as a student*, place a card, *Check answer*. A score and the status of each
  card appear.
- [ ] TP-06 Paste a table with a new card into the import on the form, preview it, add it and save. The card is there.
  (automatic)
- [ ] TP-07 Open the review of one attempt as the student. Placed cards, targets and feedback fit together.
- [ ] TP-08 Open the statistics of the quiz and then question 5. The card is called "Water & salt".
- [ ] TP-09 Export the question bank category as Moodle XML and import it into another quiz. The preview looks the same.
- [ ] TP-10 Open an attempt with 390 pixels width. Tap a card, then the canvas. The card is placed there. (automatic)
- [ ] TP-11 Look at the browser console on the attempt, the review and the form. No errors of the plugin.
- [ ] TP-69 On Moodle 4.5, move a card in an attempt, open the review, and use *Try it as a student* in the form, each
  with 390 and with 1366 pixels width. No announcement for screen readers is visible, every state is a coloured badge,
  and the buttons do not touch.

## Answering, as a student

- [ ] TP-20 Question 1: place the three cards with a target, leave the distractor in the bank, finish. 1.00 of 1.00.
- [ ] TP-21 Question 1: leave one of the three cards that have a target in the bank. 0.67.
- [ ] TP-22 Question 2 "all or nothing": place one card 9 years off, the others right. 0.67. The same in question 1
  gives 0.73.
- [ ] TP-23 Question 3 "order only": all cards in the right order, but far from their targets. Full marks. (automatic)
- [ ] TP-24 Question 5: titles show in full as `Lemon juice (pH<7)`, `Water & salt`, `Lauge für "Seife"` and `Milk 牛奶`, in
  the bank, in the list of arrows and in the review. (automatic)
- [ ] TP-25 Question 6 "Tracks": one of four cards at the right time in the wrong lane gives 0.88.
- [ ] TP-26 Question 8 "Periods": place a card with an end, press E, stretch it with the arrow keys. (automatic)
- [ ] TP-27 Question 10: draw A to C where A to B to C is expected. The indirect link earns partial credit.
- [ ] TP-28 Question 12 "Axis and arrows": arrows follow their cards when these are moved; deleting a card deletes its
  arrows.
- [ ] TP-29 Ctrl+Z and Ctrl+Shift+Z step back and forward, also after a card was deleted.
- [ ] TP-30 Go to another page of the quiz and back, then reload. Cards and arrows are where they were.
- [ ] TP-31 End the session in a second tab and press *Next page*. After the login the last saved answer is there.
- [ ] TP-32 Quiz "several tries", question 1: two cards right, two wrong, *Check*, *Try again* with "Clear incorrect
  responses" in the hints. The two right cards stay, the two wrong ones are back in the bank. (automatic)
- [ ] TP-33 The same with an empty answer, and with all cards wrong: the next try starts with an empty canvas.

## Review and review options

- [ ] TP-40 Switch off "Right answer" in the quiz. The review shows neither targets nor how far a card is off, and the
  page source does not contain them. (automatic)
- [ ] TP-41 Switch off "Whether correct". The status of cards and arrows is gone. (automatic)
- [ ] TP-42 Switch off "Marks". No score appears in the feedback list.
- [ ] TP-43 During an attempt, the page source contains no targets, tolerances or weights. (automatic)
- [ ] TP-45 Put a picture into the text of each of four cards and start an attempt. All pictures are shown. In their
  addresses (".../qtype_timeline/nodecontent/attempt/question/number/file") the numbers are 1 to 4 in the order of the
  card bank, not the order in which the cards were entered. (automatic)
- [ ] TP-46 Copy the address of a picture from TP-45. Change the number to 5 and to the id of the card in the table
  `qtype_timeline_nodes`: not found. Change "nodecontent" to "nodefeedback" during the attempt: not found. (automatic)
- [ ] TP-47 Put a picture into the feedback of the cards, submit and open the review, then switch off "Specific feedback"
  and load the address of such a picture again. It is shown before and refused afterwards. (automatic)
- [ ] TP-44 Write the feedback "Wrong when p<0.05 & n>30" for an arrow, save, answer wrongly. The whole text appears.
  (automatic)
- [ ] TP-70 On a tablet, drag a card with one finger and touch the canvas with a second one at another place. The card stays
  under the first finger and drops where this one is lifted. (automatic)
- [ ] TP-71 Question 12: choose *Draw arrow*, press Enter on the first card, then hold Enter on the second one for two
  seconds. One arrow is there, and no other one has been started. Hold E on a card with an end: the arrow keys still move
  the end. (automatic)
- [ ] TP-72 Question 8: place a period, press E, then Ctrl+Z until the card is back in the bank. Place it again and press an
  arrow key. The whole card moves, not only its end. (automatic)
- [ ] TP-73 Put question 1 and question 12 on the same page. Ctrl+Z, Delete and the arrow keys change only the question
  whose card has the focus, and both answers are there after *Previous page* and *Next page*. (automatic)

## Authoring, as a teacher

- [ ] TP-50 Create a question of each mode with *Start from a sample*, save it and open it again. All fields are as
  before.
- [ ] TP-51 Drag a target in the visual editor. The number field follows, and the other way round. (automatic)
- [ ] TP-52 Give two cards overlapping tolerances. A note appears below "Worth a look". (automatic)
- [ ] TP-53 Choose "Order only" as scoring and use *Try it as a student* with cards in the right order at wrong places.
  100 %. (automatic)
- [ ] TP-54 Name a card "Acid, pH<7 & weak" and use *Try it as a student*. The trial works and names the card in full.
  (automatic)
- [ ] TP-55 Import a table with a wrong date and a missing title. The preview names both rows, nothing is added.
- [ ] TP-56 Log out in a second tab, then change a target on the form. The form stays, a note says that the session has
  ended, and the texts are still there. Log in again in the second tab, reload nothing, and save. (automatic)
- [ ] TP-57 Stop the web server while the form is open and change a target. The form stays usable; the check works again
  when the server is back.
- [ ] TP-58 Open the question as `...tutor`. The editing form is refused.
- [ ] TP-59 Open a question whose cards have the tolerances 0.5, 3 and 7 and the weights 2, 0.5 and 0, a schedule with
  "7 min" and "1 h 30 min", an end tolerance of "3 min" and no minor ticks, and a map whose arrows have the weights 2,
  0.5 and 5. The form shows these values. Save without a change, once directly and once after "add more" of cards, tracks
  and arrows: the XML export and the marks are the same as before. Repeat it with a duplicate of the quiz and with an
  import of the export. (partly automatic)
- [ ] TP-74 Use *Try it as a student*, place a card, stop the web server and press *Check answer*. A note says that the
  server did not answer, no window opens, and the cards stay. Start the server and press the button again: the result
  appears. (automatic)
- [ ] TP-75 Slow the connection down in the browser tools, press *Check answer* and go back to *Edit the answer* at once.
  The result does not cover the editor when it arrives, and the targets can be moved. (automatic)
- [ ] TP-76 With the keyboard only: *Check answer*, then *Change the answer*. The focus goes to the other button each time,
  never to the top of the page. (automatic)
- [ ] TP-77 Save a table in a spreadsheet program on Windows as "CSV (semicolon delimited)", with the titles `Säure` and
  `Größe`, and choose the file in the import. The letters are right. The same with "CSV UTF-8". (automatic)
- [ ] TP-78 Name a track "Age<18", an arrow label "p<0.05" and a card "R<1 & falling", save, and answer the question as a
  student. All three appear in full, also in the review and in the Responses report. (automatic)
- [ ] TP-79 Log out in a second tab, change a target so that the note about the session appears, and change it again. Log in
  in the second tab and wait a minute there. The new login holds; back on the form, the check works again. (automatic)
- [ ] TP-80 Put a picture on a card, save, copy the address of the picture, and delete the question. The address no longer
  works. A second question with the same picture still shows it. (automatic)

## Reports, regrading and copies, as a teacher

- [ ] TP-60 Open the reports Grades, Responses and Statistics of "Timeline: all kinds". 300 attempts, names such as
  `<b>Ann</b>` appear as text, no error.
- [ ] TP-61 As `...tutor`, the same reports list only the own group. As `...nogroup`, they show no students.
- [ ] TP-62 Change the target of a card, save, and regrade all attempts. Only marks of this question change. (automatic)
- [ ] TP-63 Remove a card and add another one, save, regrade. Answers follow their cards, the new card counts as not
  placed. (automatic)
- [ ] TP-64 Change the mode and regrade. The regrade is refused with an explanation. (automatic)
- [ ] TP-65 Duplicate the quiz. The copy has 12 questions and no attempts.
- [ ] TP-66 Back up the course with users and restore it as a new course. Number of attempts, marks and answers are the
  same. (automatic)
- [ ] TP-67 Reset the course with "Remove all quiz attempts". No attempts are left, the questions work.
- [ ] TP-68 Export and delete the data of one student under *Data requests*. The export contains the answers; afterwards
  the attempts of this student are gone, all others remain.

## Real test

300 students, 12 questions of all modes, 298 or more finished attempts per quiz.

1. Run the script. Open every report of both quizzes as teacher, tutor and the teacher without a group.
2. Answer both quizzes yourself, once with the mouse, once with the keyboard only, once on a phone.
3. Answer a quiz that also contains other question types on the same page. Arrow keys and shortcuts act only on the
   focused question.
4. Regrade everything without a change. No mark may differ.
5. Install the previous release, make attempts, then update. Marks and texts of finished attempts are the same as
   before, except for answers that were stored damaged.
6. Edit and save every question without a change and compare the XML export before and after.

| Measured with version 2.0.2 | Result | Limit |
|---|---|---|
| Review of 12 questions | 0.3 s, 79 database reads | 1.5 s |
| Editing form | 0.5 s, 363 database reads | 2 s |
| Responses report, 30 rows of 298 | 0.5 s | 3 s |
| Statistics, calculated anew from 298 attempts | 1.0 s | 10 s |
| 298 attempts with 12 answers each, submitted and graded | 16 s | 60 s |
| Backup and two restores with 298 attempts | under 50 s | 3 minutes |
| Update of 50,000 damaged answers from 2.0.1 | 48 s | 3 minutes |

Moodle 5.3, PHP 8.4, PostgreSQL, December 2026, one computer for server, database and browser.

## Tracing a problem

- Answers are in the table `question_attempt_step_data`, name `answer`: `p` holds the place of each card, `e` the
  arrows. The cards of the question are in `qtype_timeline_nodes`, the expected arrows in `qtype_timeline_edges`.
- The visual editor stays empty: look at the note above it. It needs a valid start, end and tick interval of the axis.
- A mark looks wrong: compare it with the formulas in [Grading](grading.md) and with *Try it as a student*.
- The console message "not a valid selector" on attempts comes from `theme/boost/aria.js` of Moodle and has no effect.
- Notes "cannot be regraded": compare the mode of both versions of the question.
- A report needs the version of the plugin, Moodle and the browser, the question as Moodle XML, the answer as text
  (*Response history* in the review), and the messages of the browser console.
