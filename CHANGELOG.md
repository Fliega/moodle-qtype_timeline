# Changelog

All notable changes to the Timeline question type are listed here.

## Unreleased

### Added
- Backup, restore and duplication of questions with their swimlanes, cards, arrows and files. Identical questions of a shared
  question bank are reused on restore.
- Round-trip tests for Moodle XML import and export.

## 0.1.0 - 2026-12-20

### Added
- Database schema for options, swimlanes, event cards and expected arrows, with a first upgrade step that renames
  tables left by an earlier build with another schema and recreates them from `install.xml`.
- Question type and question classes for the four modes: proportional scale, multi-track swimlanes, causal chain and
  hybrid causal timeline.
- Grading engine: tolerance window with linear falloff, swimlane multiplier, relative order fallback, arrow precision and
  recall (F1) with label and transitive credit, hybrid weighting and distractor penalties.
- Site defaults and limits in the admin settings, privacy provider for the author preferences.
- Repository files, CI on Moodle 4.5 LTS to 5.3 and main, release workflow.
