# Changelog

## 1.0.5

* Every template and stylesheet names its copyright holder and licence, as Moodle asks for. Nothing changes in use.

## 1.0.4

* When the session had ended and the student had logged in again in another tab, *Run my study* and the comparisons kept failing until the page was loaded again, and what was not yet saved was lost. The page now goes on with the new login of the same person.
* The ends of the axis below the dots show as many decimals as the outcome has. Small values such as 0.012 to 0.048 were shown as 0 and 0. They also use the decimal sign of the language.
* Editing form: a weight such as "1,5" was stored as 1 without a word. The form now asks for a whole number.
* Editing form: when it came back with a message, another template replaced the changed study without asking.
* Editing form: a number field that was emptied looked empty although the study kept its number. It shows the number again.
* Editing form: when two templates were chosen quickly one after the other, the form could show the first one.
* Control characters in a text of the study no longer prevent an attempt from starting.
* Import: a file that was edited by hand gets a message instead of stopping with an error when the definition is not a text.

## 1.0.3

* A student who chose "Compare, keeping something equal" and left the page before saying what to keep equal found the choice gone. This happened when announcing the comparison and after running the study. The choice is now kept. As before, a study cannot be run and nothing is marked until something is chosen.
* When this happened after a conclusion had been drawn, the conclusion was gone as well. It is now kept and counts again as soon as the comparison is finished.

## 1.0.2

* The options of each choice and of the conclusion are in a different order from question to question. Before, the better design was often the first option in every question. The order is the same for all students of a question. Answers, marks and running attempts are not affected; in a running attempt, the options may stand in another place after the update.

## 1.0.1

Fixed for teachers:

* Opening a question and saving it set the weights of the parts back to the usual ones, because the form showed the usual weights instead of the stored ones. Please check the weights of questions that were edited after own weights had been set: the plugin cannot tell this from an intended change.
* Choosing another template replaced a question name or a question text that the teacher had written, without asking. The form now asks first.
* When the session had ended, choosing a template or checking a study led to the login page, and everything typed into the form was lost. The form now stays open and says what happened, also when the server does not answer.

Fixed for students:

* When the answer of the server got lost while a study was being run, trying again used up a second study or ended in "You have run all the studies you may run". The same study is now shown.
* After such a lost answer, or when a study was run in a second tab, the page could count one study too few from then on, and every conclusion was thrown away when it was saved. The server now tells the number of the study. When no further study is allowed, the page asks to be loaded again and then shows the one that was run.
* A page that shows an earlier study than the one that counts, for example in a second tab or in a window beside it, says so and asks to load it again. Before, a conclusion drawn there was dropped without a word, and comparisons mixed the data of both studies.
* A server that did not answer blocked the question until the page was loaded again. After 30 seconds there is now a message, and the student can try again.
* When the session had ended, the next comparison led to the login page without a word. The page now stays and explains it.
* After a second study, a page that was loaded again before the answer had been saved showed the conclusion about the first study as the one about the second.
* When a teacher switched on "Announce the comparison before the study" while attempts were already there, a regrade halved the marks for the comparison of students who had not been asked to announce anything.
* In the drawing "Your study, repeated many times", the label "no difference" was cut off at the edge. On phones and narrow windows, labels and dots of all drawings were too small to see and are now larger.

## 1.0.0

First release.

* Students plan a study step by step within a budget, run it, compare the groups and draw a conclusion.
* Data are simulated from a hidden model and fit the plan of each student.
* Automatic marking of the plan, the comparison and the conclusion.
* 20 templates from ten subjects, with fields to change them and a check that shows how a question behaves.
* Review with the real effect, what else moved the numbers, and the results of many repeated studies.
