# Changelog

All notable changes to this plugin are documented here.

## 0.2.0 - 2026-11-07

* Renamed to Section Chat AI.
* Claude Haiku 5.5 is the default model, and the Model setting is now a list:
  Haiku 5.5, Sonnet 5.5 or Opus 5.5, with their relative cost. Sites on an older
  model move to Haiku 5.5.
* The tutor now also appears on activity pages (not quizzes), for that activity's section.
* A new built-in teaching style that explains, gives examples and checks understanding.
* Lower defaults to keep costs down: 2,048 reply tokens, 8 exchanges of memory,
  40,000 characters of section content, 20 messages per user and 300 per site each
  hour. Upgrading changes only settings still at the old defaults.

Also in 0.2.0, for the Moodle Plugins directory:

* README: that each site uses its own paid Claude API key, exactly what is sent to
  Anthropic, installation from a ZIP file, how to try the plugin, and support.
* Tests use PHPUnit attributes and no deprecated course functions; GitHub Actions CI.

## 0.1.0 - 2026-11-06

* First release: a Claude tutor on each course section, for Moodle 5.3.
* Five modes: teach, quiz, summarize, explain an activity and review mistakes.
* Practice questions from quizzes a teacher releases, graded on the server.
* Course settings for the sections, modes and practice quizzes.
* A page for teachers to read conversations and progress.
* Hourly limits per user and per site, and a retention period.
* English and Spanish strings.
