# Upgrading

Notes for administrators and developers upgrading the Timeline question type.

## 2.0.0

- Adds `cardkey` (char 16, not null) to `qtype_timeline_nodes`. The upgrade fills it with the card number; new cards get
  a random key. Backups and XML files without keys are keyed by card number on restore and by new keys on import.
- Responses gain the field `numbering`, the signature of the card numbering they were saved with. Responses without it
  stay valid.
- Regrading with a version whose cards changed writes `_cardmap` into the first step: per numbering signature, the map
  from old to current card numbers. Parsing a response applies the map unless the response carries the current
  signature.
- `gradingconfig` gains `axisscoring` (`standard`, `allornothing`, `rank`) and `graphscoring` (`standard`, `exact`).
  Missing keys mean `standard`; unknown names are kept and graded as `standard`.
- Scoring is pluggable inside the plugin: `\qtype_timeline\grading\axis_scoring` and `graph_scoring`, registered in
  `\qtype_timeline\grading\scoring`. `axis_grader` now extends `axis_strategy`.
- Statistics parts: cards keep their number as part id; arrows use `arrow1`, `arrow2` and so on, plus `extraarrows`. The
  former part `0` for all arrows is gone, so statistics computed before the upgrade should be recalculated.

## 1.3.0

- No database changes.
- New AJAX web services `qtype_timeline_check_draft` and `qtype_timeline_try_draft`. Both read the form data, store
  nothing and need `moodle/question:add`, `moodle/question:editall` or `moodle/question:editmine` in the context.
- New setting `qtype_timeline/labelpresets` with one preset per line.

## 1.2.0

- Adds `targetend` (empty for cards that mark a point) and `endtolerance` to `qtype_timeline_nodes`. Existing cards,
  backups and XML files without them are cards without an end, so existing questions keep their grades.
- New axis type `datetime`, stored in whole minutes since 1970-01-01 00:00 without time zones. Intervals in the options
  table keep the text the author typed, such as `15 min`.
- A placement in a response may carry `x2`, the end of a period: `{"p": {"2": {"x": 600, "x2": 720}}}`. Responses without
  it stay valid; such a period ends where it starts.
- `gradingconfig` gains `intervalscoring` (`ends` or `overlap`); questions without it use `ends`.

## 1.1.0

- Adds the `orientation` column to `qtype_timeline_options`. Existing questions, backups and XML files without it are
  treated as horizontal.
- Cards whose target cannot be reached because of snapping are now graded from the nearest tick. Regrade attempts of
  such questions to give students the credit they lost; the edit form shows which cards are affected when the question
  is saved again.
- The canvas geometry moved from `canvas_engine` to the new AMD module `qtype_timeline/layout`, with one class per
  orientation. Undo history lives in `qtype_timeline/history`.

## 1.0.0

- No database changes. Purge the caches after copying the files so browsers load the new JavaScript; the normal upgrade does this.

## 0.1.0

- First release. Sites that had another build of `qtype_timeline` installed keep the old data: tables whose columns
  differ from `db/install.xml` are renamed to `qtype_timeline_old_<table>` during the upgrade and dropped when the
  plugin is uninstalled. Questions without matching options show a notice instead of failing; edit and save them to
  repair them.
- Responses refer to cards by number (`{"p": {"1": {"x": 1789}}, "e": [[1, 2, 0]]}`), not by database id, so attempts
  survive backup, restore and import unchanged.
