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
 * Page for the tests, where a text without its value keeps the place for it.
 *
 * SpaceDeck loads texts such as "{$a}d" once and fills them in itself. Moodle returns them as they are, the test kit refuses them.
 *
 * @module     block_spacedeck/tests
 * @copyright  2026 Fliega {@link http://fliega.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {page, stub, texts} from './kit/moodle.mjs';

/**
 * Opens an empty page with this content.
 *
 * @param {string} html
 */
export const show = (html) => {
    page(html);
    const own = stubsOfMoodle('core/str');
    const getString = async(key, component, a) => (a === undefined && component === 'block_spacedeck' && key in texts ? texts[key] : own.getString(key, component, a));
    stub('core/str', {...own, getString, getStrings: (list) => Promise.all(list.map(({key, component, param}) => getString(key, component, param)))});
};
