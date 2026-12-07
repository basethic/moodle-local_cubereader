<?php
// SPDX-License-Identifier: GPL-3.0-or-later
defined('MOODLE_INTERNAL') || die();
require_once($CFG->dirroot . '/course/moodleform_mod.php');
require_once(__DIR__ . '/lib.php');
class mod_cubereader_mod_form extends moodleform_mod {
    public function definition(): void {
        global $COURSE;
        $m = $this->_form;
        $m->addElement('header', 'general', get_string('general', 'form'));
        $m->addElement('text', 'name', get_string('name'), ['size' => 64]);
        $m->setType('name', PARAM_TEXT); $m->addRule('name', null, 'required', null, 'client');
        $m->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->standard_intro_elements();
        $m->addElement('header', 'storyheader', get_string('storyheader', 'mod_cubereader'));
        $m->addElement('editor', 'story_editor', get_string('storytext', 'mod_cubereader'), ['rows' => 16],
            cubereader_get_editor_options($this->context));
        $m->addRule('story_editor', null, 'required', null, 'client');
        $m->addHelpButton('story_editor', 'storytext', 'mod_cubereader');
        $maxbytes = get_max_upload_file_size(0, $COURSE->maxbytes, 50000000);
        $m->addElement('filemanager', 'narrationfiles', get_string('narration', 'mod_cubereader'), null,
            ['subdirs' => 0, 'maxfiles' => 1, 'maxbytes' => $maxbytes, 'accepted_types' => ['.mp3', '.wav', '.m4a', '.ogg']]);
        $m->addHelpButton('narrationfiles', 'narration', 'mod_cubereader');
        $m->addElement('filemanager', 'coverfiles', get_string('cover', 'mod_cubereader'), null,
            ['subdirs' => 0, 'maxfiles' => 1, 'maxbytes' => min($maxbytes, 10000000),
                'accepted_types' => ['.png', '.jpg', '.jpeg', '.webp']]);
        $m->addElement('header', 'readerheader', get_string('readerheader', 'mod_cubereader'));
        $m->addElement('select', 'sourcelang', get_string('sourcelang', 'mod_cubereader'), ['en' => 'English']);
        $m->addElement('select', 'targetlang', get_string('targetlang', 'mod_cubereader'), ['bg' => 'Български']);
        $m->addElement('static', 'languagehelp', '', get_string('languagehelp', 'mod_cubereader'));
        $m->addElement('select', 'cefr', get_string('cefr', 'local_cubereader'),
            array_combine(['A1', 'A2', 'B1', 'B2'], ['A1', 'A2', 'B1', 'B2'])); $m->setDefault('cefr', 'A2');
        $m->addElement('select', 'accent', get_string('accent', 'local_cubereader'), ['en-GB' => 'British English']);
        $voices = \local_cubereader\language::profile()['voices'];
        $m->addElement('select', 'voice', get_string('voice', 'local_cubereader'), array_combine($voices, array_map('ucfirst', $voices)));
        $m->setDefault('voice', 'george');
        foreach (['enabled' => 1, 'approvedonly' => 0, 'allowlive' => 0] as $key => $default) {
            $m->addElement('advcheckbox', $key, get_string($key, 'local_cubereader')); $m->setDefault($key, $default);
        }
        $m->addHelpButton('approvedonly', 'approvedonly', 'local_cubereader');
        $m->addHelpButton('allowlive', 'allowlive', 'local_cubereader');
        $m->disabledIf('allowlive', 'approvedonly', 'checked');
        $this->standard_coursemodule_elements(); $this->add_action_buttons();
        if (empty($this->_instance)) { $m->setDefault('visible', 0); }
    }
    public function data_preprocessing(&$defaults): void {
        if (empty($this->_instance) && !$this->is_submitted()) { $defaults['visible'] = 0; }
        $draft = file_get_submitted_draft_itemid('story_editor');
        $text = file_prepare_draft_area($draft, $this->context->id, 'mod_cubereader', 'content', 0,
            cubereader_get_editor_options($this->context), $defaults['content'] ?? '');
        $defaults['story_editor'] = ['text' => $text, 'format' => $defaults['contentformat'] ?? FORMAT_HTML, 'itemid' => $draft];
        foreach (['narration', 'cover'] as $area) {
            $draft = file_get_submitted_draft_itemid($area . 'files');
            file_prepare_draft_area($draft, $this->context->id, 'mod_cubereader', $area, 0, ['subdirs' => false, 'maxfiles' => 1]);
            $defaults[$area . 'files'] = $draft;
        }
    }
    public function validation($data, $files): array {
        $errors = parent::validation($data, $files);
        try {
            \local_cubereader\language::validate_settings((object)$data);
            \local_cubereader\source::from_html($data['story_editor']['text'] ?? '', $data['cefr'], $data['accent'],
                $data['sourcelang'], $data['targetlang']);
        } catch (moodle_exception $error) { $errors['story_editor'] = $error->getMessage(); }
        return $errors;
    }
}
