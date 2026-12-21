# Upgrading

Notes for administrators and developers upgrading the Timeline question type.

## 1.0.0

- No database changes. Purge the caches after copying the files so browsers load the new JavaScript; the normal upgrade does this.

## 0.1.0

- First release. Sites that had another build of `qtype_timeline` installed keep the old data: tables whose columns
  differ from `db/install.xml` are renamed to `qtype_timeline_old_<table>` during the upgrade and dropped when the
  plugin is uninstalled. Questions without matching options show a notice instead of failing; edit and save them to
  repair them.
- Responses refer to cards by number (`{"p": {"1": {"x": 1789}}, "e": [[1, 2, 0]]}`), not by database id, so attempts
  survive backup, restore and import unchanged.
