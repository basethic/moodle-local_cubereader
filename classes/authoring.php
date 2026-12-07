<?php
// SPDX-License-Identifier: GPL-3.0-or-later
namespace local_cubereader;
defined('MOODLE_INTERNAL') || die();

/** Shared, read-only editorial navigation and export readiness. */
final class authoring {
    public static function automation_setup(int $cmid): void {
        global $PAGE;
        $PAGE->requires->js_call_amd('local_cubereader/automation_runtime_030', 'init', [$cmid]);
    }
    public static function automation_panel(int $cmid, bool $config = true): string {
        $label = \html_writer::empty_tag('input', ['type' => 'checkbox', 'id' => 'cr-auto-publish', 'checked' => 'checked'])
            . \html_writer::span(get_string('automatedpublish', 'local_cubereader'));
        return ($config ? util::reader_config_html($cmid) : '') . \html_writer::div(
            \html_writer::tag('h3', get_string('automationtitle', 'local_cubereader'))
            . \html_writer::tag('p', get_string('automationintro', 'local_cubereader'))
            . \html_writer::tag('label', $label, ['class' => 'cr-auto-option', 'for' => 'cr-auto-publish'])
            . \html_writer::div(
                \html_writer::tag('button', get_string('autoprepare', 'local_cubereader'),
                    ['type' => 'button', 'id' => 'cr-auto-start', 'class' => 'btn btn-primary'])
                . \html_writer::tag('button', get_string('stop', 'local_cubereader'),
                    ['type' => 'button', 'id' => 'cr-auto-stop', 'class' => 'btn btn-outline-secondary', 'disabled' => 'disabled']), 'cr-actions')
            . \html_writer::tag('progress', '', ['id' => 'cr-auto-progress', 'class' => 'cr-progress', 'max' => 1, 'value' => 0,
                'aria-label' => get_string('prepareprogress', 'local_cubereader')])
            . \html_writer::tag('p', get_string('autoidle', 'local_cubereader'), ['id' => 'cr-auto-status', 'role' => 'status', 'class' => 'cr-prepare-status'])
            . \html_writer::link(new \moodle_url('/local/cubereader/export.php', ['id' => $cmid]),
                get_string('downloadttszip', 'local_cubereader'), ['id' => 'cr-auto-download', 'class' => 'btn btn-outline-primary', 'hidden' => 'hidden']),
            'cr-panel cr-auto-panel');
    }
    public static function summary(array $manifest, array $entries): array {
        $out = ['cards' => 0, 'reviewed' => 0, 'drafts' => 0, 'firstdraft' => 0, 'tts' => 0];
        foreach ($entries as $entry) {
            if ($entry->sourcehash !== $manifest['sourcehash']) { continue; }
            $out['cards']++;
            if (!empty($entry->reviewed)) { $out['reviewed']++; }
            else {
                $out['drafts']++;
                if (!$out['firstdraft']) { $out['firstdraft'] = (int)$entry->id; }
            }
        }
        $out['tts'] = count(audio::export_data($manifest, $entries)['manifest']['items']);
        return $out;
    }
    public static function header(object $cm, string $title): string {
        return \html_writer::div(
            \html_writer::link(util::view_url($cm), get_string('backtostory', 'local_cubereader'), ['class' => 'cr-back'])
            . \html_writer::tag('p', s(format_string($cm->name)), ['class' => 'cr-eyebrow'])
            . \html_writer::tag('h2', s($title), ['class' => 'cr-author-title']), 'cr-author-header');
    }
    public static function steps(int $cmid, string $current): string {
        $items = '';
        foreach (['prepare' => 'stepprepare', 'export' => 'steptts', 'import' => 'stepaudio', 'manage' => 'stepreview'] as $page => $key) {
            $attrs = ['class' => 'cr-step' . ($page === $current ? ' cr-step-current' : '')];
            if ($page === $current) { $attrs['aria-current'] = 'step'; }
            $items .= \html_writer::tag('li', \html_writer::link(
                new \moodle_url('/local/cubereader/' . $page . '.php', ['id' => $cmid]),
                get_string($key, 'local_cubereader'), $attrs));
        }
        return \html_writer::tag('nav', \html_writer::tag('ol', $items, ['class' => 'cr-steps']),
            ['aria-label' => get_string('editorialsteps', 'local_cubereader')]);
    }
    public static function review_url(int $cmid, array $summary): \moodle_url {
        return $summary['firstdraft'] ? new \moodle_url('/local/cubereader/edit.php', ['id' => $summary['firstdraft']])
            : new \moodle_url('/local/cubereader/manage.php', ['id' => $cmid]);
    }
}
