/* Copyright (C) 2026 THERSANE www.thersane.fr
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * An attachment of inbox dropped on the drop area of a card of Dolibarr (1.171.1), from another window or tab.
 * - The drag of inbox gives DownloadURL, a file only for the system (desktop, file manager): the page gets no file,
 *   the drop area of Dolibarr sent an empty form and Dolibarr 23 even said the file was added.
 * - The drag also gives application/x-inbox-file ({name, url} of the attachment, js/inbox-mail.js): the drop is
 *   stopped before the handler of Dolibarr, the file is fetched with the session, then dropped again as a real file.
 *   The handler of Dolibarr does the rest (rights, token, message, reload): nothing of the core is changed.
 * - Same origin only: the url of another site is never fetched.
 */
(function () {
	'use strict';

	const TYPE = 'application/x-inbox-file';
	const script = document.currentScript;
	const msgError = (script && script.dataset.error) || 'Error';

	function isInbox(dt) {
		return !!dt && Array.prototype.indexOf.call(dt.types || [], TYPE) !== -1;
	}

	function zoneOf(target) {
		return target && target.closest ? target.closest('.cssDragDropArea') : null;
	}

	function fail() {
		document.documentElement.style.cursor = '';
		if (window.jQuery && window.jQuery.jnotify) {
			window.jQuery.jnotify(msgError, 'error', true);
		} else {
			window.console.error(msgError);
		}
	}

	// The handler of Dolibarr highlights the area only for a drag holding « Files » (not given on every system)
	document.addEventListener('dragenter', e => {
		const zone = zoneOf(e.target);
		if (zone && isInbox(e.dataTransfer)) {
			zone.classList.add('highlightDragDropArea');
		}
	}, true);
	document.addEventListener('dragleave', e => {
		const zone = zoneOf(e.target);
		if (zone && isInbox(e.dataTransfer) && !zone.contains(e.relatedTarget)) {
			zone.classList.remove('highlightDragDropArea');
		}
	}, true);

	document.addEventListener('drop', e => {
		const zone = zoneOf(e.target);
		if (!zone || !isInbox(e.dataTransfer)) {
			return;
		}
		e.preventDefault();
		e.stopImmediatePropagation();
		let file = null;
		try {
			file = JSON.parse(e.dataTransfer.getData(TYPE));
		} catch (err) {
			file = null;
		}
		const url = file && file.url ? new URL(file.url, location.href) : null;
		if (!url || url.origin !== location.origin) {
			zone.classList.remove('highlightDragDropArea');
			fail();
			return;
		}
		document.documentElement.style.cursor = 'progress';
		fetch(url.href, { credentials: 'same-origin' })
			.then(r => {
				if (!r.ok) {
					throw new Error('HTTP ' + r.status);
				}
				return r.blob();
			})
			.then(blob => {
				const dt = new DataTransfer();
				dt.items.add(new File([blob], String(file.name || 'file'), { type: blob.type || 'application/octet-stream' }));
				// Without the private type: this drop goes to the handler of Dolibarr
				zone.dispatchEvent(new DragEvent('drop', { bubbles: true, cancelable: true, dataTransfer: dt }));
			})
			.catch(err => {
				window.console.error('inbox-dropfile', err);
				zone.classList.remove('highlightDragDropArea');
				fail();
			});
	}, true);
})();
