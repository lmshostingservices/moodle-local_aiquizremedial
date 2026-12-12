# AI Quiz Remedial Learning (local_aiquizremedial)

## Summary

AI revision modules for the quiz questions each learner gets wrong, with teacher reports and quiz insights.

## Description

Generates AI revision modules for questions a learner gets wrong or leaves blank. It works with standard Moodle quizzes and, if installed, with AI Knowledge Check activities. The two sources are independent: either can be used without the other.

- Learners: banners on the quiz, quiz review, course and Knowledge Check pages, plus "My revision modules" in the course navigation.
- Teachers/managers: *Remedial learning report* (course "More" menu, the quiz page button, or Site administration > Reports), with full filtering and export.
- Cron: `\local_aiquizremedial\task\process_jobs` (every 2 minutes).
- Backfill: `php local/aiquizremedial/cli/rescan.php --days=14 [--courseid=N] [--execute]`

Requires Moodle 4.2 or later. Tested on Moodle 4.4 to 5.3.

## LMS Labs account, credits and data sent

Revision modules are written by an AI service, so the plugin needs one of these:

- **An LMS Labs account with credits.** Enter the Site ID and API key from lms-labs.com under Site administration > Plugins > Local plugins > AI Quiz Remedial Learning (or once in AI Grader Central Config, `local_aiconfig`, which all LMS Labs plugins share). Each revision module costs 2 credits for the lesson, plus 2 for narration and 4 for a picture when those options are on, plus 5 for each extra language. Credits are bought on lms-labs.com.
- **Your site's own AI** (Bring your own AI, below). Parts that run on your own AI use no credits.

Without either, the plugin does nothing: no revision modules are made and nothing is sent.

**What is sent to the LMS Labs service** (https://lms-labs.com) for each question a learner gets wrong or leaves blank: the quiz and question name, the question text (pictures in the question are sent as their alt text), the answer options and correct answer, the learner's answer, the Moodle user id and course id (for credit accounting), and your Site ID. No learner name, email or other profile data is sent. The narration text and the picture prompt for that module are sent for voiceover and pictures, and the lesson text for translations. With Bring your own AI, the same data goes to your own AI provider instead, for the parts that run there. This is also listed on the site's privacy page (Site administration > Users > Privacy and policies > Plugin privacy registry).

## Backup and restore

Course backups that include user data carry each learner's finished revision modules and their progress. When the course is restored, the modules are linked to the restored quizzes, Knowledge Checks and attempts, and Quiz Insights is rebuilt for the restored course by a background task. Modules still being made, Insights statistics and suggested actions are not copied (they are rebuilt or made again in the new course).

## Bring your own AI

With an LMS Labs Bring your own AI licence, set Text and Images to Moodle AI or your own key, and Voice to your own key, in AI Grader Central Config (`local_aiconfig`). Each part of a revision module then runs on your site's own AI and uses no credits: lessons (Text), narration (Voice), pictures (Images) and translations (Text and Voice). Parts left on LMS Labs credits still use credits. The plugin sends the same prompts as the LMS Labs service and checks the AI's answers the same way.

## Licence

GNU GPL v3 or later.
