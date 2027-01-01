<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Manage the SpaceDeck deck of a course: cards, approvals, learner reports, import and class memory.
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/filelib.php');

use block_spacedeck\form\card_form;
use block_spacedeck\local\card_files;
use block_spacedeck\local\card_importer;
use block_spacedeck\local\deck;
use block_spacedeck\local\insights;
use block_spacedeck\local\moderation;
use block_spacedeck\output\manage_page;
use core\output\notification;

$courseid = required_param('courseid', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);
$cardid = optional_param('cardid', 0, PARAM_INT);

$course = get_course($courseid);
// The login page leads back to this address. Without it a teacher whose login has ended sees an error about a missing course.
// Only the form is repeated: all other actions need a new session key.
$wanted = ['courseid' => $courseid] + ($action === 'edit' ? ['action' => $action, 'cardid' => $cardid] : []);
$PAGE->set_url(new moodle_url('/blocks/spacedeck/manage_deck.php', $wanted));
require_login($course);
$context = context_course::instance($courseid);
$tabs = manage_page::tabs_for($context);
if (!$tabs) {
    require_capability('block/spacedeck:managecards', $context);
}
$tab = optional_param('tab', $tabs[0], PARAM_ALPHA);
if (!in_array($tab, $tabs, true)) {
    $tab = $tabs[0];
}
$filter = optional_param('status', 'all', PARAM_ALPHA);
if (!in_array($filter, moderation::FILTERS, true)) {
    $filter = 'all';
}
$page = optional_param('page', 0, PARAM_INT);

$baseurl = new moodle_url('/blocks/spacedeck/manage_deck.php', ['courseid' => $courseid]);
$PAGE->set_url(new moodle_url($baseurl, ['tab' => $tab]));
$PAGE->set_context($context);
$PAGE->set_pagelayout('incourse');
$PAGE->set_title(get_string('managedeck', 'block_spacedeck') . moodle_page::TITLE_SEPARATOR .
    format_string($course->shortname, true, ['context' => $context]));
$PAGE->set_heading(format_string($course->fullname, true, ['context' => $context]));
$PAGE->navbar->add(get_string('managedeck', 'block_spacedeck'), $baseurl);

if (!get_config('block_spacedeck', 'enabled')) {
    throw new moodle_exception('error_disabled', 'block_spacedeck');
}
$config = deck::course_config($courseid);
if ($config === null) {
    throw new moodle_exception('error_nodeck', 'block_spacedeck', new moodle_url('/course/view.php', ['id' => $courseid]));
}
$moderation = new moderation($courseid, (int)$USER->id);

if ($action === 'edit') {
    require_capability('block/spacedeck:managecards', $context);
    $card = $cardid ? $moderation->get_card($cardid) : null;
    $returnurl = new moodle_url($baseurl, ['tab' => manage_page::TAB_CARDS]);
    $editoroptions = card_files::editor_options($context);
    $form = new card_form(new moodle_url($baseurl), [
        'courseid' => $courseid,
        'cardid' => $cardid,
        'context' => $context,
        'sections' => insights::section_names($courseid),
    ]);
    $current = (object)[
        'fronthtml' => $card ? (string)$card->fronthtml : '',
        'fronthtmlformat' => $card ? (int)$card->fronthtmlformat : FORMAT_HTML,
        'backhtml' => $card ? (string)$card->backhtml : '',
        'backhtmlformat' => $card ? (int)$card->backhtmlformat : FORMAT_HTML,
        'tags' => $card ? (string)$card->tags : '',
        'sectionid' => $card ? (int)$card->sectionid : 0,
    ];
    $itemid = $card ? (int)$card->id : null;
    foreach (['fronthtml' => card_files::AREA_FRONT, 'backhtml' => card_files::AREA_BACK] as $field => $area) {
        file_prepare_standard_editor($current, $field, $editoroptions, $context, 'block_spacedeck', $area, $itemid);
    }
    $form->set_data($current);
    if ($form->is_cancelled()) {
        redirect($returnurl);
    }
    if ($data = $form->get_data()) {
        $importer = new card_importer($courseid);
        [$valid] = $importer->check([1 => [
            'fronthtml' => $data->fronthtml_editor['text'],
            'backhtml' => $data->backhtml_editor['text'],
            'tags' => $data->tags,
            'sectionid' => $data->sectionid,
        ]]);
        $content = $valid[1];
        if ($card) {
            $id = (int)$card->id;
        } else {
            [$id] = $importer->save($valid, deck::SOURCE_CURATED, deck::STATUS_ACTIVE, (int)$USER->id, time());
        }
        foreach (['fronthtml' => card_files::AREA_FRONT, 'backhtml' => card_files::AREA_BACK] as $field => $area) {
            $data = file_postupdate_standard_editor($data, $field, $editoroptions, $context, 'block_spacedeck', $area, $id);
            $content->$field = $data->$field;
        }
        if ($card) {
            $moderation->update_content($card, $content);
            $message = get_string('done_edit', 'block_spacedeck');
        } else {
            $DB->update_record('block_spacedeck_cards', (object)[
                'id' => $id,
                'fronthtml' => $content->fronthtml,
                'backhtml' => $content->backhtml,
            ]);
            $message = get_string('done_add', 'block_spacedeck');
        }
        redirect($returnurl, $message, null, notification::NOTIFY_SUCCESS);
    }
    $heading = get_string($card ? 'editcard' : 'addcard', 'block_spacedeck');
    $PAGE->navbar->add($heading);
    echo $OUTPUT->header();
    echo $OUTPUT->heading($heading);
    $form->display();
    echo $OUTPUT->footer();
    exit;
}

if ($action !== '') {
    require_sesskey();
    require_capability('block/spacedeck:managecards', $context);
    $returnparam = optional_param('returnurl', '', PARAM_LOCALURL);
    $returnurl = $returnparam !== '' ? new moodle_url($returnparam) : $baseurl;
    $done = $moderation->apply($action, $cardid);
    redirect($returnurl, get_string($done, 'block_spacedeck'), null, notification::NOTIFY_SUCCESS);
}

$renderable = new manage_page($context, $config, $moderation, $tab, $filter, $page);
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('managedeck', 'block_spacedeck'));
echo $OUTPUT->render_from_template('block_spacedeck/manage_deck', $renderable->export_for_template($OUTPUT));
echo $OUTPUT->footer();
