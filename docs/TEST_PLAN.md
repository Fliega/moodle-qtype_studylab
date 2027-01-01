# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Database: ______  Browser: ______

## Setup

- Moodle 4.5 to 5.3, PostgreSQL or MariaDB, on a site that is only for testing
- The plugin in `question/type/studylab` (from Moodle 5.1 on `public/question/type/studylab`) and installed under
  *Site administration > Notifications*
- *Site administration > Development > Debugging* on DEVELOPER, and `composer install` in the folder of Moodle. The script
  below needs both.
- Chrome, Edge, Firefox or Safari. The plugin has no settings for the whole site.

From the folder of Moodle (below `public` from Moodle 5.1 on):

```bash
php question/type/studylab/tests/real/seed.php --students=300 --password=choose-one
```

The script takes about three minutes. It prints the addresses of the quizzes and the names of the people. Delete the course
afterwards to remove everything except the people.

## Test data

| Data | Content |
|---|---|
| Students | 300 with names such as `<b>Ann</b>`, D'Arcy, 李 and Мария in six separate groups; every fiftieth is in no group |
| `...teacher`, `...tutor`, `...nogroup` | teacher; non-editing teacher in the group `Lab "B" & <i>co</i>`; non-editing teacher without a group |
| Quiz "Studies: all templates" | 20 questions, one for each template, deferred feedback, one finished attempt per student |
| Quiz "Studies: several tries" | the first four questions, interactive with a hint |
| Answers | of ten, one is empty, one stops after the plan, four follow the best plan, four take any plan and any conclusion |

| Question | Content |
|---|---|
| 1 "Blood pressure tablet" | 1 study, usual weights |
| 2 "Cash support and school" | 2 studies, comparison announced, download, weights 50 for *Fair comparison* and 50 for *Enough participants* |
| 3 "Signs A & B: 李" | 3 studies; the story has `"A & B"`, `p<0.05`, `<b>n<30</b>`, `Group <A> & more` |
| 4 to 20 | the other templates with 1, 2 or 3 studies in turn, every second one with announcement and download |

## Automatic tests

| What | Command | Passed when |
|---|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite qtype_studylab_testsuite` | no failures, no deprecations |
| One test | `vendor/bin/phpunit --filter test_a_repeated_request` | no failures |
| Browser tests | `php admin/tool/behat/cli/run.php --tags=@qtype_studylab` | all scenarios pass |
| JavaScript tests, in the folder of the plugin, Node.js 22.15 or later | `node --test 'tests/js/*.test.mjs'` | `fail 0` |
| Style | `moodle-plugin-ci phpcs --max-warnings 0 question/type/studylab` | no output |
| JavaScript and styles | `npx grunt amd stylelint` in the plugin | no changes in `amd/build` |

Cases marked (automatic) are also covered by a unit or browser test.

## Short round

- [ ] TP-01 Preview question 1, *Start planning*, *Next* without a choice. "Choose one to go on" appears. (automatic)
- [ ] TP-02 Plan: *Chance decides*, *Something that seems the same*, *Nobody knows until the end*, a sample from the register.
  The coins go down with each choice. (automatic)
- [ ] TP-03 Ask for more people than the budget allows. *My plan is ready* says how many coins are too many. (automatic)
- [ ] TP-04 *Run my study*. Dots and averages of two groups appear. Reload the page: the same numbers.
- [ ] TP-05 *Compare the two groups*, then *Compare, keeping something equal* with one item. Difference and interval change.
- [ ] TP-06 Draw the conclusion to the end. "You are done" appears, and *Finish attempt* shows "Answer saved". (automatic)
- [ ] TP-07 Submit. The review shows the marks of the eight parts, the real effect and a plan that works well. (automatic)
- [ ] TP-08 Question 3 in an attempt and in the review: all signs are shown as written, nothing is bold, nothing is cut.
- [ ] TP-09 Edit question 2 as teacher, change only the name, save, open it again. The weights are still 50 and 50.
  (automatic)
- [ ] TP-10 New question: take the template "New web page". Name, question text and story change. (automatic)
- [ ] TP-11 *Check this study* in the form. A table shows how plans would be marked. (automatic)
- [ ] TP-12 Attempt and review at 390 pixels width and in dark mode. Text is readable and nothing is cut off.
- [ ] TP-13 Browser console during TP-01 to TP-11: no errors of the plugin.
- [ ] TP-14 Preview the templates "Blood pressure tablet" and "Practice tests" up to the conclusion, each as two students.
  Both students see the same order of options, the two questions differ, and "None of these" is the last weakness.
  (automatic: order and completeness)

## Planning and running, as a student

- [ ] TP-20 Use only the keyboard: *Tab* to a card, *Enter* to choose, arrow keys on the number of people. Focus stays visible,
  and a screen reader hears the choice and the result.
- [ ] TP-21 "Smoking and fitness": *Chance decides* cannot be chosen, and the reason is given. (automatic)
- [ ] TP-22 *Back* to an earlier choice before the run and choose *before and after*. Choices that no longer fit disappear, also
  what was to be recorded.
- [ ] TP-23 Question 2, before the run: the comparison has to be announced. After the run, take another one. The review says
  that it counts half. (automatic)
- [ ] TP-48 Question 2, last choice of the plan: choose *Compare, keeping something equal* and nothing below it, press *Next page*,
  then come back. The card is still pressed and "What should be kept equal?" is shown. *My plan is ready* asks for a choice.
  (automatic)
- [ ] TP-49 Question 1: run the study, compare the two groups and finish the conclusion. Go back to the comparison, choose
  *Compare, keeping something equal*, leave the page and come back. The card is pressed, and no result is shown. Choose "Blood
  pressure a year ago" and go on: the conclusion is still filled in. (automatic)
- [ ] TP-24 Question 3: run a poor plan, finish the conclusion, then *Plan another study*. The first conclusion is gone, only the
  second study counts, and after the third study the button is no longer there. (automatic in part)
- [ ] TP-25 After the second run, reload the page at once. The data are those of the second study, and no conclusion is filled
  in. (automatic)
- [ ] TP-26 *Save the data as a file* in question 2. The file has one line per person and opens in a spreadsheet; the averages
  are those of the page.
- [ ] TP-27 *Compare, keeping something equal* without a recorded item: "You recorded nothing you could keep equal."
  (automatic)
- [ ] TP-28 Second quiz: check a wrong conclusion, read the hint, *Try again*. The study is the same, and a right conclusion
  earns the mark less the penalty. (automatic)
- [ ] TP-29 Quiz with *Each attempt builds on the last*: the second attempt shows study and conclusion of the first. (automatic)
- [ ] TP-15 Questions 1 and 3 on one page: plan both, run only the first. The second keeps its plan, and each conclusion belongs
  to its own question. (automatic)
- [ ] TP-16 Question whose outcome has three decimals, for example a mean of 0.040 and a spread of 0.010. Both ends of the axis
  below the dots show three decimals, in German with a comma. (automatic in English)

## Lost connection and ended session

- [ ] TP-30 The connection breaks after *Run my study* has reached the server, but before the answer arrives. "The server does
  not answer" appears. Press the button again: the study is shown, and the number of studies left is one less, not two.
  (automatic)
- [ ] TP-31 Switch the network off and choose a comparison. The message appears, the earlier result stays. Switch it on and
  choose again: the new result is there.
- [ ] TP-32 Server that never answers: after 30 seconds the message appears, and all buttons work again.
- [ ] TP-33 Slow server (6 seconds): click a comparison twice. One request is sent, "One moment" is shown.
- [ ] TP-34 Log out in a second tab, then choose a comparison. The page stays and says that the session has ended. Log in again
  in the second tab, go back and choose the comparison once more: the result appears. *Next page* stores the conclusion.
  (automatic for running a study)
- [ ] TP-66 As TP-34, but log in as another student in the second tab. The first page keeps its message, and nothing is stored
  for the other student. (automatic)
- [ ] TP-35 The attempt is open in two tabs. Submit it in the first and run a study in the second. "This question is no longer
  open" appears. (automatic)
- [ ] TP-36 The time of the quiz runs out while the plan is open. The study can no longer be run. (automatic)
- [ ] TP-37 As TP-30, but go back and change the plan before pressing the button again. The new study is shown. Finish the
  conclusion, press *Next page* and come back: the conclusion is there. (partly automatic)
- [ ] TP-38 Open the attempt in two tabs with a study that is already compared. Run another study in the second tab, then go on
  with the conclusion in the first. "Another study was run for this question" appears above the steps, and a comparison is
  refused with the same text. Load the page again: it shows the second study, and a conclusion is stored. (partly automatic)
- [ ] TP-47 As TP-38, but with two windows side by side, both visible all the time. Answer one question of the conclusion in the
  first window, run another study in the second, then answer the next question in the first. The same text appears. (automatic)
- [ ] TP-39 Finish a conclusion, press *Next page*, then *Back* of the browser. Run another study and finish the conclusion.
  It is stored.

## Marking and reports, as a teacher

- [ ] TP-40 The best plan of each of the 20 templates with a right conclusion earns full marks. (automatic)
- [ ] TP-41 A plan without a run earns marks for the plan only. (automatic)
- [ ] TP-42 Reports *Grades*, *Responses* and *Statistics* with 300 attempts. Each answer is a readable sentence.
- [ ] TP-43 Regrade the first quiz. No mark changes.
- [ ] TP-44 Change a text of a question that has attempts, and regrade: possible. Change the size of the effect, and regrade:
  refused with a reason. (automatic)
- [ ] TP-45 Switch on *Announce the comparison before the study* in question 1 after the attempts, and regrade. No mark changes.
  (automatic)
- [ ] TP-46 Switch *Show the truth in the review* off. The review shows marks, but neither the real effect nor the best plan.

## Editing a question, as a teacher

- [ ] TP-50 Open each of the 20 questions, change nothing, save. The Moodle XML export is the same as before.
- [ ] TP-51 New question, write an own question text, take another template. The form asks. *Cancel* keeps text and template;
  *Use this template* replaces them. (automatic in part)
- [ ] TP-52 New question, take three templates one after the other without typing. No question is asked.
- [ ] TP-53 Switch the network off and take a template. "The server does not answer" appears, the selection goes back, the form
  keeps its content.
- [ ] TP-54 Log out in a second tab and take a template. The form stays open and says that the session has ended.
- [ ] TP-74 After TP-54, log in again in the second tab and take the template once more. It is filled in, and the form can be
  saved. (automatic in part)
- [ ] TP-75 Weight of *Enough participants* "1,5" or empty. The form names the allowed numbers and keeps what was typed.
  (automatic)
- [ ] TP-76 New question, change a number under *Change details*, type a wrong weight, save. When the form is back with its
  message, take another template. The form asks first. (automatic)
- [ ] TP-77 *Change details*: empty a number field and leave it. It shows the number of the study again. (automatic)
- [ ] TP-78 Click on *Template* and move through the list quickly with the arrow keys. Name, text and study are those of the
  template that is chosen at the end. (automatic)
- [ ] TP-79 Edit an exported XML file: an element instead of the JSON text, `1e999` as the number of studies, no settings at all.
  The import gives a question or a message, never an error page. (automatic)
- [ ] TP-58 Put `\u0000` into a text of the story and save. Attempts can be started and submitted. (automatic)
- [ ] TP-55 Broken JSON, a budget of 1 coin, a variable that causes itself. Saving is refused, and each problem is named.
  (automatic)
- [ ] TP-56 Weights: all 0, one of 101, one of -5. Saving is refused.
- [ ] TP-57 Export as Moodle XML and import into another course. Definition, weights and settings are the same. (automatic)

## Roles

| Case | Role | Expected |
|---|---|---|
| - [ ] TP-60 | Student | Only the own review. Page source and answers of the web services hold nothing of the hidden model before the review. (automatic) |
| - [ ] TP-61 | Another student | `qtype_studylab_run_study` and `_analyse` with the attempt of somebody else: "This question is no longer open". (automatic) |
| - [ ] TP-62 | Tutor of one group | Reviews of the own group, refused for others. No editing form, no templates by web service. |
| - [ ] TP-63 | Tutor without a group | Reports say that a group is needed; reviews are refused. |
| - [ ] TP-64 | Teacher, manager | Everything in their course; templates and check only where they may write questions. (automatic) |
| - [ ] TP-65 | Not enrolled, or not logged in | Sent to enrolment or login; all web services refused, also with a wrong session key. |

## Data over time

- [ ] TP-70 Back up the course with users, restore it twice. Answers, marks and the numbers of each study are the same.
- [ ] TP-71 Copy the quiz. The questions work, no attempts are copied.
- [ ] TP-72 Reset the course with *Remove all quiz attempts*. No study of these attempts is left.
- [ ] TP-73 Export and delete the data of one student under *Privacy and policies*. The answers are in the export, and the
  attempts are gone after the deletion.

## Real test

The trial with realistic data, on a running site with the course of the script.

1. Create the data with 300 students. Run cron once.
2. As a student in Chrome, go through TP-01 to TP-08, TP-20 to TP-29 and TP-30 to TP-36.
3. As teacher, go through TP-40 to TP-57 with the 300 attempts.
4. Go through the roles with the addresses of a review, the reports, the editing form and the web services.
5. Compare the statistics: at least 2,000 results of all templates and kinds of comparison (Welch, paired, Newcombe, regression
  with HC3) with a calculation of your own or with R. Difference, interval and p value agree to six digits.
6. Backup and two restores, copy, privacy export and deletion, course reset.
7. Pictures of attempt and review at 390, 768, 1366 and 1920 pixels, light and dark. All labels in the drawings are readable
  and complete, among them "no difference" at the edge.
8. Update: install the last release, run the script with it, then install the new version. Compare data, answers and marks
  before and after.

| Measured with version 1.0.1, Moodle 5.3, PostgreSQL 18, laptop with containers | Figure | Limit |
|---|---|---|
| Seeding with 300 students | 144 s and 26 s for the two quizzes | |
| Review of an attempt with 20 questions | 0.41 s, 81 database reads | 1.5 s |
| Editing form | 0.34 s, 174 database reads | 1.5 s |
| Results, responses and statistics of 300 attempts | 0.44 s, 0.38 s and 0.16 s | 3 s |
| Expected results of all plans, once per question after the caches were emptied | up to 1.4 s | 5 s |
| Regrade of 7,200 answers | no mark changed | the same |
| Comparison with an own calculation | 2,289 results, largest deviation below 0.000001 | six digits |
| Backup with 300 students, two quizzes | 23 s, 1.3 MB | 2 min |
| Restore of it | 37 s, 7,200 answers and 33,600 stored values the same | 5 min |

## Tracing a bug

- **The study is different after a reload.** Data are drawn again from the seed of the attempt and the plan. Look at
  `question_attempt_step_data` of the first step: `_seed`, and `:_studylab_run1` to `:_studylab_run3` with the plan and the
  version of the simulation. Has the definition of the question been changed?
- **"This question is no longer open".** Has the attempt been submitted or run out of time, or has the session changed since the
  page was loaded? Load the page again.
- **A study cannot be run.** Network tab, `service.php?info=qtype_studylab_run_study`: the `errorcode` in the answer is a key of
  the language file.
- **A mark looks wrong.** The review lists the marks of the eight parts. *Check this study* in the form shows how plans are
  marked. The parts and their rules are in `classes/local/grader.php`.
- **The first review is slow.** The expected results of all plans are calculated once per question and then kept in the cache
  `qtype_studylab/reference`.
- **A bug report** needs the versions of Moodle, plugin and browser, the Moodle XML of the question, the answer as JSON, and the
  messages of the browser console.
