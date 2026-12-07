<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace mod_cubereader;
defined('MOODLE_INTERNAL') || die();
final class activity {
    public static function save(\stdClass $data, bool $update): int {
        global $DB;
        $editor = $data->story_editor ?? null;
        $record = $update ? $DB->get_record('cubereader', ['id' => $data->instance], '*', MUST_EXIST) : new \stdClass();
        $record->course = $data->course;
        $record->name = $data->name;
        $record->intro = $data->intro ?? ($record->intro ?? '');
        $record->introformat = $data->introformat ?? ($record->introformat ?? FORMAT_HTML);
        $record->content = $editor['text'] ?? ($data->content ?? ($record->content ?? ''));
        $record->contentformat = $editor['format'] ?? ($data->contentformat ?? FORMAT_HTML);
        $defaults = ['sourcelang' => 'en', 'targetlang' => 'bg', 'cefr' => 'A2', 'accent' => 'en-GB',
            'voice' => 'george', 'enabled' => 1, 'allowlive' => 0, 'approvedonly' => 0];
        foreach ($defaults as $key => $default) { $record->$key = $data->$key ?? ($record->$key ?? $default); }
        \local_cubereader\language::validate_settings($record);
        \local_cubereader\source::from_html($record->content, $record->cefr, $record->accent,
            $record->sourcelang, $record->targetlang);
        $record->timemodified = time();
        if (!$update) { $record->timecreated = time(); $record->id = $DB->insert_record('cubereader', $record); }
        $cmid = (int)$data->coursemodule;
        $DB->set_field('course_modules', 'instance', $record->id, ['id' => $cmid]);
        $context = \context_module::instance($cmid);
        if ($editor) {
            $record->content = file_save_draft_area_files($editor['itemid'], $context->id, 'mod_cubereader',
                'content', 0, cubereader_get_editor_options($context), $record->content);
        }
        foreach (['narration', 'cover'] as $area) {
            $key = $area . 'files';
            if (isset($data->$key)) {
                file_save_draft_area_files($data->$key, $context->id, 'mod_cubereader', $area, 0,
                    ['subdirs' => false, 'maxfiles' => 1]);
            }
        }
        $DB->update_record('cubereader', $record);
        \core_completion\api::update_completion_date_event($cmid, 'cubereader', $record->id, $data->completionexpected ?? null);
        return (int)$record->id;
    }
    public static function media(\context_module $context, string $area): ?\stored_file {
        $files = get_file_storage()->get_area_files($context->id, 'mod_cubereader', $area, 0, 'id', false);
        return $files ? reset($files) : null;
    }
    public static function file_url(\stored_file $file): \moodle_url {
        return \moodle_url::make_pluginfile_url($file->get_contextid(), 'mod_cubereader', $file->get_filearea(),
            0, $file->get_filepath(), $file->get_filename());
    }
}
