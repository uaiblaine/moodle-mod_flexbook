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

namespace mod_flexbook\tests\fixtures;

/**
 * A content type's edit form, reduced to the part that matters for authorisation.
 *
 * base_form declares no elements, so get_data() on a bare one has nothing to return and the override
 * that forces the fields deciding where a row lands cannot be observed. Every real content type calls
 * standard_elements(); the content bank one also posts contentid, which is the other field get_data()
 * decides on.
 *
 * @package    mod_flexbook
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class base_form_probe extends \mod_flexbook\form\base_form {
    /**
     * Declare the standard hidden inputs and a content bank id, as the content types' forms do.
     *
     * @return void
     */
    public function definition() {
        $this->standard_elements(false);
        $this->_form->addElement('hidden', 'contentid', null);
        $this->_form->setType('contentid', PARAM_INT);
    }
}
