<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Timeline. When did it happen? And what led to what? A marked answer about an outbreak: two cards in place, one four days late, one not placed, one arrow right and one not expected."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-qtype_timeline/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/grading.md"><img src="docs/images/button-marking.svg" width="184" alt="How marking works"></a>
<a href="docs/authoring.md"><img src="docs/images/button-authoring.svg" width="166" alt="Write a question"></a>
</p>

Timeline is a question type for Moodle 4.5 to 5.3. Students place events on a scale and draw arrows from cause to effect.
An ordering question would only have checked the sequence of the answer above. Timeline marks how close it was:

<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/marks-dark.svg"><img src="docs/images/marks-light.svg" width="100%" alt="100% for two cards in the right place, 50% for one card four days late, 0% for one card never placed, 40% for the arrows"></picture>

<details>
<summary><b>Where the 50% and the 40% come from</b></summary>

<br>

**50%:** in this example the teacher allows 2 days, and lets the credit fall to zero over the next 4. Four days late is half way.

**40%:** three arrows were expected, two were drawn, one is right. Half of what was drawn is correct, and a third of what was
expected is there. The F1 value of both is 40%, so drawing arrows everywhere does not help.

You decide how much each part counts. All or nothing, or order only, are possible too.

</details>

<table>
<tr>
<td width="50%" valign="top">
<img src="docs/screenshots/author.png" alt="The editor, with targets and tolerances set by dragging">
<br><b>You write it by dragging.</b> Put each card in its place and pull the handles to set the tolerance, or paste the rows of
a spreadsheet. Try the question on the same form before you save.
</td>
<td width="50%" valign="top">
<img src="docs/screenshots/review.png" alt="The marked answer as the student sees it">
<br><b>Students see what went wrong.</b> The right places, the distance and the missing arrows, as a picture and as text.
</td>
</tr>
</table>

<details>
<summary><b>Not only for history</b>: geology, pH values, metabolic pathways, a conference day</summary>

<br>

| Mode | Students | For example |
|---|---|---|
| Proportional scale | place cards on an axis of dates, times, numbers or steps | geology, pH values |
| Swimlanes | choose the position and the lane | politics, science and culture side by side |
| Causal chain | connect cards with arrows, without an axis | a metabolic pathway, a fault in a network |
| Hybrid | do both, as in the picture above | an outbreak |

A card can also have a start and an end, such as a reign or a shift.

</details>

<details>
<summary><b>Keyboard, screen reader, phone</b></summary>

<br>

Every action works with the keyboard, and changes are announced to screen readers. On a phone the axis stands upright: tap a
card, then its place. The marked answer is also there as text. Answering needs JavaScript.

</details>

<details>
<summary><b>Limits</b>: Gregorian dates, no time zones, no broken or logarithmic axes</summary>

<br>

Positions on the free canvas of a causal chain are not marked, only arrows and decoy cards. Attempts cannot be regraded after
the mode of a question was changed.

</details>

## Quality

<details>
<summary>194 unit tests, and a trial with 300 students and about 600 attempts. Not tried on Safari.</summary>

<br>

| What | How much (version 2.0.2) |
|---|---|
| Unit tests | 194 tests with 1,891 checks, Moodle 4.5 (PostgreSQL) and 5.3 (PostgreSQL, MariaDB) |
| Browser tests | 16 scenarios with 283 steps in Chrome, among them keyboard, touch and accessibility |
| Realistic trial | 300 students, 12 questions, two quizzes with about 300 attempts each, with regrading, backup and restore |
| Outages | slow, hanging and refusing server, and a login that ended while a question was being edited |
| Security | called as teacher, tutor of one group, student and visitor; broken, invented and very large answers |

Not tested: Safari, screen readers in this version, and more than 300 students at the same moment. The
[test plan](https://github.com/Fliega/moodle-qtype_timeline/blob/main/docs/TEST_PLAN.md) lets you check it on your own site.

</details>

**Install:** upload the ZIP under *Site administration > Plugins > Install plugins*. *Timeline* is then in the list of question
types.

<br>

<p align="center">
<a href="https://github.com/Fliega/moodle-qtype_timeline/releases"><img src="docs/images/strip-release.svg" width="160" alt="Release 2.0.2, stable"></a>
<a href="https://github.com/Fliega/moodle-qtype_timeline/releases"><img src="docs/images/strip-moodle.svg" width="160" alt="Moodle 4.5 to 5.3"></a>
<a href="https://github.com/Fliega/moodle-qtype_timeline/actions/workflows/ci.yml"><img src="docs/images/strip-tests.svg" width="160" alt="Seven test setups, run for each change: see the latest result"></a>
<a href="LICENSE"><img src="docs/images/strip-licence.svg" width="160" alt="GPL v3 or later"></a>
</p>

<p align="center"><a href="CHANGELOG.md">Changes</a> | <a href="SUPPORT.md">Help</a> | <a href="SECURITY.md">Security</a> | <a href="CONTRIBUTING.md">Contribute</a><br>Made by <a href="http://fliega.com">Fliega</a>, without warranty</p>
