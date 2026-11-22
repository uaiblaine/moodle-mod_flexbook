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
 * Holds the player's next-page button until the page on screen has been read to the end.
 *
 * While the page on screen has content below the fold that the learner has not scrolled to, a
 * press on next (the button, the swipe and the arrow key all go through view.js's
 * nextAnnotation()) scrolls the content down by most of a screen instead of moving on, so a
 * keyboard user reaches the end by pressing next again. Nothing is disabled: the button keeps its
 * focus, its tooltip and its click. The same button shows a lock whenever next is held, by this
 * gate or by the page's completion settings ({@see completionHolds}).
 *
 * A rich text page scrolls in its `#content` body; a page shown in a frame scrolls in the frame's
 * document or in an element of it (PDF.js scrolls in `#viewerContainer`), so every element whose
 * overflow scrolls is a candidate and the one with the most hidden content is read. Same-origin
 * frames are read two levels deep. The furthest point reached is kept. Content that fits, or that
 * cannot be read (another origin), counts as read after a short settle; a frame still loading,
 * a PDF.js viewer without its pages included, holds that settle. A page read to the end
 * is remembered per user in the browser.
 *
 * Every change is published for a page that embeds the player: docs/reading-gate.md.
 *
 * @module     mod_flexbook/reading_gate
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {get_string as getString, get_strings as getStrings} from 'core/str';
import {dispatchEvent} from 'core/event_dispatcher';
import Notification from 'core/notification';
import {Tooltip} from 'bootstrap';
import {add as addToast} from './toast';
import {safeParse} from './utils';
import state from './state';

/** The event dispatched on the document whenever the published state changes. */
export const EVENT_READINGSTATE = 'flexbook:readingstate';

/** Share of the content that counts as read: the last lines often sit above a bottom margin. */
const DONE_RATIO = 0.95;

/** Pixels from the bottom that count as the bottom, and below which content counts as fitting. */
const SLACK = 48;

/** How many read pages the browser remembers per user, newest kept. */
const REMEMBER_LIMIT = 500;

/** How long content that fits is watched before it counts as read, for late images and layout. */
const SETTLE_MS = 600;

/** How long a frame that never loads (lazy, blocked) may delay the settle. */
const FRAME_WAIT_MS = 10000;

/** How long the pager stays highlighted after next is released. */
const RELEASE_MS = 1200;

/** Share of the visible height one held press scrolls. */
const SCROLL_SHARE = 0.85;

/** A held press shows its toast at most this often, so repeated presses do not stack them. */
const TOAST_GAP_MS = 4000;

/** Same-origin frames read below the page: the page's own frame and one inside it. */
const MAX_FRAME_DEPTH = 2;

/** Elements of one document inspected for an overflow that scrolls. */
const MAX_SCAN = 2000;

/** Children of a scroller watched for growth (late images, lazily rendered pages). */
const MAX_OBSERVED_CHILDREN = 20;

/** Controls that scroll on their own and are not the page's content. */
const SKIP_SELECTOR = 'textarea, select, [contenteditable], .tooltip';

const options = {
    iseditor: false,
    completedonload: false,
    preventskipping: false,
    describe: null,
};

const labels = {
    reading: '',
    completion: '',
};

const gate = {
    id: null,
    eligible: false,
    done: true,
    measured: false,
    ratio: 0,
    root: null,
    scrollers: [],
    cleanups: [],
    pendingFrames: new Set(),
    settleTimer: null,
    frameWaitTimer: null,
    frame: 0,
    held: false,
    heldId: null,
    releaseTimer: null,
    lastToast: 0,
    defaultLabel: '',
    signal: '',
};

/**
 * Whether an interaction's completion settings keep the learner on it.
 *
 * view.js refuses navigation with this rule and the next button's lock shows it, so the two
 * cannot disagree. A locked interaction holds in both directions; prevent skipping (the
 * activity's or the interaction's own) holds going forward only. Nothing holds an editor, an
 * interaction without completion, or one already completed.
 *
 * @param {Object|null} annotation The interaction on screen.
 * @param {String} direction 'next' or 'prev'.
 * @param {Object} rules The activity's rules.
 * @param {Boolean} rules.preventskipping Whether the activity prevents skipping.
 * @param {Boolean} rules.iseditor Whether the viewer edits the activity.
 * @returns {Boolean}
 */
export const completionHolds = (annotation, direction, {preventskipping, iseditor}) => {
    if (!annotation || iseditor || annotation.hascompletion != 1 || annotation.completed != false) {
        return false;
    }
    const advanced = safeParse(annotation.advanced, {});
    if (advanced.locked == 1) {
        return true;
    }
    return direction == 'next' && (preventskipping || advanced.preventskip == 1);
};

/**
 * The browser storage key of the pages this user has read to the end.
 *
 * @returns {String}
 */
const storageKey = () => 'mod_flexbook/readinggate/' + (window.M?.cfg?.userId || 0);

/**
 * The pages this user has read to the end, as the browser remembers them.
 *
 * @returns {Array} Interaction ids as strings, oldest first.
 */
const readRemembered = () => {
    try {
        const list = JSON.parse(window.localStorage.getItem(storageKey()) || '[]');
        return Array.isArray(list) ? list.map(String) : [];
    } catch (e) {
        return [];
    }
};

/**
 * Remember that this user read a page to the end.
 *
 * @param {String} id The interaction id.
 */
const remember = (id) => {
    try {
        const list = readRemembered().filter(item => item !== id);
        list.push(id);
        const ids = list.slice(-REMEMBER_LIMIT).map(item => (/^\d+$/.test(item) ? Number(item) : item));
        window.localStorage.setItem(storageKey(), JSON.stringify(ids));
    } catch (e) {
        // Private windows and blocked storage: the page asks again next time, nothing more.
    }
};

/**
 * Whether an element's overflow lets it scroll vertically.
 *
 * @param {HTMLElement} element The element.
 * @returns {Boolean}
 */
const overflowScrolls = (element) => {
    const view = element.ownerDocument.defaultView;
    const value = view ? view.getComputedStyle(element).overflowY : '';
    return value === 'auto' || value === 'scroll' || value === 'overlay';
};

/**
 * How much of an element's content is hidden below its visible height.
 *
 * @param {HTMLElement} element The scrolling element.
 * @returns {Number}
 */
const hiddenHeight = (element) => element.scrollHeight - element.clientHeight;

/**
 * Whether an element has content below its visible height.
 *
 * @param {HTMLElement} element The scrolling element.
 * @returns {Boolean}
 */
const scrolls = (element) => element.isConnected && hiddenHeight(element) > SLACK;

/**
 * How far an element has been read, from 0 to 1.
 *
 * @param {HTMLElement} element The scrolling element.
 * @returns {Number}
 */
const ratioOf = (element) => {
    if (element.scrollHeight - (element.scrollTop + element.clientHeight) <= SLACK) {
        return 1;
    }
    return (element.scrollTop + element.clientHeight) / element.scrollHeight;
};

/**
 * The element that holds the page's content: of those that scroll, the one hiding the most.
 *
 * @returns {HTMLElement|null}
 */
const mainScroller = () => {
    const scrolling = gate.scrollers.filter(scrolls);
    if (!scrolling.length) {
        return null;
    }
    return scrolling.reduce((a, b) => (hiddenHeight(b) > hiddenHeight(a) ? b : a));
};

/**
 * Whether next is held because the page on screen has not been read to the end.
 *
 * @returns {Boolean}
 */
const readingHeld = () => gate.eligible && gate.measured && !gate.done;

/**
 * Whether the page the gate follows is the one the player shows.
 *
 * @returns {Boolean}
 */
const isCurrent = () => Boolean(state.currentanno) && String(state.currentanno.id) === gate.id;

/**
 * Add an event listener that the next stopWatching() removes.
 *
 * @param {EventTarget} target The target.
 * @param {String} type The event type.
 * @param {Function} handler The handler.
 * @param {Object} listenerOptions The listener options.
 */
const listen = (target, type, handler, listenerOptions = {}) => {
    target.addEventListener(type, handler, listenerOptions);
    gate.cleanups.push(() => {
        try {
            target.removeEventListener(type, handler, listenerOptions);
        } catch (e) {
            // A frame that navigated away no longer holds the listener.
        }
    });
};

/**
 * Release what the previous page's watch attached.
 */
const stopWatching = () => {
    gate.cleanups.forEach(cleanup => cleanup());
    gate.cleanups = [];
    gate.scrollers = [];
    gate.pendingFrames.clear();
    window.clearTimeout(gate.settleTimer);
    window.clearTimeout(gate.frameWaitTimer);
    gate.settleTimer = null;
    gate.frameWaitTimer = null;
};

/**
 * Redraw on the next frame, once however many scroll events arrive before it.
 */
const scheduleRender = () => {
    if (!gate.frame) {
        gate.frame = window.requestAnimationFrame(render);
    }
};

/**
 * Mark the page on screen as read to the end.
 */
const markDone = () => {
    if (gate.done) {
        return;
    }
    gate.done = true;
    if (gate.eligible) {
        remember(gate.id);
    }
    scheduleRender();
};

/**
 * Measure the page's scrolling content and redraw.
 *
 * The furthest point reached is kept, so scrolling back up does not take the progress back.
 */
const measure = () => {
    if (!gate.eligible || gate.done || !gate.root) {
        return;
    }
    const main = mainScroller();
    window.clearTimeout(gate.settleTimer);
    if (!main) {
        if (gate.pendingFrames.size) {
            // A frame still loading may hold the content: its load measures again.
            return;
        }
        gate.settleTimer = window.setTimeout(() => {
            if (!mainScroller() && !gate.pendingFrames.size) {
                markDone();
            }
        }, SETTLE_MS);
        return;
    }
    gate.measured = true;
    gate.ratio = Math.max(gate.ratio, ratioOf(main));
    if (gate.ratio >= DONE_RATIO) {
        markDone();
        return;
    }
    scheduleRender();
};

/**
 * Remeasure after a scroll, a resize or content that grew.
 */
const onChange = () => measure();

/**
 * Watch elements for size changes with the observer of their own window.
 *
 * @param {Window} view The window the elements live in.
 * @param {Array} elements The elements.
 */
const observe = (view, elements) => {
    if (!view || !view.ResizeObserver || !elements.length) {
        return;
    }
    const observer = new view.ResizeObserver(onChange);
    elements.forEach(element => observer.observe(element));
    gate.cleanups.push(() => observer.disconnect());
};

/**
 * Every element inside a container, the container included, whose overflow scrolls.
 *
 * @param {HTMLElement} container The container.
 * @returns {Array}
 */
const collectScrollers = (container) => {
    const elements = [container, ...Array.from(container.querySelectorAll('*')).slice(0, MAX_SCAN)];
    return elements.filter(element => !element.matches(SKIP_SELECTOR) && overflowScrolls(element));
};

/**
 * Take elements as candidates and watch them and their first children for growth.
 *
 * @param {Array} elements The candidate scrollers.
 * @param {Window} view The window they live in.
 */
const addScrollers = (elements, view) => {
    const watched = [];
    elements.forEach(element => {
        gate.scrollers.push(element);
        watched.push(element, ...Array.from(element.children).slice(0, MAX_OBSERVED_CHILDREN));
    });
    observe(view, watched);
};

/**
 * Whether a frame has loaded, and its document when this page may read it.
 *
 * A frame not yet navigated shows the initial about:blank, which is readable whatever its source,
 * so it is still loading; a frame of another origin has no readable document but has loaded.
 *
 * @param {HTMLIFrameElement} iframe The frame.
 * @returns {Object} The document (or null) and whether the frame has loaded.
 */
const frameState = (iframe) => {
    let doc = null;
    try {
        doc = iframe.contentDocument;
    } catch (e) {
        doc = null;
    }
    if (!doc) {
        return {doc: null, loaded: true};
    }
    const source = iframe.getAttribute('src') || '';
    const initial = doc.URL === 'about:blank' && source !== '' && source !== 'about:blank';
    return {doc, loaded: !initial && doc.readyState === 'complete'};
};

/**
 * The pages element of a PDF.js viewer that has not laid its document out yet, if a frame holds one.
 *
 * The viewer's own page is complete long before the file arrives: until then its container is
 * empty, which would read as content that fits and count as read after the settle.
 *
 * @param {Document} doc The frame's document.
 * @returns {HTMLElement|null} The viewer's pages element while it has no page, or null.
 */
const emptyPdfViewer = (doc) => {
    const viewer = doc.querySelector('#viewerContainer #viewer');
    return viewer && !viewer.querySelector('.page') ? viewer : null;
};

/**
 * Watch the same-origin frames inside a container, and the frames inside those.
 *
 * Each load watches the whole page again: a frame that navigates has a new document.
 *
 * @param {HTMLElement|Document} container The element or document holding the frames.
 * @param {Number} depth How many frames deep these are.
 */
const watchFrames = (container, depth) => {
    container.querySelectorAll('iframe').forEach(iframe => {
        listen(iframe, 'load', () => rewatch());
        const {doc, loaded} = frameState(iframe);
        if (!loaded) {
            gate.pendingFrames.add(iframe);
            return;
        }
        if (!doc || !doc.documentElement || !doc.defaultView) {
            return;
        }
        const view = doc.defaultView;
        const pdfpages = emptyPdfViewer(doc);
        if (pdfpages && view.MutationObserver) {
            // Still loading, as a frame that has not navigated: its first page watches again.
            gate.pendingFrames.add(iframe);
            const observer = new view.MutationObserver(() => {
                if (pdfpages.querySelector('.page')) {
                    rewatch();
                }
            });
            observer.observe(pdfpages, {childList: true});
            gate.cleanups.push(() => observer.disconnect());
            return;
        }
        listen(view, 'scroll', onChange, {capture: true, passive: true});
        listen(view, 'resize', onChange, {passive: true});
        const scrollers = [doc.scrollingElement || doc.documentElement];
        if (doc.body) {
            scrollers.push(...collectScrollers(doc.body));
            observe(view, [doc.body]);
        }
        addScrollers(scrollers, view);
        if (depth < MAX_FRAME_DEPTH) {
            watchFrames(doc, depth + 1);
        }
    });
};

/**
 * Watch a page's message element, everything that scrolls inside it and its frames.
 *
 * Scroll events do not bubble, so they are caught on the way down, on the message and on each
 * frame's window.
 *
 * @param {HTMLElement} root The page's #message element.
 */
const attach = (root) => {
    stopWatching();
    gate.root = root;
    const view = root.ownerDocument.defaultView;
    listen(root, 'scroll', onChange, {capture: true, passive: true});
    listen(view, 'resize', onChange, {passive: true});
    addScrollers(collectScrollers(root), view);
    watchFrames(root, 1);
    if (gate.pendingFrames.size) {
        gate.frameWaitTimer = window.setTimeout(() => {
            gate.pendingFrames.clear();
            measure();
        }, FRAME_WAIT_MS);
    }
};

/**
 * Watch the page again after one of its frames loaded.
 */
const rewatch = () => {
    if (gate.root && gate.root.isConnected) {
        attach(gate.root);
        measure();
    }
};

/**
 * Start over for a page just shown.
 *
 * @param {Object} annotation The interaction, with its latest completion.
 */
const begin = (annotation) => {
    stopWatching();
    gate.root = null;
    gate.id = String(annotation.id);
    gate.ratio = 0;
    gate.measured = false;
    gate.eligible = !options.iseditor
        && !options.completedonload
        && annotation.completed != true
        && !readRemembered().includes(gate.id);
    gate.done = !gate.eligible;
};

/**
 * The page's interaction with its latest data, and the pages the counter counts.
 *
 * @param {String} id The interaction id.
 * @returns {Object} With annotation (or null) and countable (an array).
 */
const describe = (id) => {
    const described = options.describe ? options.describe(id) : null;
    return {
        annotation: described?.annotation || null,
        countable: described?.countable || [],
    };
};

/**
 * The state the button shows and the embedding page hears.
 *
 * @returns {Object|null}
 */
const pageState = () => {
    if (!gate.id) {
        return null;
    }
    const {annotation, countable} = describe(gate.id);
    const endscreen = gate.id === 'endscreen';
    const total = countable.length;
    const sequence = (state.sequence || []).map(String);
    const reading = readingHeld();
    const completion = !endscreen && completionHolds(annotation, 'next', options);
    return {
        id: gate.id,
        index: endscreen ? total : countable.findIndex(item => String(item.id) === gate.id) + 1,
        total,
        islast: !endscreen && sequence.length > 0 && sequence.indexOf(gate.id) === sequence.length - 1,
        reading,
        held: reading || completion,
        read: !gate.eligible || gate.done,
    };
};

/**
 * The tooltip and accessible name of the next button in a given state.
 *
 * @param {Object|null} info The page state.
 * @returns {String}
 */
const labelFor = (info) => {
    if (!info || !info.held) {
        return gate.defaultLabel;
    }
    return info.reading ? labels.reading : labels.completion;
};

/**
 * Give the next button its accessible name and tooltip.
 *
 * @param {HTMLElement} button The next button.
 * @param {String} text The text.
 */
const setLabel = (button, text) => {
    if (!text || button.getAttribute('aria-label') === text) {
        return;
    }
    button.setAttribute('aria-label', text);
    button.setAttribute('data-bs-title', text);
    // An existing tooltip read its title once, when it was made.
    Tooltip.getInstance(button)?.setContent({'.tooltip-inner': text});
};

/**
 * Highlight the pager briefly, to say that next goes on again.
 *
 * @param {HTMLElement} button The next button.
 */
const flashRelease = (button) => {
    const pager = button.closest('#anno-nav') || button;
    pager.classList.add('fb-next-released');
    window.clearTimeout(gate.releaseTimer);
    gate.releaseTimer = window.setTimeout(() => pager.classList.remove('fb-next-released'), RELEASE_MS);
};

/**
 * Draw the next button: the lock or the chevron, its state and why it holds.
 *
 * aria-disabled, never disabled: the button keeps its focus, its tooltip and its click.
 *
 * @param {Object|null} info The page state.
 */
const drawButton = (info) => {
    const button = document.querySelector('#controller #nextanno');
    if (!button) {
        return;
    }
    const held = Boolean(info && info.held);
    button.classList.toggle('fb-next-held', held);
    button.querySelectorAll('.fb-next-chevron').forEach(icon => {
        icon.hidden = held;
    });
    const lock = button.querySelector('.fb-next-lock');
    if (lock) {
        lock.hidden = !held;
    }
    if (held) {
        button.setAttribute('aria-disabled', 'true');
    } else {
        button.removeAttribute('aria-disabled');
    }
    setLabel(button, labelFor(info));
    if (gate.held && !held && gate.heldId === gate.id) {
        flashRelease(button);
    }
    gate.held = held;
    gate.heldId = gate.id;
};

/**
 * Tell the embedding page, when anything it hears about has changed.
 *
 * @param {Object|null} info The page state.
 */
const publish = (info) => {
    if (!info) {
        return;
    }
    const detail = {
        id: /^\d+$/.test(info.id) ? Number(info.id) : info.id,
        index: info.index,
        total: info.total,
        islast: info.islast,
        held: info.held,
        read: info.read,
    };
    const signal = JSON.stringify(detail);
    if (signal === gate.signal) {
        return;
    }
    gate.signal = signal;
    // Mirrored for a listener that attaches after the event.
    document.body.dataset.fbPageRead = info.read ? '1' : '0';
    document.body.dataset.fbLastPage = info.islast ? '1' : '0';
    dispatchEvent(EVENT_READINGSTATE, detail);
};

/**
 * Draw the button and publish the state.
 */
const render = () => {
    gate.frame = 0;
    const info = pageState();
    drawButton(info);
    publish(info);
};

/**
 * The page's message element while it is the one on screen.
 *
 * @param {String|Number} id The interaction id.
 * @returns {HTMLElement|null}
 */
const findMessage = (id) => {
    const escaped = window.CSS.escape(String(id));
    return document.querySelector(`#annotation-canvas #message[data-id="${escaped}"].active`);
};

/**
 * Follow the page the player shows: start over on a new one, re-attach to a re-rendered one.
 */
const refresh = () => {
    const current = state.currentanno;
    if (!current) {
        return;
    }
    if (current.id === 'endscreen') {
        if (gate.id !== 'endscreen') {
            stopWatching();
            gate.root = null;
            gate.id = 'endscreen';
            gate.eligible = false;
            gate.done = true;
        }
        scheduleRender();
        return;
    }
    const message = findMessage(current.id);
    if (!message) {
        // A popup interaction over the page, or a page still sliding in: the page stays as it was.
        return;
    }
    if (String(current.id) !== gate.id) {
        begin(describe(String(current.id)).annotation || current);
    }
    if (gate.root !== message) {
        attach(message);
    }
    measure();
    scheduleRender();
};

/**
 * Whether a press on next is held back by the reading gate.
 *
 * @returns {Boolean}
 */
export const holdsNext = () => {
    if (!isCurrent()) {
        return false;
    }
    measure();
    return readingHeld();
};

/**
 * Answer a held press: scroll the content down by most of a screen and say why.
 */
export const nudge = () => {
    const main = mainScroller();
    if (main) {
        const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        main.scrollBy({top: Math.round(main.clientHeight * SCROLL_SHARE), behavior: reduce ? 'auto' : 'smooth'});
    }
    const now = Date.now();
    if (now - gate.lastToast >= TOAST_GAP_MS) {
        gate.lastToast = now;
        addToast(getString('readinggatetoast', 'mod_flexbook'), {type: 'default', emoji: '📖'});
    }
};

/**
 * Get the gate ready for the player.
 *
 * @param {Object} config How the player was opened.
 * @param {Boolean} config.iseditor Whether the viewer edits the activity: never held by reading.
 * @param {Boolean} config.completedonload Whether the activity was complete when the page loaded.
 * @param {Boolean} config.preventskipping Whether the activity prevents skipping.
 * @param {Function} config.describe Given an interaction id, returns {annotation, countable}: the
 *     interaction with its latest data, and the interactions the page counter counts.
 */
export const init = ({iseditor, completedonload, preventskipping, describe: describer}) => {
    options.iseditor = Boolean(iseditor);
    options.completedonload = Boolean(completedonload);
    options.preventskipping = Boolean(preventskipping);
    options.describe = describer;
    const button = document.querySelector('#controller #nextanno');
    gate.defaultLabel = button ? button.getAttribute('aria-label') || '' : '';
    getStrings([
        {key: 'nextheldreading', component: 'mod_flexbook'},
        {key: 'nextheldcompletion', component: 'mod_flexbook'},
    ]).then(([reading, completion]) => {
        labels.reading = reading;
        labels.completion = completion;
        scheduleRender();
        return labels;
    }).catch(Notification.exception);
    ['interactionrun', 'completionupdated', 'annotationsrendered'].forEach(type => {
        document.addEventListener(type, refresh);
    });
};
