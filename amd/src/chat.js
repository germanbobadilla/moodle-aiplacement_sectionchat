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
 * The tutor's chat drawer.
 *
 * @module     aiplacement_sectionchat/chat
 * @copyright  2026 German Bobadilla, MA
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import DrawerEvents from 'core/drawer_events';
import Notification from 'core/notification';
import Policy from 'core_ai/policy';
import Templates from 'core/templates';
import * as FocusLock from 'core/local/aria/focuslock';
import * as MessageDrawerHelper from 'core_message/message_drawer_helper';
import * as Repository from 'aiplacement_sectionchat/repository';
import {getString} from 'core/str';
import {isSmall} from 'core/pagehelpers';
import {publish, subscribe} from 'core/pubsub';

export default class Chat {
    /**
     * Constructor.
     *
     * @param {HTMLElement} drawer The drawer.
     * @param {Array} sections The sections, each with id and name.
     */
    constructor(drawer, sections) {
        this.drawer = drawer;
        this.sections = sections;
        this.courseId = Number(drawer.dataset.courseid);
        this.userId = Number(drawer.dataset.userid);
        this.sectionId = 0;
        this.trigger = null;
        this.busy = false;
        this.focusLocked = false;
        this.page = document.getElementById('page');
        this.body = drawer.querySelector('[data-region="body"]');
        this.title = drawer.querySelector('#sectionchat-title');
        this.footer = drawer.querySelector('[data-region="footer"]');
        this.typing = drawer.querySelector('[data-region="typing"]');
        this.input = drawer.querySelector('[data-region="input"]');
        this.picker = drawer.querySelector('[data-region="picker"]');
        this.select = drawer.querySelector('[data-region="sectionselect"]');
        this.modeButtons = drawer.querySelector('[data-region="modes"]');
        this.submit = drawer.querySelector('[data-region="form"] [type="submit"]');
        for (const section of sections) {
            this.select.add(new Option(section.name, section.id));
        }
        this.registerListeners();
    }

    /**
     * Register event listeners.
     */
    registerListeners() {
        this.drawer.addEventListener('click', (event) => {
            const action = event.target.closest('[data-action]');
            if (!action) {
                return;
            }
            if (action.dataset.action === 'close') {
                this.close();
            } else if (action.dataset.action === 'clear') {
                this.clear();
            } else if (action.dataset.action === 'mode') {
                this.send(action.dataset.prompt, action.dataset.mode);
            } else if (action.dataset.action === 'accept') {
                Policy.acceptPolicy().then(() => this.showChat()).catch(Notification.exception);
            } else if (action.dataset.action === 'decline') {
                this.close();
            }
        });
        this.drawer.addEventListener('submit', (event) => {
            event.preventDefault();
            const question = event.target.closest('[data-region="question"]');
            if (question) {
                this.answer(question);
            } else {
                this.send(this.input.value.trim(), '');
            }
        });
        this.input.addEventListener('keydown', (event) => {
            if (event.key === 'Enter' && !event.shiftKey) {
                event.preventDefault();
                this.send(this.input.value.trim(), '');
            }
        });
        this.select.addEventListener('change', () => this.show(Number(this.select.value)));
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && this.isOpen()) {
                this.close();
            }
        });
        subscribe(DrawerEvents.DRAWER_SHOWN, () => {
            if (this.isOpen()) {
                this.close();
            }
        });
    }

    /**
     * Whether the drawer is open.
     *
     * @return {Boolean}
     */
    isOpen() {
        return this.drawer.classList.contains('show');
    }

    /**
     * Open the drawer on a section. Section 0 means ask which section.
     *
     * @param {Number} sectionId The section id.
     * @param {HTMLElement} trigger Where focus returns on closing.
     */
    open(sectionId, trigger) {
        this.trigger = trigger;
        if (!this.isOpen()) {
            MessageDrawerHelper.hide();
            publish(DrawerEvents.DRAWER_EXCLUSIVE_REQUESTED, {region: 'right'});
            this.drawer.classList.add('show');
            this.drawer.setAttribute('tabindex', 0);
            this.page?.classList.add('show-drawer-right');
            if (isSmall()) {
                FocusLock.trapFocus(this.drawer);
                this.drawer.setAttribute('role', 'dialog');
                this.drawer.setAttribute('aria-modal', 'true');
                this.focusLocked = true;
            }
        }
        this.picker.hidden = sectionId !== 0;
        this.show(sectionId || Number(this.select.value));
    }

    /**
     * Close the drawer and put focus back.
     */
    close() {
        if (this.focusLocked) {
            FocusLock.untrapFocus();
            this.drawer.setAttribute('role', 'region');
            this.drawer.removeAttribute('aria-modal');
            this.focusLocked = false;
        }
        this.drawer.classList.remove('show');
        this.drawer.setAttribute('tabindex', -1);
        this.page?.classList.remove('show-drawer-right');
        publish(DrawerEvents.DRAWER_EXCLUSIVE_RELEASED, {region: 'right'});
        this.trigger?.focus();
    }

    /**
     * Show a section, checking the AI policy first.
     *
     * @param {Number} sectionId The section id.
     */
    async show(sectionId) {
        this.sectionId = sectionId;
        this.select.value = sectionId;
        const section = this.sections.find((item) => item.id === sectionId);
        this.title.textContent = await getString('tutorfor', 'aiplacement_sectionchat', section?.name ?? '');
        this.body.replaceChildren();
        try {
            if (await Policy.getPolicyStatus(this.userId)) {
                await this.showChat();
            } else {
                this.footer.hidden = true;
                const {html, js} = await Templates.renderForPromise('core_ai/policyblock', {});
                Templates.replaceNodeContents(this.body, html, js);
                this.body.querySelector('[data-action="accept"]')?.focus();
            }
        } catch (error) {
            Notification.exception(error);
        }
    }

    /**
     * Load the conversation.
     */
    async showChat() {
        this.footer.hidden = false;
        this.body.replaceChildren();
        const {items} = await Repository.getHistory(this.courseId, this.sectionId);
        await this.addItems(items);
        this.input.focus();
    }

    /**
     * Send a message.
     *
     * @param {String} text The message.
     * @param {String} mode The mode, or empty.
     */
    async send(text, mode) {
        if (this.busy || !text) {
            return;
        }
        this.input.value = '';
        await this.addItems([{type: 'user', html: this.escape(text)}]);
        await this.request(Repository.sendMessage(this.courseId, this.sectionId, text, mode));
    }

    /**
     * Send a question card's answer.
     *
     * @param {HTMLFormElement} form The card.
     */
    async answer(form) {
        if (this.busy) {
            return;
        }
        const field = `q${form.dataset.pendingid}`;
        const response = new FormData(form).getAll(field).join(',').trim();
        if (!response) {
            return;
        }
        form.querySelector('fieldset').disabled = true;
        form.querySelector('[type="submit"]').remove();
        await this.request(Repository.answerQuestion(this.courseId, this.sectionId, Number(form.dataset.pendingid), response));
    }

    /**
     * Wait for a reply and show it.
     *
     * @param {Promise} call The web service call.
     */
    async request(call) {
        this.setBusy(true);
        try {
            const {items} = await call;
            await this.addItems(items);
        } catch (error) {
            await this.addItems([{type: 'error', html: this.escape(error.message)}]);
        } finally {
            this.setBusy(false);
            this.input.focus();
        }
    }

    /**
     * Clear the conversation.
     */
    async clear() {
        if (this.busy) {
            return;
        }
        try {
            await Repository.clearHistory(this.courseId, this.sectionId);
            this.body.replaceChildren();
            this.input.focus();
        } catch (error) {
            Notification.exception(error);
        }
    }

    /**
     * Turn sending on or off.
     *
     * @param {Boolean} busy Whether a reply is on its way.
     */
    setBusy(busy) {
        this.busy = busy;
        this.typing.hidden = !busy;
        this.submit.disabled = busy;
        this.modeButtons.querySelectorAll('button').forEach((button) => {
            button.disabled = busy;
        });
        this.scroll();
    }

    /**
     * Add items to the chat.
     *
     * @param {Array} items The items.
     */
    async addItems(items) {
        for (const item of items) {
            const rendered = item.type === 'question' ?
                await Templates.renderForPromise('aiplacement_sectionchat/question', {
                    ...item.question,
                    issingle: item.question.kind === 'single',
                    ismultiple: item.question.kind === 'multiple',
                    istext: item.question.kind === 'text',
                    options: item.question.options.map((option) => ({
                        ...option,
                        issingle: item.question.kind === 'single',
                        ismultiple: item.question.kind === 'multiple',
                        pendingid: item.question.pendingid,
                    })),
                }) :
                await Templates.renderForPromise('aiplacement_sectionchat/message', {
                    ...item,
                    isresult: item.type === 'result',
                    result: item.outcome,
                    outcome: item.outcome ? await getString(`outcome_${item.outcome}`, 'aiplacement_sectionchat') : '',
                });
            Templates.appendNodeContents(this.body, rendered.html, rendered.js);
        }
        this.scroll();
    }

    /**
     * Escape text for showing it before the server has seen it.
     *
     * @param {String} text The text.
     * @return {String}
     */
    escape(text) {
        const element = document.createElement('div');
        element.textContent = text;
        return element.innerHTML;
    }

    /**
     * Keep the latest message in view.
     */
    scroll() {
        this.body.scrollTop = this.body.scrollHeight;
    }
}
