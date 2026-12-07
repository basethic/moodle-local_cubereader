<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader\form;
defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->libdir . '/formslib.php');
final class audio_import extends \moodleform {
    public function definition(): void {
        $m = $this->_form;
        $m->addElement('hidden', 'id'); $m->setType('id', PARAM_INT);
        $m->addElement('filepicker', 'audiozip', get_string('audiozip', 'local_cubereader'), null,
            ['accepted_types' => ['.zip'], 'maxbytes' => 100000000]);
        $m->addRule('audiozip', null, 'required', null, 'client');
        $m->addElement('advcheckbox', 'listened', get_string('listened', 'local_cubereader'));
        $this->add_action_buttons(true, get_string('importaudio', 'local_cubereader'));
    }
}
