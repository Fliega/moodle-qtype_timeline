# Upgrading

Notes for administrators and developers upgrading the Timeline question type.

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
