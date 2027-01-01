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

declare(strict_types=1);

namespace block_spacedeck\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

use block_spacedeck\local\card_files;
use block_spacedeck\local\card_importer;
use moodleform;

/**
 * Form to write a new shared card or edit one.
 *
 * Custom data: courseid, cardid (0 for a new card) and sections (names keyed by section id).
 *
 * @package    block_spacedeck
 * @author     Fliega
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class card_form extends moodleform {
    /**
     * Form fields: the two sides up front, tags and section below.
     *
     * @return void
     */
    protected function definition() {
        $mform = $this->_form;
        $editoroptions = card_files::editor_options($this->_customdata['context']);

        $mform->addElement('hidden', 'courseid', $this->_customdata['courseid']);
        $mform->setType('courseid', PARAM_INT);
        $mform->addElement('hidden', 'cardid', $this->_customdata['cardid']);
        $mform->setType('cardid', PARAM_INT);
        $mform->addElement('hidden', 'action', 'edit');
        $mform->setType('action', PARAM_ALPHA);

        $front = 'fronthtml_editor';
        $mform->addElement('editor', $front, get_string('cardfront', 'block_spacedeck'), ['rows' => 6], $editoroptions);
        $mform->setType($front, PARAM_RAW);
        $mform->addRule($front, null, 'required', null, 'client');
        $mform->addHelpButton($front, 'cardfront', 'block_spacedeck');

        $back = 'backhtml_editor';
        $mform->addElement('editor', $back, get_string('cardback', 'block_spacedeck'), ['rows' => 6], $editoroptions);
        $mform->setType($back, PARAM_RAW);
        $mform->addRule($back, null, 'required', null, 'client');

        $mform->addElement('text', 'tags', get_string('cardtags', 'block_spacedeck'), ['size' => 40, 'maxlength' => 255]);
        // Raw, because PARAM_TEXT cuts "p<0.05". The importer cleans the tags.
        $mform->setType('tags', PARAM_RAW);
        $mform->addHelpButton('tags', 'cardtags', 'block_spacedeck');

        $sections = [0 => get_string('nosection', 'block_spacedeck')] + array_map('s', $this->_customdata['sections']);
        $mform->addElement('select', 'sectionid', get_string('cardsection', 'block_spacedeck'), $sections);
        $mform->setType('sectionid', PARAM_INT);

        $this->add_action_buttons(true, get_string(
            $this->_customdata['cardid'] ? 'savechanges' : 'addcard',
            $this->_customdata['cardid'] ? 'core' : 'block_spacedeck'
        ));
    }

    /**
     * Check the card with the same rules as the importer.
     *
     * @param array $data Submitted values.
     * @param array $files Uploaded files.
     * @return array Errors keyed by field.
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $importer = new card_importer((int)$this->_customdata['courseid']);
        [, $problems] = $importer->check([1 => [
            'fronthtml' => $data['fronthtml_editor']['text'] ?? '',
            'backhtml' => $data['backhtml_editor']['text'] ?? '',
            'tags' => $data['tags'] ?? '',
            'sectionid' => $data['sectionid'] ?? 0,
        ]]);
        $fields = [
            get_string('error_importnoback', 'block_spacedeck') => 'backhtml_editor',
            get_string('error_importsection', 'block_spacedeck') => 'sectionid',
        ];
        foreach ($problems as $problem) {
            $errors[$fields[$problem['message']] ?? 'fronthtml_editor'] = $problem['message'];
        }
        return $errors;
    }
}
