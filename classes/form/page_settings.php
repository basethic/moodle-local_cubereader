<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader\form;
defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->libdir . '/formslib.php');
final class page_settings extends \moodleform {
    public function definition(): void {
        $m = $this->_form;
        $m->addElement('hidden', 'id');
        $m->setType('id', PARAM_INT);
        $m->addElement('advcheckbox', 'enabled', get_string('enabled', 'local_cubereader'));
        $m->addElement('select', 'cefr', get_string('cefr', 'local_cubereader'), array_combine(['A1', 'A2', 'B1', 'B2'], ['A1', 'A2', 'B1', 'B2']));
        $m->addElement('select', 'accent', get_string('accent', 'local_cubereader'), ['en-GB' => 'British English (en-GB)']);
        $m->addElement('select', 'voice', get_string('voice', 'local_cubereader'), array_combine(
            ['george', 'lewis', 'isabella', 'alice', 'emma', 'lily', 'daniel', 'fable'],
            ['George', 'Lewis', 'Isabella', 'Alice', 'Emma', 'Lily', 'Daniel', 'Fable']));
        $m->addElement('advcheckbox', 'allowlive', get_string('allowlive', 'local_cubereader'));
        $m->addHelpButton('allowlive', 'allowlive', 'local_cubereader');
        $m->addElement('advcheckbox', 'approvedonly', get_string('approvedonly', 'local_cubereader'));
        $m->addHelpButton('approvedonly', 'approvedonly', 'local_cubereader');
        $this->add_action_buttons(true, get_string('savechanges'));
    }
}
