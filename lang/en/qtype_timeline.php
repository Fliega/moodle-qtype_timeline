<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Language strings for the timeline question type.
 *
 * @package    qtype_timeline
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['addcard'] = 'Add card';
$string['addcards'] = 'Blanks for {no} more cards';
$string['addedges'] = 'Blanks for {no} more arrows';
$string['addlanes'] = 'Blanks for {no} more lanes';
$string['applypreset'] = 'Use these labels';
$string['applystarter'] = 'Fill the form';
$string['arrowtype'] = 'Arrow type';
$string['authorbank'] = 'Cards without a position';
$string['authorfixaxis'] = 'Fix the axis settings above to see the visual editor.';
$string['authorintro'] = 'Drag cards onto the axis to set their target, drag the green handles to set the tolerance, and draw arrows from a card\'s ● port to another card. Every change is written into the fields below, and typing in the fields redraws the canvas.';
$string['authormorerows'] = 'The canvas has {$a} more arrows than there are arrow rows. Use "Blanks for 3 more arrows" below, then draw them again.';
$string['authornocards'] = 'Give at least one card a title below to start using the visual editor.';
$string['authornoemptycard'] = 'All card rows are in use. Use "Blanks for 3 more cards" below the cards to add rows.';
$string['authornoscript'] = 'The visual editor needs JavaScript. You can enter all values in the fields below.';
$string['authorproblems'] = 'Please check these fields:';
$string['axismax'] = 'Axis end';
$string['axismax_help'] = 'The value at the right end of the axis, or at the bottom of a vertical axis. For dates, enter a year (1900), a month (1900-06) or a day (1900-06-30); negative years are before the common era.';
$string['axismin'] = 'Axis start';
$string['axismin_help'] = 'The value at the left end of the axis, or at the top of a vertical axis. For dates, enter a year (1700), a month (1700-01) or a day (1700-01-01); negative years are before the common era.';
$string['axisscoring'] = 'Scoring of positions';
$string['axisscoring_help'] = 'How the places of the cards on the axis are scored.

* **Tolerance and partial credit**: full credit inside the tolerance window, partial credit over the falloff margin, with the order and lane rules below.
* **All or nothing per card**: a card earns full credit inside its tolerance window (both ends for a period, and in the right lane where lanes count), nothing otherwise.
* **Order only**: only the order counts. Each pair of cards with different targets is checked; a card earns the share of its pairs placed in the right order. Distances, tolerances and lanes are ignored.';
$string['axisscoringallornothing'] = 'All or nothing per card';
$string['axisscoringrank'] = 'Order only (rank correlation)';
$string['axisscoringstandard'] = 'Tolerance and partial credit';
$string['axistype'] = 'Axis scale';
$string['axistype_help'] = 'What the axis measures.

* **Date** measures years. Positions can be years, months or days, and tolerances are in years (0.5 is about six months).
* **Date and time** measures exact minutes, for times of day, shifts or schedules. Positions are written as 2026-03-01 08:30, or as 08:30 when the axis covers a single day. Intervals and tolerances take a unit: 15 min, 2 h, 1 d or 1 w. There are no time zones.
* **Numeric** is any number, such as temperature, pH or dosage, with an optional unit.
* **Relative steps** are whole numbers, such as Day 1 to Day 30 or Step 1 to Step 8.

Changing the scale later keeps the numbers that are stored, so check the card targets afterwards.';
$string['axistypedate'] = 'Date';
$string['axistypedatetime'] = 'Date and time';
$string['axistypenumeric'] = 'Numeric or scientific';
$string['axistypesteps'] = 'Relative steps';
$string['axisunit'] = 'Unit or step name';
$string['axisunit_help'] = 'For a numeric axis, the unit shown after values, such as °C or mg/L. For a step axis, the word shown before the number, such as Day or Step. Leave empty for none.';
$string['axisweightpercent'] = 'Weight of positions (%)';
$string['axisweightpercent_help'] = 'In hybrid mode, the share of the grade that comes from placing cards on the axis. The rest comes from the arrows. For example 60 means 60% positions and 40% arrows.';
$string['bankempty'] = 'All cards are placed.';
$string['banklabel'] = 'Cards to place';
$string['banklabelreview'] = 'Cards not placed';
$string['bulkapply'] = 'Apply to selected cards';
$string['bulkcards'] = 'Cards';
$string['bulkdone'] = '{$a} cards changed. Save the question to keep the changes.';
$string['bulkheader'] = 'Edit several cards';
$string['bulkintro'] = 'Select cards, then fill in only the values they should share. Empty fields stay as they are.';
$string['bulkkeep'] = 'Keep as it is';
$string['bulknocards'] = 'Select at least one card.';
$string['bulknothing'] = 'Fill in a tolerance, a lane or a weight for the selected cards.';
$string['cannotloadinstallxml'] = 'The database definition of the timeline question type could not be read.';
$string['cannotplace'] = '{$a} is a distractor and cannot be placed in the answer key.';
$string['canvasheader'] = 'Visual editor';
$string['canvaslabel'] = 'Timeline canvas';
$string['cardcontent'] = 'Card content';
$string['cardendtolerance'] = 'End tolerance (±)';
$string['cardendtolerance_help'] = 'How far from the target end the end of the period may be placed and still earn full credit, in the same units as the tolerance.';
$string['cardfeedback'] = 'Feedback for this card';
$string['cardlane'] = 'Lane';
$string['cardn'] = 'Card {$a}';
$string['cardnumber'] = 'Card {$a}';
$string['cardnumbertitle'] = 'Card {$a->number} ({$a->title})';
$string['cardpickcancelled'] = 'Selection cancelled.';
$string['cardpicked'] = '{$a} selected. Click or tap the canvas to place it there, or press Escape to cancel.';
$string['cardpickedplaced'] = '{$a} selected. Click or tap the canvas to move it, or the cards to place to return it. Press Escape to cancel.';
$string['cardplaced'] = '{$a->card}, at {$a->position}';
$string['cardplacedfree'] = '{$a->card}, at {$a->x}% across and {$a->y}% down';
$string['cardplacedlane'] = '{$a->card}, at {$a->position} in {$a->lane}';
$string['cardreturned'] = '{$a} returned to the cards to place.';
$string['cardsheader'] = 'Event cards';
$string['cardtarget'] = 'Target position';
$string['cardtarget_help'] = 'Where the card belongs on the axis, in the axis scale (for example 1789, 1789-07-14, 37.5 or 12). You can also drag the card on the visual editor.';
$string['cardtargetend'] = 'Target end';
$string['cardtargetend_help'] = 'Turns the card into a period with a start and an end, such as a shift, a reign or an incubation period. The target position is then the start. Students place both ends. Leave empty for a card that marks a single point.';
$string['cardtitle'] = 'Title';
$string['cardtitle_help'] = 'The short text shown on the card. Leave the title empty to skip the row. Add images, audio or maths in the content field below.';
$string['cardtolerance'] = 'Tolerance (±)';
$string['cardtolerance_help'] = 'How far from the target a card may be placed and still earn full credit, in axis units (years for date axes, a duration such as 15 min for date and time axes). 0 means the exact value. Outside the tolerance, the falloff margin decides how quickly credit drops.';
$string['cardunplaced'] = '{$a}, not placed. Press Enter to place it on the canvas.';
$string['cardweight'] = 'Weight';
$string['cardweight_help'] = 'How much this card counts compared with the others. A card with weight 2 counts twice as much as a card with weight 1.';
$string['checknoarrow'] = 'no arrow starts or ends here.';
$string['checknotarget'] = 'no valid position yet.';
$string['checkoverlap'] = 'its tolerance window overlaps with that of {$a}. A card placed in between counts as right for both.';
$string['checksheading'] = 'Worth a look:';
$string['choosecard'] = 'Choose a card';
$string['classarrowdrawn'] = 'Drawn';
$string['classarrowmissing'] = 'Missing';
$string['classarrowreversed'] = 'Drawn the wrong way round';
$string['classarrowwronglabel'] = 'Drawn with the wrong label';
$string['classcorrect'] = 'Right place';
$string['classdistractorok'] = 'Distractor, correctly left out';
$string['classdistractorplaced'] = 'Distractor placed';
$string['classearly'] = 'Too early';
$string['classextranone'] = 'No unexpected arrows';
$string['classextrasome'] = 'Unexpected arrows drawn';
$string['classlate'] = 'Too late';
$string['classmisplaced'] = 'Near its place but out of order';
$string['classplaced'] = 'Placed';
$string['classunplaced'] = 'Not placed';
$string['classwronglane'] = 'Right time, wrong lane';
$string['connectcancelled'] = 'Arrow cancelled.';
$string['connectchoosesource'] = 'Choose the card the arrow starts from, then press Enter.';
$string['connectmode'] = 'Draw arrow';
$string['connectstart'] = 'Arrow from {$a}: choose the card it leads to and press Enter, or press Escape to cancel.';
$string['correctdistractors'] = 'These cards should stay off the canvas:';
$string['correctedges'] = 'The expected arrows are:';
$string['correctplacement'] = 'The correct positions are:';
$string['defaultmode'] = 'Default mode';
$string['defaultmode_desc'] = 'The mode new timeline questions start with.';
$string['deltastep'] = '{$a} step';
$string['deltasteps'] = '{$a} steps';
$string['deltayear'] = '{$a} year';
$string['deltayears'] = '{$a} years';
$string['distractorpenalty'] = 'Penalty per placed distractor';
$string['distractorpenalty_help'] = 'Subtracted from the grade for each distractor card the student puts on the canvas. Distractors are plausible cards that do not belong in the answer.';
$string['distractorpenaltyapplied'] = '{$a->count} distractor card(s) placed: {$a->penalty} deducted for each.';
$string['distractortag'] = 'Distractor';
$string['edgeadded'] = 'Arrow added from {$a->from} to {$a->to}.';
$string['edgedescription'] = '{$a->from} → {$a->to}';
$string['edgeexists'] = 'There is already an arrow from {$a->from} to {$a->to}.';
$string['edgefeedback'] = 'Feedback';
$string['edgefrom'] = 'From';
$string['edgelabel'] = 'Label';
$string['edgelabelchanged'] = 'Arrow label changed to {$a}.';
$string['edgelabelfor'] = 'Label of the arrow {$a}';
$string['edgelistempty'] = 'No arrows yet. Select a card\'s ● port, then the card it leads to.';
$string['edgelistheading'] = 'Arrows';
$string['edgemissed'] = 'Missing arrow';
$string['edgen'] = 'Arrow {no}';
$string['edgen_help'] = 'An expected cause-and-effect arrow: choose the cause, the effect and, if you use labels, the relationship. Weight sets how much the arrow counts. The feedback is shown on the arrow during review.';
$string['edgeremoved'] = 'Arrow from {$a->from} to {$a->to} removed.';
$string['edgeselected'] = 'Arrow from {$a->from} to {$a->to} selected. Press Delete to remove it.';
$string['edgesheader'] = 'Cause-and-effect arrows';
$string['edgestatuscorrect'] = 'Correct';
$string['edgestatusincorrect'] = 'Not expected';
$string['edgestatustransitive'] = 'Indirect link, partial credit';
$string['edgestatuswronglabel'] = 'Right direction, wrong label';
$string['edgesummary'] = '{$a->found} of {$a->expected} expected arrows found.';
$string['edgeto'] = 'To';
$string['edgeweight'] = 'Weight';
$string['endmodeoff'] = 'The arrow keys now move all of {$a}.';
$string['endmodeon'] = 'The arrow keys now move the end of {$a}.';
$string['erroraxisrange'] = 'The axis end must be greater than the axis start.';
$string['errorcardlane'] = 'Choose a lane that has a label.';
$string['errorcardtitle'] = 'Give this card a title, or clear the other fields of the row.';
$string['errorcolor'] = 'Enter the colour as #rrggbb, for example #4f6d7a, or leave it empty.';
$string['errorduplicatelane'] = 'There is already a lane called "{$a}".';
$string['erroredgecards'] = 'Choose two cards that have titles.';
$string['erroredgecycle'] = 'This arrow would close a loop. Cause-and-effect chains cannot go round in a circle.';
$string['erroredgedistractor'] = 'Arrows cannot start or end at a distractor card.';
$string['erroredgeduplicate'] = 'This arrow is already listed.';
$string['erroredgelabel'] = 'Choose one of the relationship labels.';
$string['erroredgenolabels'] = 'Add the label to the relationship labels first, or leave it empty.';
$string['erroredgeself'] = 'An arrow must connect two different cards.';
$string['errorendbeforestart'] = 'The end must come after the target position.';
$string['errorendtolerancewithoutend'] = 'An end tolerance needs a target end.';
$string['errorinvalidvalue'] = 'Enter a valid value, for example {$a}.';
$string['errorlanelabel'] = 'Give this lane a label, or clear its colour.';
$string['errorminortick'] = 'The minor tick interval must be smaller than the major tick interval.';
$string['errornoedges'] = 'Add at least one expected arrow.';
$string['errornoreply'] = 'The server did not answer. Nothing you entered is lost. Try again in a moment.';
$string['errornotenoughcards'] = 'Add at least two cards that are not distractors.';
$string['errornotenoughlanes'] = 'Swimlane mode needs at least two lanes.';
$string['errornotnegative'] = 'Enter a number of 0 or more.';
$string['errorpercent'] = 'Enter a number from 0 to 100.';
$string['errorpositive'] = 'Enter a number greater than 0.';
$string['errortargetrange'] = 'The target must lie between the axis start and the axis end.';
$string['errortoomanycards'] = 'A question can have at most {$a} cards.';
$string['errortoomanyticks'] = 'This interval gives more than {$a} ticks. Choose a larger interval.';
$string['errorunreachable'] = 'Cards snap to the ticks and cannot land here. Use {$a->nearest}, set a tolerance of at least {$a->tolerance}, or choose a finer minor tick interval.';
$string['errorwholenumber'] = 'Enter a whole number.';
$string['falloff'] = 'Falloff margin';
$string['falloff_help'] = 'Partial credit for near misses. Outside the tolerance, credit drops in a straight line from 100% to 0% over this distance (in axis units, or a duration such as 30 min on a date and time axis). For example, with a tolerance of 5 years and a falloff of 10 years, a card 10 years off earns 50%. 0 means no partial credit outside the tolerance.';
$string['gradingheader'] = 'Grading';
$string['graphscoring'] = 'Scoring of arrows';
$string['graphscoring_help'] = 'How the cause-and-effect arrows are scored.

* **Precision and recall**: arrows earn credit by weight, with partial credit for a wrong label and, if enabled, for shortcuts. The score is the F1 of precision and recall.
* **Exact match only**: full credit when exactly the expected arrows are drawn, each with the right label; otherwise nothing.';
$string['graphscoringexact'] = 'Exact match only';
$string['graphscoringstandard'] = 'Precision and recall';
$string['history'] = 'Undo and redo';
$string['importadd'] = 'Add cards';
$string['importadded'] = '{$a} cards added below. Save the question to keep them.';
$string['importcheck'] = 'Check rows';
$string['importcolumndistractor'] = 'Distractor';
$string['importcolumnend'] = 'End';
$string['importcolumnendtolerance'] = 'End tolerance';
$string['importcolumnfeedback'] = 'Feedback';
$string['importcolumnlane'] = 'Lane';
$string['importcolumnposition'] = 'Position';
$string['importcolumntitle'] = 'Title';
$string['importcolumntolerance'] = 'Tolerance';
$string['importdistractor'] = 'Write yes or no in the distractor column.';
$string['importempty'] = 'Paste at least one row.';
$string['importfile'] = 'Or read a CSV file';
$string['importfilehelp'] = 'CSV or tab-separated text. From a spreadsheet, you can also copy the cells and paste them above.';
$string['importfixaxis'] = 'Fix the axis settings first: positions are checked against the axis.';
$string['importhaserrors'] = 'Nothing was added. Fix the rows marked below and check again.';
$string['importheader'] = 'Quick start and import';
$string['importline'] = 'Row';
$string['importnewlane'] = 'new lane';
$string['importnolane'] = 'There is no lane {$a}.';
$string['importnospace'] = 'No room for this card: the question has reached its card limit.';
$string['importnotadded'] = 'This table has not been added yet. Add its cards or clear the field.';
$string['importnotitle'] = 'This row has no title.';
$string['importplaceholder'] = 'Title, position, end, tolerance, lane, distractor, feedback';
$string['importpreview'] = 'Preview';
$string['importready'] = 'All {$a} rows are ready to be added.';
$string['importrowok'] = 'Ready';
$string['importstatus'] = 'Status';
$string['importtable'] = 'Cards table';
$string['importtable_help'] = 'Paste rows from a spreadsheet or a CSV file, one card per row. Columns, in this order: title, position, end, tolerance, lane, distractor, feedback. Only the title is required; distractors and causal graphs need no position. A first row with column names may list the columns in any order, and may add an "End tolerance" column; without it, the end uses the tolerance of the start. Lanes are given by number or by name; a new name adds a lane. Check the rows first: nothing is added while a row has an error.';
$string['importtitlelong'] = 'Keep this text under 256 characters.';
$string['importtoolong'] = 'The table is too long: at most {$a} characters.';
$string['importtoomanylanes'] = 'No room for another lane: at most {$a} lanes.';
$string['importtoomanyrows'] = 'The table is too long: at most {$a} rows.';
$string['importunreachable'] = 'Question "{$a->question}": because of snapping, these cards cannot reach their target: {$a->cards}. They are graded against the nearest tick. Edit the question to change the target, the tolerance or the ticks.';
$string['incompatibledata'] = 'This question was created with an earlier, incompatible version of the timeline question type and cannot be shown. A teacher can edit and save it again to repair it.';
$string['intervalscoring'] = 'Scoring of periods';
$string['intervalscoring_help'] = 'How cards with an end are scored.

* **Start and end separately**: each end is scored like a single card, with its own tolerance and the falloff margin, and the card earns the mean of both.
* **Overlap with the right period**: the card earns the share of the two periods that overlaps (the common part divided by the span of both). Full credit when both ends are within their tolerance. The falloff margin is not used.';
$string['intervalscoringends'] = 'Start and end separately';
$string['intervalscoringoverlap'] = 'Overlap with the right period';
$string['isdistractor'] = 'Distractor';
$string['isdistractor_help'] = 'A plausible card that does not belong in the answer. Students should leave it in the card bank; each distractor they place costs the penalty set under Grading.';
$string['keyboardhelp'] = 'Keyboard and touch help';
$string['keyhelpconnect'] = 'C on a placed card starts an arrow; move to another card and press Enter to finish it, or Escape to cancel. You can also select the ● port of a card and then the card it leads to.';
$string['keyhelpend'] = 'A card with an end stands for a period. Drag the round handle at its end, or press E to let the arrow keys move the end, and E again to move the whole card.';
$string['keyhelplanes'] = 'The other two arrow keys move a card to another lane. On a free canvas, all four arrow keys move it.';
$string['keyhelpmove'] = 'The arrow keys along the axis move a placed card: Left and Right, or Up and Down when the axis is vertical. Hold Shift to move it in small steps.';
$string['keyhelpplace'] = 'Tab to a card and press Enter to place it in the middle of the visible area, or drag it with the mouse. You can also click or tap a card and then its place on the canvas. On a touch screen, tap a card first to drag it.';
$string['keyhelpremove'] = 'Delete or Backspace returns a card to the cards to place, together with its arrows.';
$string['keyhelptolerance'] = 'Plus and Minus widen or narrow the tolerance of the focused card.';
$string['keyhelpundo'] = 'Ctrl+Z undoes the last change, Ctrl+Shift+Z repeats it.';
$string['keyhelpzoom'] = 'Use the zoom buttons, Ctrl and the mouse wheel, or pinch to zoom. Drag the background or use the strip below the canvas to move around.';
$string['labelmultiplier'] = 'Credit for a wrong label';
$string['labelmultiplier_help'] = 'Credit for an arrow in the right direction with the wrong relationship label, compared with an arrow that is fully right.';
$string['labelpreset'] = 'Label presets';
$string['labelpreset_help'] = 'Replaces the relationship labels above with a list for a subject. Arrows whose label is not in the new list must be given a new label before the question can be saved.';
$string['labelpresets'] = 'Arrow label presets';
$string['labelpresets_desc'] = 'Lists of relationship labels authors can start from. One preset per line: a name, a colon, then the labels separated by vertical bars, for example "Biology: Activates (+) | Inhibits (-)". Leave empty to offer no presets.';
$string['labelpresetsdefault'] = 'Biology: Activates (+) | Inhibits (-) | Produces | Requires
Law: Direct cause | Contributing factor | Intervening act | Breaks the chain
Root cause: Causes | Contributes to | Triggers | Fixes
Project dependencies: Finish to start | Start to start | Finish to finish | Start to finish';
$string['lanecolor'] = 'Colour';
$string['lanelabel'] = 'Lane label';
$string['lanemultiplier'] = 'Credit in the wrong lane';
$string['lanemultiplier_help'] = 'Multiplier for a card placed at the right position but in the wrong lane. 50% halves the credit for that card.';
$string['lanen'] = 'Lane {no}';
$string['lanenumber'] = 'Lane {$a}';
$string['lanesheader'] = 'Swimlanes';
$string['lanesintro'] = 'Parallel tracks such as Politics, Science and Culture. Lanes without a label are ignored.';
$string['layoutheader'] = 'Mode and axis';
$string['maxcards'] = 'Maximum cards per question';
$string['maxcards_desc'] = 'Upper limit of cards in one question (2 to 100). Large numbers make questions slower to edit and harder to solve on small screens.';
$string['maxlanes'] = 'Maximum lanes per question';
$string['maxlanes_desc'] = 'Upper limit of swimlanes in one question (2 to 12).';
$string['minortickinterval'] = 'Minor tick interval';
$string['minortickinterval_help'] = 'Distance between small unlabelled ticks. With snapping, cards snap to these ticks. Leave empty for none.';
$string['modecausal'] = 'Causal chain';
$string['modehybrid'] = 'Hybrid causal timeline';
$string['modescale'] = 'Proportional scale';
$string['modeswimlane'] = 'Multi-track swimlanes';
$string['nolabel'] = 'No label';
$string['nolane'] = 'No lane';
$string['noresponse'] = 'No cards placed yet.';
$string['noscript'] = 'This question needs JavaScript to place the cards.';
$string['offby'] = 'Off by {$a}';
$string['offbyperiod'] = 'Start {$a->start}, end {$a->end}';
$string['ontarget'] = 'on target';
$string['ordercredit'] = 'Credit for correct order';
$string['orderfallback'] = 'Credit for correct relative order';
$string['orderfallback_help'] = 'If a card misses its position but sits on the correct side of its neighbouring cards (by target), it still earns this minimum credit.';
$string['orientation'] = 'Axis direction';
$string['orientation_help'] = 'How the axis is drawn. This does not affect grading.

* **Horizontal**: from left to right, with lanes as rows.
* **Vertical**: from top to bottom, with lanes as columns.
* **Automatic**: vertical on narrow screens such as phones, otherwise horizontal.';
$string['orientationauto'] = 'Automatic';
$string['orientationhorizontal'] = 'Horizontal';
$string['orientationvertical'] = 'Vertical';
$string['period'] = '{$a->start} to {$a->end}';
$string['pleaseplacecards'] = 'Please place at least one card on the canvas.';
$string['pluginname'] = 'Timeline';
$string['pluginname_help'] = 'Students drag event cards onto a proportional axis, sort them into swimlanes, or connect them with cause-and-effect arrows. Grading rewards placements within a tolerance, gives partial credit for near misses and wrong lanes, and scores arrows by precision and recall.';
$string['pluginname_link'] = 'question/type/timeline';
$string['pluginnameadding'] = 'Adding a timeline question';
$string['pluginnameediting'] = 'Editing a timeline question';
$string['pluginnamesummary'] = 'Students place event cards on a scaled axis or in swimlanes and draw cause-and-effect arrows between them. Grading uses tolerance windows with partial credit for near misses, lane and order rules, and precision and recall for the arrows.';
$string['portin'] = 'End the arrow at {$a}';
$string['portout'] = 'Start an arrow from {$a}';
$string['presetapplied'] = 'Labels of the preset "{$a}" are in place. Save the question to keep them.';
$string['presetnone'] = 'Choose a preset.';
$string['privacy:preference:axistype'] = 'The axis scale last used when creating a timeline question.';
$string['privacy:preference:defaultmark'] = 'The default mark last used when creating a timeline question.';
$string['privacy:preference:orientation'] = 'The axis direction last used when creating a timeline question.';
$string['privacy:preference:penalty'] = 'The penalty for each incorrect try last used when creating a timeline question.';
$string['privacy:preference:shufflecards'] = 'Whether the cards were shuffled in the last timeline question created.';
$string['privacy:preference:snaptoticks'] = 'Whether snapping was on in the last timeline question created.';
$string['privacy:preference:timelinemode'] = 'The mode last used when creating a timeline question.';
$string['redo'] = 'Redo';
$string['redone'] = 'Repeated. {$a}';
$string['regradeissuemodechanged'] = 'The mode of the question has changed, so attempts cannot be regraded with this version.';
$string['relationtypes'] = 'Relationship labels';
$string['relationtypes_help'] = 'Optional labels students choose for each arrow, one per line, for example "Activates (+)" and "Inhibits (−)", or "Direct cause" and "Contributing factor". Leave empty to grade direction only.';
$string['removeedge'] = 'Remove arrow';
$string['removeedgefor'] = 'Remove the arrow {$a}';
$string['reviewcards'] = 'Cards';
$string['reviewedges'] = 'Arrows';
$string['settingdistractorpenalty_desc'] = 'Default deduction for each distractor placed on the canvas.';
$string['settinglabelmultiplier_desc'] = 'Default credit for an arrow in the right direction with the wrong label.';
$string['settinglanemultiplier_desc'] = 'Default credit multiplier for a card at the right position in the wrong lane.';
$string['settingordercredit_desc'] = 'Default minimum credit for a card in the correct relative order.';
$string['settingsauthoring'] = 'Authoring';
$string['settingsauthoring_desc'] = 'Tools on the question editing form.';
$string['settingsdefaults'] = 'Defaults for new questions';
$string['settingsdefaults_desc'] = 'Authors can change all of these in each question.';
$string['settingslimits'] = 'Limits';
$string['settingslimits_desc'] = 'Keep questions usable on small screens and fast to load in large exams.';
$string['settingtransitivecredit_desc'] = 'Default credit for a shortcut arrow that skips a step of an expected chain.';
$string['shufflecards'] = 'Shuffle the cards';
$string['shufflecards_help'] = 'If enabled, each student sees the card bank in a different order.';
$string['snaptoticks'] = 'Snap cards to ticks';
$string['snaptoticks_help'] = 'If enabled, cards snap to the minor ticks (or the major ticks when there are no minor ticks). If disabled, cards can be placed anywhere.';
$string['sortcards'] = 'Sort cards by position';
$string['sortdone'] = 'Cards are now in the order of their positions; arrows follow their cards. Save the question to keep the order.';
$string['sortunchanged'] = 'The cards are already in the order of their positions.';
$string['starter'] = 'Start from a sample';
$string['starter_help'] = 'Fills the form with a complete sample question of the chosen kind: settings, cards, lanes and arrows. Cards, lanes and arrows already on the form are replaced; a question name and text you have written are kept.';
$string['starterapplied'] = 'The form now holds the sample "{$a}". Change what you need, then save.';
$string['starterhistory'] = 'History: events on a timeline';
$string['starterhistorycards'] = 'Declaration of Independence;1776;;1
Storming of the Bastille;1789;;1
First steam locomotive on rails;1804;;2
Battle of Waterloo;1815;;1
Invention of the telephone;;;;;yes';
$string['starterhistoryname'] = 'Age of revolutions';
$string['starterhistorytext'] = 'Place each event at its year.';
$string['starterincident'] = 'Incident: what happened and why';
$string['starterincidentcards'] = 'Configuration change deployed;02:10;;5 min
Error rate rises;02:25;;5 min
On-call engineer paged;02:40;;5 min
Change rolled back;03:15;;5 min
Service back to normal;03:30;;5 min
Database failover;;;;;yes';
$string['starterincidentlabels'] = 'Causes
Contributes to
Triggers
Fixes';
$string['starterincidentname'] = 'Night outage';
$string['starterincidenttext'] = 'Place each event at its time and connect causes with their effects.';
$string['starternone'] = 'Choose a sample.';
$string['starterpathway'] = 'Biology: a causal pathway';
$string['starterpathwaycards'] = 'High blood glucose
Insulin release
Glucose uptake by cells
Glycogen synthesis in the liver
Glucagon release
Bile secretion;;;;;yes';
$string['starterpathwaylabels'] = 'Activates (+)
Inhibits (-)';
$string['starterpathwayname'] = 'Blood glucose regulation';
$string['starterpathwaytext'] = 'Connect the steps of blood glucose regulation and say whether each one activates or inhibits the next.';
$string['starterproject'] = 'Project plan: tasks in lanes';
$string['starterprojectcards'] = 'Requirements;1;2;0;Design
Prototype;3;4;0;Design
Backend build;4;8;0;Build
Frontend build;5;9;0;Build
User testing;9;11;1;Test
Launch;12;;0;Test';
$string['starterprojectlanes'] = 'Design
Build
Test';
$string['starterprojectname'] = 'Website project';
$string['starterprojecttext'] = 'Place each task in its lane and stretch it over the weeks it takes.';
$string['statuscorrect'] = 'Within tolerance';
$string['statusdistractorok'] = 'Distractor, correctly left out';
$string['statusdistractorplaced'] = 'Distractor item, should remain unplaced';
$string['statusincorrect'] = 'Wrong position';
$string['statusnear'] = 'Close, partial credit';
$string['statusordered'] = 'Right order, partial credit';
$string['statusplaced'] = 'Placed';
$string['statusunplaced'] = 'Not placed';
$string['statuswronglane'] = 'wrong lane';
$string['tickinterval'] = 'Major tick interval';
$string['tickinterval_help'] = 'Distance between labelled ticks, in axis units (years for date axes, a duration such as 1 h or 1 d for date and time axes). Arrow keys move cards by this distance.';
$string['timelinemode'] = 'Mode';
$string['timelinemode_help'] = 'How students work with the cards.

* **Proportional scale**: drag cards onto an axis with start and end values.
* **Multi-track swimlanes**: place each card at the right position and in the right track.
* **Causal chain**: arrange cards freely and draw cause-and-effect arrows; there is no axis.
* **Hybrid causal timeline**: place cards on the axis and connect them with arrows.';
$string['tolerancechanged'] = 'Tolerance of {$a->card} set to ±{$a->tolerance}.';
$string['toolbar'] = 'Timeline tools';
$string['transitive'] = 'Credit for indirect links';
$string['transitive_help'] = 'If the expected chain is A → B → C and a student draws A → C, the arrow earns this credit instead of counting as wrong.';
$string['transitivecredit'] = 'Credit for an indirect link';
$string['tryagain'] = 'Change the answer';
$string['trycard'] = 'Card';
$string['trycards'] = 'Cards';
$string['trycheck'] = 'Check answer';
$string['trychecking'] = 'Checking…';
$string['trycredit'] = 'Credit';
$string['tryedge'] = 'Arrow';
$string['tryedges'] = 'Arrows';
$string['tryintro'] = 'Answer as a student would. Check the answer to see the score this question would give; nothing is saved.';
$string['trymissed'] = 'Arrows not drawn';
$string['trynotarget'] = 'Card "{$a}" has no valid position yet.';
$string['trypenalty'] = '{$a->count} distractors placed: {$a->penalty} deducted.';
$string['tryreset'] = 'Clear the answer';
$string['tryscore'] = 'Score: {$a}';
$string['undo'] = 'Undo';
$string['undone'] = 'Undone. {$a}';
$string['unitday'] = '{$a} d';
$string['unithour'] = '{$a} h';
$string['unitminute'] = '{$a} min';
$string['unknownscoring'] = 'This question asks for a scoring method this site does not have ({$a}). It is graded with the standard method. Edit the question to choose another one.';
$string['unknownscoringform'] = 'The saved question asks for a scoring method this site does not have ({$a}). Saving the question switches to the method chosen below.';
$string['valuehintdate'] = '1789 or 1789-07-14';
$string['valuehintdatetime'] = '08:30 or 2026-03-01 08:30';
$string['valuehintnumeric'] = '37.5';
$string['valuehintsteps'] = '12';
$string['viewedit'] = 'Edit the answer';
$string['viewswitch'] = 'View';
$string['viewtry'] = 'Try it as a student';
$string['withtolerance'] = '(± {$a})';
$string['yearbce'] = '{$a} BCE';
$string['zoom'] = 'Zoom';
$string['zoomfit'] = 'Fit';
$string['zoomin'] = 'Zoom in';
$string['zoomlevel'] = 'Zoom {$a}%';
$string['zoomout'] = 'Zoom out';
