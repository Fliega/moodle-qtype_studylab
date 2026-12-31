# Listing for the Moodle plugins directory

## Name

Design a study: research methods question type

## Short summary

Research methods and statistics question type for Moodle 4.5 to 5.3: students design an experiment, choose the sample, run a simulated study and interpret the confidence interval. Plan and conclusion are marked automatically.

## Description

### Why a definition is not enough

Students can learn the words control group, blinding and confounder by heart and still trust a comparison of volunteers with everybody else. They notice the mistake when their own study goes wrong. In a real course there is rarely time or money for that.

In this quiz question, a study takes minutes. Behind it is a model with a real effect and hidden influences that only the teacher knows. The server draws data that fit the plan of the student. If the plan is poor, the data mislead.

### A question from start to end

1. Students read a short story with a research question, such as whether a tablet lowers blood pressure.
2. They plan one choice at a time: who gets the treatment, what the other group gets, who knows about it, how participants are found, what else is recorded and how many take part. Everything has to fit a budget.
3. They run the study. You allow one, two or three runs, and the latest one counts.
4. They look at the data and choose a way to compare the groups.
5. They say what the study shows, whether it supports a cause, to whom it applies and where it is weak.

The texts use everyday words. The technical terms and the statistical test are one click away.

### Marks for honest conclusions

Marking is automatic and has eight parts, whose weights you can change. With the usual weights, 45 of 100 points are for the plan: a fair comparison and enough participants. The other 55 are for a suitable comparison, reading the interval, and conclusions that fit the data the student has seen.

So a result without a clear difference is a good result if the student says so. A student with a weak plan can still collect points by naming its weaknesses, and loses them by claiming too much.

### Ready-made studies

There are 20 templates from biology, business, economics, education, engineering, environment, medicine, nutrition, psychology and sport. Choose one, save, and the question works. If you want your own, change the story, the size of the effect, the hidden influences, the prices or the budget. The button Check this study tries out the plans and warns you about a question that cannot be solved well.

### Options for teaching

- Let students announce their comparison before they see data, as in a registered study
- Let them download their data as a CSV file and continue in other software
- Show the truth in the review: the real effect, what else moved the numbers and a plan that works well

If students may attempt the quiz more than once, hide the right answer until the quiz is closed. Otherwise the second attempt starts with the truth.

### Statistics behind it

Depending on the plan, the plugin uses a Welch or paired t test, a comparison of proportions, or a linear regression that adjusts for recorded variables. Each result has a 95% confidence interval.

### Installation, roles and privacy

Upload the plugin under Site administration > Plugins > Install plugins. There are no site settings and no dependencies. Then create a question of the type Design a study in a question bank.

It adds no capabilities. Teachers need the right to write questions, students the right to attempt the quiz. Plans and answers are stored in the quiz attempt, where the privacy functions of Moodle export and delete them, and each run is an entry in the Moodle log. The last settings of a question author are kept as preferences and exported through the Privacy API. The plugin contacts no other server.

### Before you use it

- All data are invented. The templates teach methods and say nothing reliable about medicines, food or teaching.
- A study has one treatment, one outcome and at most two groups. Dropouts and clustered samples are not included.
- Students need JavaScript and a browser, because the Moodle app is not supported.

## Tags

research methods, statistics, study design, experiment, question type, confidence interval, simulation, quiz

## Links

- Source code: https://fliega.github.io/#plugin=moodle-qtype_studylab
- Documentation: https://github.com/Fliega/moodle-qtype_studylab#readme
- Issue tracker: https://github.com/Fliega/moodle-qtype_studylab/issues
