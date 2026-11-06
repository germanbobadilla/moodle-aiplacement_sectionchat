# Section AI tutor

**Section AI tutor** is a Moodle AI placement plugin that puts a Claude-powered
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
* A Claude API key: either the plugin's own, or the key of an enabled Anthropic
  AI provider in Moodle.
* Claude Sonnet 5.5 or newer.
* Outgoing HTTPS access from the Moodle server to the Claude API.

## Installation

1. Copy this folder to `public/ai/placement/sectionchat` in your Moodle code.
2. Log in as an administrator and complete the upgrade, or run
   `php admin/cli/upgrade.php`.
3. Enable the placement under *Site administration > General > AI > AI
   placements*, then add your API key in its settings.
4. In a course, open the **More** menu, choose **Section AI tutor** and enable it.

Students must accept Moodle's AI usage policy before their first message.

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
| Model | A Claude model id. | `claude-sonnet-5-5` |
| Effort | Higher effort gives more considered replies, but they are slower and cost more. | Low |
| Maximum reply tokens | The longest reply per Claude call, including its thinking. | 4,096 |
| API endpoint | Change this only to route requests through a gateway. | Anthropic's API |
| Teaching style | How the tutor should teach. Leave empty for the built-in style. | Built-in |
| Conversation memory | How many recent exchanges are sent with each message. | 20 |
| Section content limit | The most characters of section content sent with each message. Longer sections are cut, and the tutor can read the rest one activity at a time. | 150,000 |
| Messages per hour, per user | Answers to practice questions count too. 0 means no limit. | 40 |
| Messages per hour, site | Across all users. 0 means no limit. | 1,000 |
| Keep conversations for | Days to keep messages and answered practice questions. 0 keeps them forever. | 180 |

## Capabilities

| Capability | Purpose | Default roles |
| --- | --- | --- |
| `aiplacement/sectionchat:use` | Use the tutor. | Student, teacher, editing teacher, manager |
| `aiplacement/sectionchat:manage` | Change the course settings. | Editing teacher, manager |
| `aiplacement/sectionchat:viewlogs` | Read students' conversations and progress. | Editing teacher, manager |

## Privacy

Messages, the conversation so far and the section's content are sent to
Anthropic's Claude API. Users are identified to Anthropic only by a hash. Check
this against your institution's data protection rules before enabling the plugin,
and tell students that teachers with the logs capability can read their
conversations.

Conversations, practice questions and progress estimates are stored in Moodle. A
scheduled task deletes messages and answered practice questions after the
retention period. The plugin implements Moodle's Privacy API.

## Running the tests

From the Moodle root, after initialising PHPUnit:

```bash
vendor/bin/phpunit --testsuite aiplacement_sectionchat_testsuite
```

## Status

Alpha (0.1.0). Expect changes between releases.

## License

Copyright 2026 German Bobadilla, MA.

Licensed under the [GNU GPL v3 or later](LICENSE).
