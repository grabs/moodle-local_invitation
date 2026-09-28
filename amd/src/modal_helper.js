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
 * unilabel modal helper
 *
 * @author      Andreas Grabs <info@grabs-edv.de>
 * @copyright   2018 onwards Grabs EDV {@link https://www.grabs-edv.de}
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {Modal} from 'bootstrap';

/**
 * Initializes a modal helper for proper stacking, focus management,
 * and backdrop handling in a multi-modal environment.
 *
 * @param {string} modalselector - CSS selector for the modal element to be initialized.
 *
 * Features:
 * - Moves modal wrapper to document body on show to avoid stacking context issues
 * - Manages focus trapping within the modal using FocusLock
 * - Handles z-index stacking for modals and backdrops
 * - Ensures proper body overflow and modal-open class management
 * - Maintains accessibility by focusing the modal dialog on show
 */
export async function init(modalselector) {
    // Focusloc is loaded async. So it is imported with a "wait".
    const FocusLock = await import('core/local/aria/focuslock');
    const myModal = document.querySelector(modalselector);
    myModal.addEventListener('show.bs.modal', () => {
        var modalwrapper = document.querySelector(modalselector).closest('.modal-wrapper');
        document.body.append(modalwrapper);
    });
    myModal.addEventListener('shown.bs.modal', () => {
        var dialog = document.querySelector(modalselector + ' .modal-dialog');
        dialog.focus();
    });

    // Hack for stacked modals to show the backdrop with the right z-index.
    myModal.addEventListener('show.bs.modal', (e) => {
        let visibleModals = document.querySelectorAll('.modal.show');
        let zIndex = 1040 + (10 * visibleModals.length);
        e.target.style.zIndex = zIndex;

        // Set z-index for backdrop after short timeout.
        setTimeout(() => {
            const backdrops = document.querySelectorAll('.modal-backdrop:not(.modal-stack)');
            backdrops.forEach(backdrop => {
                backdrop.style.zIndex = zIndex - 1;
                backdrop.classList.add('modal-stack');
            });
        }, 100);
    });

    myModal.addEventListener('shown.bs.modal', () => {
        var modal = document.querySelector(modalselector);
        FocusLock.trapFocus(modal);
        document.querySelector('body').style.overflow = '';
    });

    myModal.addEventListener('hidden.bs.modal', () => {
        FocusLock.untrapFocus();
    });

    // Hack to enable stacked modals by making sure the .modal-open class
    // is set to the <body> when there is at least one modal open left.
    myModal.addEventListener('hidden.bs.modal', () => {
        let visibleModals = document.querySelectorAll('.modal.show');
        if (visibleModals.length > 0) {
            document.querySelector('body').classList.add('modal-open');
        }
    });
}

/**
 * Displays a modal dialog based on the given selector.
 *
 * @param {string|HTMLElement} modalselector - CSS selector string or DOM element for the modal.
 * @returns {void}
 */
export function show(modalselector) {
    const myModal = new Modal(modalselector, {focus: true});
    myModal.show();
}
