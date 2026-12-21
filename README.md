# Section Chat AI

**Section Chat AI** is a Moodle AI placement plugin that puts a Claude-powered
tutor on each course section. It teaches from that section's content and checks
learning with real quiz questions that a teacher releases for practice. The
server grades every answer, and the tutor never sees the correct ones.

## Description

When a teacher enables the tutor in a course, each section shows an AI button
that opens a chat drawer. The tutor offers five modes, and the teacher chooses
which ones are available:

* **Teach me**: the section's material, step by step.
* **Quiz me**: practice questions from the quizzes the teacher released.
* **Summarize**: the section, or a single activity.
* **Explain an activity**: what the student has to do in it.
* **Review my mistakes**: go back over wrong practice answers.

The tutor stays within the section. If a question goes beyond it, the tutor says
so and steers back to the material. It won't do graded work: no assignments, no
forum posts and no quiz answers, only hints and guiding questions.

It replies in the language the student writes in. The plugin's interface comes
in English and Spanish.

## How it protects assessment

* **Teachers choose the quizzes.** Only quizzes ticked in the course settings
  are used for practice. Students see those questions in the chat before sitting
  the quiz, so leave graded exams unticked.
* **Correct answers stay on the server.** They are never shown, by the tutor or
  anywhere in the chat.
* **Practice is separate.** Practice questions are not quiz attempts and don't
  affect grades. The tutor's progress estimate is not a grade either.
* **The tutor closes during quizzes.** It is unavailable while a student has a
  quiz in progress in that course.
* **Course content is treated as data.** Text in the material can't give the
  tutor instructions. These core rules can't be changed in the settings.

## Requirements

* Moodle 5.3. No other version is supported.
* **Your own Claude API key.** The tutor uses Anthropic's Claude API, a paid
  third-party service. Each site brings its own key and pays Anthropic for its own
  use; nothing is shared with the plugin's author. Create a key at
  [console.anthropic.com](https://console.anthropic.com) (Settings > API keys) and
  enter it in the plugin's settings, or leave the plugin's key empty to use the key
  of an enabled Anthropic AI provider under *Site administration > General > AI >
  AI providers*.
* Claude Haiku 5.5 by default, Anthropic's lowest-cost model. Sonnet 5.5 and Opus
  5.5 can be chosen, at about 20 and 40 times the cost. Hourly limits per user and
  per site keep spending under control.
* Outgoing HTTPS access from the Moodle server to `api.anthropic.com` (or the
  gateway set in *API endpoint*).

## Installation

### Installing via uploaded ZIP file

1. Log in as an admin and go to *Site administration > Plugins > Install plugins*.
2. Upload the ZIP file, check the validation report and finish the installation.

### Installing manually

Put the contents of this repository in `public/ai/placement/sectionchat`, then log
in as an admin to complete the upgrade, or run `php admin/cli/upgrade.php`.

### Setting it up

1. Enable the placement under *Site administration > General > AI > AI
   placements*, then add your Claude API key in its settings.
2. In a course, open the **More** menu, choose **Section Chat AI** and enable it.

Students must accept Moodle's AI usage policy before their first message. Nothing
is sent to Anthropic until they do.

### Trying it out

An API key with a few dollars of credit is enough to test the plugin: with the
default model (Haiku 5.5) and default limits, a message costs a fraction of a cent.
Create a course with a section of content (a page or a label), enable the tutor in
the course and open it from the AI button on the section.

## Course settings

| Setting | What it does |
| --- | --- |
| Enable the tutor | Shows the AI button on the course's sections. |
| Sections with a tutor | All sections, or only the ones you pick. |
| What the tutor offers | Which modes appear as buttons. Turning off practice questions or mistake review also removes those abilities from the tutor. |
| Quizzes for practice | The quizzes students may practise from. |

## Site settings

| Setting | What it does | Default |
| --- | --- | --- |
| API key | Leave empty to use the key of an enabled Anthropic AI provider. | None |
| Model | Haiku 5.5 costs the least. Sonnet 5.5 and Opus 5.5 give more capable replies but cost about 20 and 40 times as much per token. | Claude Haiku 5.5 |
| Effort | Higher effort gives more considered replies, but they are slower and cost more. | Low |
| Maximum reply tokens | The longest reply per Claude call, including its thinking. | 2,048 |
| API endpoint | Change this only to route requests through a gateway. | Anthropic's API |
| Teaching style | How the tutor should teach. Leave empty for the built-in style. | Built-in |
| Conversation memory | How many recent exchanges are sent with each message. | 8 |
| Section content limit | The most characters of section content sent with each message. Longer sections are cut, and the tutor can read the rest one activity at a time. | 40,000 |
| Messages per hour, per user | Answers to practice questions count too. 0 means no limit. | 20 |
| Messages per hour, site | Across all users. 0 means no limit. | 300 |
| Keep conversations for | Days to keep messages and answered practice questions. 0 keeps them forever. | 180 |

## Capabilities

| Capability | Purpose | Default roles |
| --- | --- | --- |
| `aiplacement/sectionchat:use` | Use the tutor. | Student, teacher, editing teacher, manager |
| `aiplacement/sectionchat:manage` | Change the course settings. | Editing teacher, manager |
| `aiplacement/sectionchat:viewlogs` | Read students' conversations and progress. | Editing teacher, manager |

## Privacy and data sent to Anthropic

Each message sends Anthropic's Claude API:

* what the student wrote, and the recent conversation (*Conversation memory*);
* the section's content, up to the *Section content limit*, and activity content
  the tutor reads on request;
* the text of released practice questions (never their correct answers);
* a hash of the site and user id, so Anthropic can detect abuse without knowing
  who the user is. No names or email addresses are sent.

Anthropic's handling of API data is described in its
[privacy policy](https://www.anthropic.com/legal/privacy). Check this against your
institution's data protection rules before enabling the plugin, and tell students
that teachers with the logs capability can read their conversations.

Conversations, practice answers and progress estimates are stored in Moodle. A
scheduled task deletes messages and answered practice questions after *Keep
conversations for*. The plugin implements Moodle's Privacy API, including the
external location for Anthropic.

## Running the tests

From the Moodle root, after initialising PHPUnit:

```bash
vendor/bin/phpunit --testsuite aiplacement_sectionchat_testsuite
```

## Status

Alpha (0.2.0). Expect changes between releases.

## Support

Report bugs and request features in the
[GitHub issue tracker](https://github.com/germanbobadilla/moodle-aiplacement_sectionchat/issues).

## License

Copyright 2026 German Bobadilla, MA.

Licensed under the [GNU GPL v3 or later](LICENSE).
