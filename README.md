<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Design a study, a Moodle question type. Same tablet, same question, two different answers. When patients decide for themselves, the tablet seems to change blood pressure by -14.8 mmHg. When chance decides and nobody knows, it is -5.8. The hidden truth is -5."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-qtype_studylab/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/reference.md#how-it-is-marked"><img src="docs/images/button-marking.svg" width="166" alt="How it is marked"></a>
</p>

Two plans for one question. The first compares people who already take the tablet with people who do not, and the tablet looks
three times as good as it is: in this story, people with high values avoid it. The second lets chance decide.

Both results came out of the plugin, from its template *Blood pressure tablet*. Behind each question is a hidden model, and the
data are drawn to fit the plan. A poor plan misleads, as in real life. All data are invented.

<table>
<tr>
<td width="52%" valign="top"><img src="docs/screenshots/plan.png" alt="Planning, choice 1 of 5: how is it decided which people get the tablet?"></td>
<td width="48%" valign="top">

**For students.** Read the story, plan within a budget, run the study, look at the data, say what it shows. All in plain words;
"randomised" and "blinding" are one click away. The review can show the [truth behind the data](docs/screenshots/truth.png).

**An honest answer pays.** A weak plan still earns more than half of the marks if its weaknesses are named. Claiming too much
costs marks. "No clear difference" is a good result, if that is what the data say.

</td>
</tr>
</table>

**For you.** Choose one of 20 templates from ten subjects and save. You can change the story, the effect, the prices and the
hidden influences. *Check this study* shows how the plans would be marked.

> [!TIP]
> If the quiz allows several attempts, hide the right answer until it closes. Otherwise students know the truth the second time.

<details>
<summary><b>What it leaves out</b>: dropouts, clusters, more than two groups</summary>

<br>

One treatment, one outcome, at most two groups, no repeated looks at growing data. The templates teach methods. They are not
facts about medicines, food or teaching. The interval covers chance only, and the question says so. It needs JavaScript and does
not work in the Moodle app.

</details>

<details>
<summary><b>The statistics behind it</b>: Welch, paired t, Newcombe, HC3</summary>

<br>

Welch and paired t test, difference of proportions with Newcombe intervals, and linear regression with robust standard errors
(HC3). Marking is automatic and gives the same result every time.

</details>

## Quality

<details>
<summary>104 unit tests, and 2,289 results compared with a separate calculation. Not tried on real phones or Safari.</summary>

<br>

| What | How much (version 1.0.4) |
|---|---|
| Unit tests | 104 tests with 655 checks, Moodle 4.5 and 5.3, PostgreSQL and MariaDB |
| Browser tests | 10 scenarios with 301 steps in Chrome on Moodle 4.5 and 5.3, with accessibility checks; in Firefox with version 1.0.3 |
| JavaScript tests | 36 tests in Node.js 22, among them an ended login and late answers |
| Statistics (1.0.2) | 2,289 results of all templates: difference, interval and p value agree |
| Trial (1.0.2) | 300 students, all 20 templates, two quizzes with 300 attempts each, with regrading, backup and restore |
| Outages (1.0.2) | slow, refusing and silent server, lost answer, ended session, two tabs |
| Update (1.0.2) | from 1.0.0 with 200 attempts: data, answers and marks the same |

The trials marked 1.0.2 were not repeated with this version. Not tested: real phones and tablets, Safari, screen readers, and
more than 300 students at the same moment. The [test plan](docs/TEST_PLAN.md) has what you need to repeat it.

</details>

**Install** on Moodle 4.5 to 5.3: upload the ZIP under *Site administration > Plugins > Install plugins*, or copy it to
`question/type/studylab` (from Moodle 5.1 `public/question/type/studylab`).

---

<p align="center"><a href="docs/reference.md">Reference</a> | <a href="UPGRADING.md">Upgrades</a> | <a href="CHANGELOG.md">Changes</a> | <a href="SUPPORT.md">Help</a> | <a href="SECURITY.md">Security</a> | <a href="CONTRIBUTING.md">Contribute</a> | <a href="LICENSE">GPL v3 or later</a>, by <a href="http://fliega.com">Fliega</a>, no warranty</p>
