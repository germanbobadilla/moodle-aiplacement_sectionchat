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
 * Adds a tutor button to each section, or one floating button when the format has no section headers.
 *
 * @module     aiplacement_sectionchat/sectionbuttons
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Chat from 'aiplacement_sectionchat/chat';
import Notification from 'core/notification';
import Templates from 'core/templates';
import {getString} from 'core/str';

/**
 * Find where a section's button goes.
 *
 * @param {Number} sectionid The section id.
 * @return {HTMLElement|null}
 */
const findHeader = (sectionid) => document.querySelector(
    `#region-main [data-for="section"][data-id="${sectionid}"] [data-for="section_title"]`
);

/**
 * Add a button to a section.
 *
 * @param {Object} section The section.
 * @param {HTMLElement} target Where to add it.
 * @return {Promise<HTMLElement>} The button.
 */
const addButton = async(section, target) => {
    const label = await getString('opentutor', 'aiplacement_sectionchat', section.name);
    const {html, js} = await Templates.renderForPromise('aiplacement_sectionchat/sectionbutton', {sectionid: section.id, label});
    return Templates.appendNodeContents(target, html, js)[0];
};

/**
 * Set up the buttons.
 */
export const init = async() => {
    const drawer = document.getElementById('sectionchat-drawer');
    if (!drawer) {
        return;
    }
    const sections = JSON.parse(drawer.dataset.sections);
    const chat = new Chat(drawer, sections);
    try {
        const located = sections.map((section) => ({section, header: findHeader(section.id)})).filter((item) => item.header);
        await Promise.all(located.map(({section, header}) => addButton(section, header)));
        if (!located.length) {
            // No section headers: an activity page, or a custom format or theme.
            const only = sections.length === 1 ? sections[0] : null;
            const title = only ? document.querySelector('#page-header .page-context-header') : null;
            if (title) {
                // An activity page: the button sits next to the activity's title, like on a section.
                await addButton(only, title);
            } else {
                // Otherwise one floating button: with one section it opens that section, else the drawer asks.
                const holder = document.createElement('div');
                holder.className = 'sectionchat-floating';
                document.body.append(holder);
                await addButton(only ?? {id: 0, name: await getString('pluginname', 'aiplacement_sectionchat')}, holder);
            }
        }
    } catch (error) {
        Notification.exception(error);
    }

    document.addEventListener('click', (event) => {
        const button = event.target.closest('.sectionchat-open');
        if (button) {
            event.preventDefault();
            chat.open(Number(button.dataset.sectionid), button);
        }
    });
};
