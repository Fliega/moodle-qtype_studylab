<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

use qtype_studylab\local\definition;
use qtype_studylab\local\definition_check;
use qtype_studylab\local\grader;
use qtype_studylab\local\study_desk;
use qtype_studylab\local\template_library;

/**
 * Editing form of study design questions.
 *
 * @package    qtype_studylab
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class qtype_studylab_edit_form extends question_edit_form {
    #[\Override]
    protected function definition_inner($mform) {
        global $PAGE;
        $mform->addElement('header', 'studyheader', get_string('studyheader', 'qtype_studylab'));
        $mform->setExpanded('studyheader');
        $template = definition::decode(template_library::json(template_library::DEFAULT));
        $mform->addElement('selectgroups', 'template', get_string('template', 'qtype_studylab'), array_merge(
            ['' => ['' => get_string('templatekeep', 'qtype_studylab')]],
            template_library::menu()
        ));
        $mform->addHelpButton('template', 'template', 'qtype_studylab');
        // The editor changes the text field below it. Without JavaScript, only that one is shown.
        $id = html_writer::random_id('qtstl');
        $mform->addElement('html', $PAGE->get_renderer('core')->render_from_template('qtype_studylab/editor', ['uniqid' => $id]));
        $PAGE->requires->js_call_amd('qtype_studylab/editor', 'init', [
            $id,
            (int)$this->context->id,
            // A form that comes back with a message holds work of the author, also where it looks like a fresh template.
            (bool)data_submitted(),
        ]);
        $attributes = ['rows' => 20, 'cols' => 100, 'class' => 'font-monospace', 'spellcheck' => 'false'];
        $mform->addElement('textarea', 'definition', get_string('definition', 'qtype_studylab'), $attributes);
        $mform->setType('definition', PARAM_RAW);
        $mform->addHelpButton('definition', 'definition', 'qtype_studylab');
        if (empty($this->question->id)) {
            $mform->setDefault('template', template_library::DEFAULT);
            $mform->setDefault('definition', definition::encode($template));
            $mform->setDefault('name', $template['title']);
            $mform->setDefault('questiontext', ['text' => template_library::questiontext($template), 'format' => FORMAT_HTML]);
        }

        $mform->addElement('header', 'rulesheader', get_string('rulesheader', 'qtype_studylab'));
        $runs = range(1, study_desk::MAX_RUNS);
        $mform->addElement('select', 'runs', get_string('runs', 'qtype_studylab'), array_combine($runs, $runs));
        $mform->addHelpButton('runs', 'runs', 'qtype_studylab');
        $mform->setDefault('runs', $this->get_default_value('runs', 1));
        foreach (['planfirst' => 0, 'allowdownload' => 0, 'showtruth' => 1] as $name => $default) {
            $mform->addElement('selectyesno', $name, get_string($name, 'qtype_studylab'));
            $mform->addHelpButton($name, $name, 'qtype_studylab');
            $mform->setDefault($name, $this->get_default_value($name, $default));
        }

        $mform->addElement('header', 'weightsheader', get_string('weightsheader', 'qtype_studylab'));
        $mform->addElement('static', 'weightsinfo', '', get_string('weightsinfo', 'qtype_studylab'));
        // The default for one field of an array wins over the values of the question, so it has to be the stored one.
        foreach (grader::weights($this->question->options->weights ?? null) as $name => $weight) {
            $element = "weights[$name]";
            $mform->addElement('text', $element, get_string('part:' . $name, 'qtype_studylab'), ['size' => 4]);
            // A whole number type would turn 1,5 into 1 without a word. See validation().
            $mform->setType($element, PARAM_RAW_TRIMMED);
            $mform->setDefault($element, $weight);
        }
        $this->add_interactive_settings();
    }

    #[\Override]
    protected function data_preprocessing($question) {
        $question = parent::data_preprocessing($question);
        $question = $this->data_preprocessing_hints($question);
        if (isset($question->options->definition)) {
            foreach (['definition', 'runs', 'planfirst', 'allowdownload', 'showtruth'] as $field) {
                $question->$field = $question->options->$field;
            }
            $question->weights = grader::weights($question->options->weights);
        }
        return $question;
    }

    #[\Override]
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $problems = definition_check::problems($data['definition']);
        if ($problems) {
            $errors['definition'] = implode('<br>', array_map('s', $problems));
        }
        $weights = $data['weights'] ?? [];
        $isweight = static fn($weight): bool => is_scalar($weight) && preg_match('/^\d{1,3}$/D', (string)$weight) && $weight <= 100;
        $wrong = array_keys(array_filter($weights, static fn($weight): bool => !$isweight($weight)));
        if (!$wrong && $weights && array_sum($weights) <= 0) {
            $wrong = ['fair'];
        }
        foreach ($wrong as $name) {
            $errors["weights[$name]"] = get_string('error:weights', 'qtype_studylab');
        }
        return $errors;
    }

    #[\Override]
    public function qtype() {
        return 'studylab';
    }
}
