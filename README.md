# Design a study

A question type for Moodle. Students plan a study, run it, look at the results and draw a conclusion.

[![CI](https://github.com/Fliega/moodle-qtype_studylab/actions/workflows/ci.yml/badge.svg)](https://github.com/Fliega/moodle-qtype_studylab/actions/workflows/ci.yml)
![Moodle 4.5 to 5.3](https://img.shields.io/badge/Moodle-4.5%20to%205.3-orange)
![Licence GPL v3+](https://img.shields.io/badge/licence-GPL%20v3%2B-blue)

Behind each question is a hidden model: what really has an effect, what else moves the numbers, and who tends to take part. When a student runs a study, the server draws data that fit exactly this plan. A poor plan gives misleading data, as in real life. The marks come from the plan and from whether the conclusion fits the data the student has seen.

![Planning a study, one choice at a time](docs/screenshots/plan.png)

## What students do

1. **Question:** a short story with a research question.
2. **Plan:** one choice per screen. Who gets the treatment, what the other group gets, who knows about it, how participants are found, what else is recorded, and how many take part. All of it has to fit a budget.
3. **Run:** the study is run once, or up to three times if the teacher allows it.
4. **Look:** the data as dots or bars, and one or more ways to compare the groups.
5. **Conclude:** what the study shows, what may be said about the cause, to whom it applies, and what its weaknesses are.

Everything is in plain words. Technical terms such as "randomised", "blinding" and "confidence interval" are one click away.

![Results of a study](docs/screenshots/look.png)

After the attempt, the review can show the truth: the real effect, what else moved the numbers, where the results would lie if the study were repeated many times, and a plan that works well.

![The truth behind the data](docs/screenshots/truth.png)

## What teachers do

Choose one of 20 templates from ten subjects and save. That is enough for a working question.

Everything can be changed: story, size of the effect, hidden influences, prices and budget. **Check this study** runs the plans and shows how they would be marked, so an impossible or misleading question is noticed before students see it.

| Setting | Meaning |
| --- | --- |
| Studies a student may run | 1 to 3. The latest one counts. |
| Announce the comparison before the study | Students say how they will compare before they see data. Changing it later halves the marks for the comparison. |
| Students can download their data | Adds a button that saves the data as a CSV file. |
| Show the truth in the review | Shows the hidden model when the review options of the quiz show the right answer. |
| Marking | Weights of the eight parts. |

If a quiz allows several attempts, hide the right answer until the quiz is closed. Otherwise students know the truth in their second attempt.

## How it is marked

Marking is automatic and gives the same result every time.

| Part | Weight | Full marks if |
| --- | --- | --- |
| Fair comparison | 30 | the plan is not misleading on average |
| Enough participants | 15 | the study would probably find a difference that matters |
| Comparison | 10 | it suits the plan |
| Reading the result | 10 | the interval is read as a range for the real difference |
| What the study shows | 20 | the statement fits the interval of the student |
| Cause | 5 | the plan supports what is said |
| Who it applies to | 5 | it fits the way the participants were found |
| Weaknesses | 5 | the real weaknesses are named |

A student with a weak plan who is honest about it still gets more than half of the marks. A student who claims too much loses them. A result without a clear difference is a good result if the student says so.

Methods: Welch and paired t test, difference of proportions with Newcombe intervals, and linear regression with robust standard errors (HC3).

## Quality

| What | How much, version 1.0.3 |
| --- | --- |
| Unit tests | 97 tests with 630 checks on Moodle 4.5 and 5.3, each with PostgreSQL and MariaDB |
| Browser tests | 8 scenarios with 249 steps in Chrome on Moodle 4.5 and 5.3 and in Firefox on Moodle 5.3, with accessibility checks |
| Statistics | 2,289 results of all templates and kinds of comparison compared with a separate calculation: difference, interval and p value agree |
| Trial with realistic data | 300 students, all 20 templates, two quizzes with 300 attempts each: marks, reports, regrading, backup and two restores, copy, course reset, export and deletion of personal data |
| Outages | Slow, refusing and hanging server, lost answer and ended session, for students and in the editing form; one attempt in two tabs, in two windows and after *Back* of the browser |
| Update | Update from 1.0.0 with 200 attempts made by it: data, answers and marks the same |
| Security | Pages, reports and web services called as manager, teacher, tutor of one group, teacher without a group, student and visitor |

The rows from statistics to security are from version 1.0.2; version 1.0.3 changes only how a half chosen comparison is kept.
Not tested: real phones and tablets, Safari and screen readers, and more than 300 students at the same moment. The figures do not replace a trial on your own site. The [test
plan](https://github.com/Fliega/moodle-qtype_studylab/blob/main/docs/TEST_PLAN.md) describes all cases, the test data and the
measured times.

## Installation

Requires Moodle 4.5 to 5.3. There are no other requirements and no connections to other servers.

1. Copy the folder to `question/type/studylab` (from Moodle 5.1: `public/question/type/studylab`), or install the ZIP file under *Site administration > Plugins > Install plugins*.
2. Open *Site administration > Notifications*.

## Privacy and roles

The plugin stores no personal data of its own. Plans, comparisons and answers are part of the question attempt in Moodle. The last settings a teacher used are stored as preferences. No new capabilities: students need the right to attempt the quiz, teachers the right to write questions.

## Limits

* The data are invented. The templates are simplified examples for learning about methods, not facts about medicines, food or teaching.
* One treatment, one outcome and at most two groups. No dropouts, no clusters and no repeated looks at growing data.
* Working on a question needs JavaScript. The question type does not work in the Moodle App.
* The interval covers chance only. The question says so, because this is part of what students learn.

## Help and contributions

See [SUPPORT.md](SUPPORT.md), [CONTRIBUTING.md](CONTRIBUTING.md) and [SECURITY.md](SECURITY.md).

## Licence

GNU GPL v3 or later. Copyright 2026 [Fliega](http://fliega.com). Use at your own risk.
