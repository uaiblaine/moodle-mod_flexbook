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
 * View module for flexbook
 *
 * @module     mod_flexbook/view
 * @copyright  2026 Sokunthearith Makara <sokunthearithmakara@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import $ from 'jquery';
import {get_string as getString, get_strings as getStrings} from 'core/str';
import {dispatchEvent} from 'core/event_dispatcher';
import {add as addToast} from './toast';
import Ajax from 'core/ajax';
import Templates from 'core/templates';
import Notification from 'core/notification';
import 'mod_interactivevideo/libraries/jquery-ui';
import state from './state';
import {effects} from 'mod_interactivevideo/sound';
import * as Fullscreen from 'mod_interactivevideo/fullscreen';
import {safeParse} from './utils';
import {isGlobalInteraction, buildNavigationSequence} from './interaction-utils';
import {init as initInstructions} from './instructions';
import {init as initCover} from './cover';
import * as ReadingGate from './reading_gate';
import {hideTooltips} from 'mod_interactivevideo/bsplugin';
import Prefetch from 'core/prefetch';

const isBS5 = $('body').hasClass('bs-5');
const bsAffix = isBS5 ? '-bs' : '';
const $body = $('body');

let $wrapper = $('#wrapper');
let $videowrapper = $('#video-wrapper');
let pendingNavigation = null;
let $startscreen = $('#start-screen');
let uprogress = null;
let annotations; // Array of annotations.
let contentTypes; // Array of available content types.
let doptions; // Display options.
let completionid; // Id of the completion record.
let sequence; // Sequence of annotations.

const $controlBar = $('#controller');
const $loader = $videowrapper.find('#background-loading');

// What reads the keys itself: form fields, editable text and the widgets the arrow keys move in.
const KEYBOARD_WIDGETS = [
    'input', 'textarea', 'select', '[contenteditable]:not([contenteditable="false"])', 'audio', 'video',
    ...['slider', 'spinbutton', 'textbox', 'combobox', 'listbox', 'option', 'radiogroup', 'radio', 'tablist', 'tab',
        'menu', 'menubar', 'menuitem', 'tree', 'treeitem', 'grid', 'application'].map(role => `[role="${role}"]`),
].join(',');

/**
 * Whether a keyboard shortcut should be ignored (typing in form fields or with modifiers).
 *
 * @param {KeyboardEvent} e Keyboard event.
 * @returns {boolean}
 */
const shouldIgnoreKeyboardShortcut = (e) => {
    return e.altKey || e.ctrlKey || e.metaKey
        || [e.target, document.activeElement].some(element => Boolean(element?.closest?.(KEYBOARD_WIDGETS)));
};

/**
 * A stored map as an object, whatever shape it was stored in.
 *
 * PHP writes an empty map as a list, and read as an array it would grow a null for every id below the one written.
 *
 * @param {Object|Array|null} stored What was stored, keyed by interaction id.
 * @returns {Object}
 */
const asMap = (stored) => Array.isArray(stored)
    ? Object.fromEntries(Object.entries(stored).filter(([, entry]) => entry))
    : stored || {};

/**
 * Whether the page is in RTL mode.
 *
 * @returns {boolean}
 */
const isRtl = () => {
    if (document.documentElement.getAttribute('dir') === 'rtl' || $body.hasClass('dir-rtl')) {
        return true;
    }
    return window.getComputedStyle(document.documentElement).direction === 'rtl';
};

/**
 * Scroll the player into the viewport once, as mod_interactivevideo does when its player is ready.
 *
 * The server decides whether the layout wants it ({@see \mod_flexbook\util::scroll_player_into_view()});
 * the browser keeps the last word, so a fragment in the address or a scroll position it restored on a
 * reload or a back navigation is left alone. The page does not always scroll the window: core's drawers
 * layout scrolls #page and Boost Union scrolls #page-wrapper, so the check and the navbar offset are
 * taken against whichever ancestor actually scrolls. 'nearest' brings in the whole player when it fits
 * and its top when it does not; the scroll margin keeps that top clear of the theme's fixed navbar.
 *
 * @param {boolean} enabled The server's decision, passed to init() as scrollintoview.
 */
const bringPlayerIntoView = (enabled) => {
    const wrapper = $wrapper.get(0);
    if (!enabled || !wrapper || window.location.hash) {
        return;
    }
    let scroller = wrapper.parentElement;
    while (scroller && scroller !== document.body
        && !(/auto|scroll/.test(getComputedStyle(scroller).overflowY) && scroller.scrollHeight > scroller.clientHeight)) {
        scroller = scroller.parentElement;
    }
    const inDocument = !scroller || scroller === document.body;
    if (inDocument ? window.scrollY > 0 : scroller.scrollTop > 0) {
        return;
    }
    const navbar = document.querySelector('.navbar.fixed-top');
    const scrollerTop = inDocument ? 0 : scroller.getBoundingClientRect().top;
    const offset = navbar ? Math.max(0, navbar.getBoundingClientRect().bottom - scrollerTop) : 0;
    wrapper.style.scrollMarginTop = offset + 'px';
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    window.requestAnimationFrame(() => {
        wrapper.scrollIntoView({behavior: reducedMotion ? 'auto' : 'smooth', block: 'nearest'});
    });
};

/**
 * Whether the player opens by itself once the page has loaded.
 *
 * It does for an 'aid' in the URL naming an item of this book (or the end screen), and for a start
 * screen with nothing on it but the play button. An 'aid' naming nothing is dropped from the URL with
 * a notice, and the start screen then decides.
 *
 * @returns {Promise<boolean>}
 */
const shouldOpenOnLoad = async() => {
    const url = new URL(window.location);
    const aid = url.searchParams.get('aid');
    if (aid) {
        if (annotations.find(x => x.id == aid) || aid == 'endscreen') {
            return true;
        }
        url.searchParams.delete('aid');
        window.history.replaceState({}, '', url);
        addToast(await getString('annotationnotfound', 'mod_flexbook'), {type: 'warning', emoji: '🔍'});
    }
    // The start-screen-only popup asks to start straight away: the learner already clicked Start on the page.
    return url.searchParams.get('autostart') == '1' || $startscreen.is('[data-empty]');
};

const init = async config => {
    // Move toast-wrapper to the #wrapper element so it can be displayed on top of the video in fullscreen mode.
    let $toast = $('.toast-wrapper').detach();
    $wrapper.append($toast);

    doptions = safeParse($('#doptions').text(), {});
    annotations = safeParse($('#annotations').text(), []);
    contentTypes = safeParse($('#contenttypes').text(), []);
    uprogress = safeParse($('#progress').text(), {});
    sequence = $('#sequence').text().split(',');
    let ctRenderer = {};
    state.ctRenderer = ctRenderer;

    // Set completion id for later use.
    completionid = uprogress.id || null;
    state.config = {
        token: null,
        extendedcompletion: null,
        isCompleted: false,
        iseditor: false,
        isGuest: false,
        ...config,
        completionid,
        isEditMode: false,
        isPreviewMode: false,
        darkmode: doptions.darkmode == 1
    };

    const isEmbed = new URLSearchParams(window.location.search).get('embed') === '1';
    const isSmallScreen = window.innerWidth < 768;
    const isMobile = /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent);
    const isMobileApp = typeof window.MoodleApp !== 'undefined' || document.body.classList.contains('path-mod-flexbook-mobile');

    const shouldShowMascot = document.body.classList.contains('kidtheme') && doptions.character && doptions.character !== 'none'
        && !isEmbed && !isSmallScreen && !isMobile && !isMobileApp;

    if (shouldShowMascot) {
        const MascotModule = await import('mod_flexbook/character');
        const Mascot = MascotModule.default || MascotModule;
        Mascot.init(doptions.character, config.firstname, config.new);
    }

    initInstructions();
    // What says that a completion was not saved cannot be fetched once the connection is gone.
    Prefetch.prefetchTemplate('mod_flexbook/toastmessage');

    // Initialize interaction tracking data from saved progress (resumable).
    const interactionData = asMap(safeParse(uprogress.details, {}));
    state.interactionData = interactionData;
    let interactionStartTime = null;
    let trackingAnnotationId = null;

    /**
     * Returns the total accumulated timespent for an annotation in milliseconds,
     * including any currently-running live elapsed time not yet flushed.
     *
     * @param {number|string} id - The annotation ID.
     * @returns {number} Total ms spent on the annotation.
     */
    state.getTimespent = (id) => {
        const saved = (interactionData[id] && interactionData[id].t) || 0;
        const live = (trackingAnnotationId == id && interactionStartTime !== null)
            ? Date.now() - interactionStartTime
            : 0;
        return saved + live;
    };

    const pauseInteractionTimer = () => {
        // Flush elapsed time into the total, but keep trackingAnnotationId so we can resume.
        if (trackingAnnotationId !== null && interactionStartTime !== null) {
            const elapsed = Date.now() - interactionStartTime;
            if (!interactionData[trackingAnnotationId]) {
                interactionData[trackingAnnotationId] = {t: 0, v: 0};
            }
            interactionData[trackingAnnotationId].t = (interactionData[trackingAnnotationId].t || 0) + elapsed;
            interactionStartTime = null; // Paused – not tracking anymore but annotation id preserved.
            state.interactionData = interactionData;
        }
    };

    const resumeInteractionTimer = () => {
        // Restart the clock for whatever annotation was running before the pause.
        if (trackingAnnotationId !== null && interactionStartTime === null) {
            interactionStartTime = Date.now();
        }
    };

    const stopInteractionTimer = () => {
        pauseInteractionTimer();
        trackingAnnotationId = null; // Fully reset – no annotation is active.
    };

    $(document).on('interactionrun', function(e) {
        stopInteractionTimer(); // Flush any previously running timer.
        const annotation = e.detail.annotation;
        const id = annotation.id;
        if (!interactionData[id]) {
            interactionData[id] = {t: 0, v: 0};
        }
        interactionData[id].v = (interactionData[id].v || 0) + 1;
        trackingAnnotationId = id;
        interactionStartTime = Date.now();
        state.interactionData = interactionData;
    });

    $(document).on('interactionclose interactionrefresh', function() {
        stopInteractionTimer();
    });

    /**
     * The outcome rows a save_progress response carries, if any.
     *
     * The two modules answer differently: one returns the record as a JSON string, the
     * other wraps it in a web service envelope.
     *
     * @param {Object|String} response The response passed on the completionupdated event.
     * @returns {Array|null} The rows, or null when the response holds none.
     */
    const outcomeRowsFrom = (response) => {
        let payload = response;
        if (payload && typeof payload === 'object' && typeof payload.data === 'string') {
            payload = payload.data;
        }
        if (typeof payload === 'string') {
            try {
                payload = JSON.parse(payload);
            } catch (e) {
                return null;
            }
        }
        return payload && payload.outcomes ? payload.outcomes : null;
    };

    /**
     * Redraws the outcome lists on the start screen (the cover) and the end screen.
     *
     * Both screens were rendered before this attempt, so the ratings they show are stale as
     * soon as the learner completes anything.
     *
     * @param {Object|String} response The response passed on the completionupdated event.
     * @returns {void}
     */
    const refreshOutcomeLists = (response) => {
        const lists = [
            ['[data-region="outcomelist"]', 'mod_interactivevideo/player/outcomelist'],
            ['[data-region="fbcover-outcomes"]', 'mod_flexbook/cover_outcomes'],
        ].filter(([selector]) => $(selector).length);
        if (lists.length === 0) {
            return;
        }
        const rows = outcomeRowsFrom(response);
        if (!rows) {
            return;
        }
        lists.forEach(([selector, template]) => {
            Templates.render(template, {outcomes: rows})
                .then((html) => {
                    $(selector).replaceWith(html);
                    return html;
                })
                .catch(() => {
                    // Leave the list as it was rendered on load.
                    return false;
                });
        });
    };

    $(document).on('completionupdated', function(e) {
        refreshOutcomeLists((e.originalEvent || e).detail.response);
    });

    $(document).on('fb:ended', function() {
        if (!uprogress.timeended && !state.reachendSent) {
            saveInteractionData(true);
            state.reachendSent = true;
        } else {
            saveInteractionData(false);
        }
    });

    let isSaving = false;
    const saveInteractionData = (reachend = false, force = false) => {
        if (isSaving && !reachend && !force) {
            return Promise.resolve(null);
        }
        pauseInteractionTimer(); // Flush without resetting trackingAnnotationId.
        const lastviewed = state.currentanno ? state.currentanno.id : 0;
        const details = state.interactionData || interactionData;
        const args = {
            contextid: M.cfg.contextid,
            completionid: state.config.completionid || 0,
            details: JSON.stringify(details),
            lastviewed,
            reachend,
        };

        if (reachend || force) {
            return Ajax.call([{
                methodname: 'mod_flexbook_save_interaction_data',
                args
            }])[0].then(response => {
                const data = safeParse(response.data, {});
                if (data.overallcomplete) {
                    state.config.isCompleted = true;
                }
                if (reachend) {
                    dispatchEvent('flexbook:reached_end');
                }
                return data;
            }).catch(e => window.console.error(e));
        }

        isSaving = true;
        const url = `${M.cfg.wwwroot}/lib/ajax/service.php?sesskey=${M.cfg.sesskey}`;
        const body = JSON.stringify([{index: 0, methodname: 'mod_flexbook_save_interaction_data', args}]);
        navigator.sendBeacon(url, new Blob([body], {type: 'application/json'}));

        // Allow subsequent saves after a short delay (e.g. if the user stays on page).
        setTimeout(() => {
            isSaving = false;
        }, 1000);

        // The beacon is fire-and-forget, but every path here returns a promise so callers can chain.
        return Promise.resolve(null);
    };

    state.saveInteractionData = ({reachend = false, force = false} = {}) => {
        return saveInteractionData(reachend, force);
    };

    // The start-screen-only popup saves the learner's place this way before it closes.
    // Nothing is open yet if it closes before the book starts, and saving then would lose the resume point.
    window.flexbookSaveProgress = () => (state.currentanno ? saveInteractionData(false, true) : Promise.resolve());

    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'hidden') {
            saveInteractionData();
        } else if (document.visibilityState === 'visible') {
            resumeInteractionTimer();
        }
    });

    window.addEventListener('pagehide', () => {
        saveInteractionData();
    });

    window.addEventListener('beforeunload', () => {
        saveInteractionData();
    });

    initCover();

    /**
     * Show the fullscreen state on the wrapper and its button, and fit the player to the new space.
     *
     * Called by the fullscreen controller each time the state really changes, whatever changed it: the
     * button, the F key, the browser's own exit or Esc in the simulated mode.
     *
     * @param {Boolean} on Whether the wrapper is now fullscreen
     */
    const applyFullscreenState = (on) => {
        $('#fullscreen i').toggleClass('bi-fullscreen', !on).toggleClass('bi-fullscreen-exit', on);
        $wrapper.toggleClass('fullscreen', on);
        resizeVideoWrapper();
    };

    /* The controller from mod_interactivevideo: real fullscreen where the browser grants it, and the wrapper pinned
       over the viewport where it does not (Safari on iPhone offers fullscreen to video elements only, the
       Moodle App's web view and an iframe without the permission refuse it). It reads the wrapper as soon
       as it is created, so a page without one gets a controller that is never active. */
    const wrapperElement = $wrapper.get(0);
    const fullscreen = wrapperElement
        ? Fullscreen.create(wrapperElement, applyFullscreenState)
        : {toggle: () => Promise.resolve(), isActive: () => false};

    // No orientation lock: an item is not always a landscape video.
    const toggleFullscreen = () => fullscreen.toggle(false);

    /**
     * The width the stage can actually give the player, capped by the iframe viewport.
     *
     * #wrapper follows the stage's inline pixel width. After the activity modal leaves wide mode
     * that width is still the old one, and flex min-content keeps the container stretched, so both
     * report the wide size. The iframe viewport does shrink, so it is the cap.
     *
     * @param {Number} fallback The width to use when neither can be measured.
     * @returns {Number}
     */
    const stageContentWidth = (fallback) => {
        const stage = document.getElementById('interactivevideo-container');
        const viewportWidth = document.documentElement.clientWidth;
        if (!stage || viewportWidth <= 0) {
            return fallback;
        }
        const stageStyle = window.getComputedStyle(stage);
        const stagePad = (parseFloat(stageStyle.paddingLeft) || 0) + (parseFloat(stageStyle.paddingRight) || 0);
        const stageContent = Math.max(0, stage.clientWidth - stagePad);
        let viewportContent = Math.max(0, viewportWidth - stagePad);
        if (stage.classList.contains('chapter-open') && window.innerWidth >= 1200 && stageContent > viewportContent) {
            viewportContent = Math.max(0, viewportContent - 400);
        }
        return Math.min(stageContent, viewportContent) || fallback;
    };

    const resizeVideoWrapper = () => {
        const aspectRatio = doptions.aspectratio;
        if (!aspectRatio || aspectRatio === '') {
            const limited = doptions.limitedwidth != 0;
            $videowrapper.css({
                width: '',
                height: '',
                maxWidth: limited ? '' : 'unset',
                maxHeight: '',
                margin: '',
                // Embed mode fills the iframe exactly; any top offset there makes it scroll.
                marginTop: doptions.kidtheme == 1 && !$body.hasClass('embed-mode') ? 5 : '',
            });
            return;
        }

        const [ratioW, ratioH] = aspectRatio.split(':').map(Number);
        const ratio = ratioW / ratioH;

        const controllerHeight = doptions.controlbar == 1 ? ($controlBar.outerHeight() || 55) : 0;
        const gap = $body.hasClass('embed-mode') ? 0 : 50;
        let availableHeight = window.innerHeight - controllerHeight - gap;
        if (doptions.distractionfreemode != 1) {
            availableHeight -= 40;
        }
        let availableWidth = stageContentWidth($wrapper.width());

        if (!fullscreen.isActive()) {
            const $navbar = $('.fixed-top, #nav-drawer'); // Moodle navbar.
            const navbarHeight = $navbar.length ? $navbar.outerHeight() : 0;
            availableHeight -= navbarHeight;
        } else {
            const fsMargin = 32; // Total margin (16px on each side).
            availableHeight = window.innerHeight - controllerHeight - fsMargin;
            availableWidth = window.innerWidth - fsMargin;
        }

        let newWidth = availableWidth;
        let newHeight = newWidth / ratio;

        if (newHeight > availableHeight) {
            newHeight = availableHeight;
            newWidth = newHeight * ratio;
        }

        const isFullscreen = fullscreen.isActive();
        $videowrapper.css({
            width: newWidth + 'px',
            height: newHeight + 'px',
            maxWidth: '100%',
            maxHeight: availableHeight + 'px',
            marginLeft: 'auto',
            marginRight: 'auto',
            display: 'flex',
            alignItems: 'center',
            justifyContent: 'center',
            borderRadius: isFullscreen ? '1rem' : '',
            marginTop: isFullscreen ? '16px' : '',
            overflow: isFullscreen ? 'hidden' : '',
        });

        if (isFullscreen) {
            $controlBar.css({
                width: newWidth + 'px',
                marginLeft: 'auto',
                marginRight: 'auto',
            });
        } else {
            $controlBar.css({
                width: '',
                marginLeft: '',
                marginRight: '',
            });
        }
    };

    $videowrapper.toggleClass('d-none d-flex');

    // Remove all annotations that are not in the enabled content types.
    annotations = annotations.filter(x =>
        contentTypes.find(y => y.name === x.type)
    );

    // Order the annotations by sequence.
    const ordered = sequence.map(x => annotations.find(y => y.id == x)).filter(x => x); // Remove null values.
    // A page the order does not name yet comes last, as the editor lists it: it counts towards completion.
    annotations = ordered.concat(annotations.filter(x => !ordered.includes(x)).sort((a, b) => a.id - b.id));
    const completedItems = safeParse(uprogress.completeditems, []);
    const storeddetails = safeParse(uprogress.completiondetails, []);
    const completiondetails = Array.isArray(storeddetails) ? storeddetails : [];
    // Order counts sequential items only; global interactions are out of the
    // navigation sequence and get order 0.
    let sequentialOrder = 0;
    annotations = annotations.map((x) => {
        x.order = isGlobalInteraction(x) ? 0 : ++sequentialOrder;
        x.prop = JSON.stringify(contentTypes.find(y => y.name === x.type));
        x.completed = completedItems.includes(x.id);
        x.earned = 0;
        x.xp = Number(x.xp);
        // A cleared or un-marked interaction keeps a tombstone ({id, deleted, timedeleted}) and has earned nothing.
        const completionitem = completiondetails.find(c => {
            const detail = safeParse(c, {}) || {};
            return detail.id == x.id && !detail.deleted;
        });
        if (completionitem) {
            let thisitem = safeParse(completionitem, {});
            // Completed without them, by view or by hand, it still saves the answers of this visit.
            x.answerslogged = thisitem.hasDetails;
            x.earned = Number(thisitem.xp); // Earned from previous attempt.
            if (thisitem.percent) {
                // IV1.4.1 introduce percent to handle when teacher updates XP afterward.
                x.earned = x.xp * thisitem.percent;
            }
            if (!Number.isFinite(x.earned)) {
                x.earned = 0;
            }
            if (x.earned % 1 !== 0) {
                x.earned = Math.round(x.earned * 100) / 100;
            }
            if (x.earned > x.xp) {
                // What if the teacher decreases the XP afterward?
                x.earned = x.xp;
            }
        } else {
            x.earned = 0;
        }
        return x;
    });

    state.annotations = annotations;

    // Update the sequence (sequential items only; globals are excluded from nav).
    state.sequence = buildNavigationSequence(annotations);

    // Filter content types that are being used.
    contentTypes = contentTypes.filter(x =>
        annotations.find(y => y.type === x.name) || x.name === 'chapter'
    );

    if (contentTypes.length == 0) {
        $('#chaptertoggle, #chapter-container-left, #chapter-container-right').remove();
        return;
    } else {
        $('#chaptertoggle, #chapter-container-left, #chapter-container-right').removeClass('d-none');
    }

    /* The #play handler is bound at the far end of init(), behind the two awaited content-type
       barriers below. The start screen is already painted by then, so until the handler exists
       a tap on Resume lands on nothing and the button lies about being usable. Keep it disabled
       until the page is wired; it is re-enabled at the end of init(). */
    const $playbutton = $startscreen.find('#play');
    $playbutton.prop('disabled', true);

    if (doptions.openchapterpanel == 1 && window.innerWidth >= 1200 && !$body.hasClass('embed-mode')) {
        $('#interactivevideo-container').addClass('chapter-open');
        $('#chaptertoggle .btn i').removeClass('bi-collection').addClass('bi-collection-fill');
    }
    const syncChapterButton = () => {
        $('#chapterbutton').attr('aria-expanded', $('#interactivevideo-container').hasClass('chapter-open') ? 'true' : 'false');
    };
    syncChapterButton();

    /**
     * Leave out the pages whose content type did not load, and say so.
     *
     * Without a renderer none of them can be drawn, so a required one must not hold the learner either. The server
     * keeps judging the progress by its own list.
     */
    const dropUnloadedPages = () => {
        if (!ctRenderer.chapter) {
            $('#chaptertoggle, #chapter-container-left, #chapter-container-right').remove();
        }
        const missing = annotations.filter(x => !ctRenderer[x.type]);
        if (missing.length === 0) {
            return;
        }
        state.unloadedIncomplete = missing.some(x => x.hascompletion == 1 && !x.completed);
        // In place: the renderers and state.annotations hold this same list.
        annotations.splice(0, annotations.length, ...annotations.filter(x => ctRenderer[x.type]));
        // The end screen's order is the length of the list, and a page after it would not hold it.
        let order = 0;
        annotations.forEach(x => {
            x.order = isGlobalInteraction(x) ? 0 : ++order;
        });
        state.sequence = buildNavigationSequence(annotations);
        addToast(M.util.get_string('pagesnotloaded', 'mod_flexbook', missing.length), {
            type: 'warning',
            autohide: false,
            closeButton: true,
        });
    };

    // Initialize the content type renderers for interactive video annotations.
    await Promise.all(
        contentTypes.map(contentType => {
            return new Promise(resolve => {
                if (!contentType.fbamdmodule) {
                    ctRenderer[contentType.name] = null;
                    resolve();
                    return;
                }
                require([contentType.fbamdmodule], function(Type) {
                    try {
                        ctRenderer[contentType.name] = new Type(annotations, contentType);
                    } catch (error) {
                        window.console.error(error);
                        ctRenderer[contentType.name] = null;
                    }
                    resolve();
                }, function(error) {
                    /* Moodle configures requirejs with waitSeconds: 0, which disables the load
                       timeout, so a module that never arrives never fails either. Without this
                       errback the promise never settles, init() stops here, and every handler
                       below this point - the start button included - is never bound. */
                    window.console.error(error);
                    ctRenderer[contentType.name] = null;
                    resolve();
                });
            });
        })
    );

    dropUnloadedPages();

    if (window.ResizeObserver) {
        const resizeObserver = new ResizeObserver(() => {
            window.requestAnimationFrame(resizeVideoWrapper);
        });
        // #wrapper does not shrink once the stage has an inline width. Watch the
        // container and the iframe viewport, which follow the activity modal.
        const stage = document.getElementById('interactivevideo-container');
        if (stage) {
            resizeObserver.observe(stage);
        }
        resizeObserver.observe(document.documentElement);
    }
    $(window).on('resize', resizeVideoWrapper);

    $(document).on('click', '#chaptertoggle .btn, #closechapter', () => {
        window.requestAnimationFrame(() => {
            setTimeout(resizeVideoWrapper, 320);
        });
    });

    // Run the init function on the content types.
    await Promise.all(
        contentTypes.map(async contentType => {
            if (!contentType.fbamdmodule || !ctRenderer[contentType.name]) {
                // A renderer whose module failed to load is already reported above.
                return;
            }
            try {
                await ctRenderer[contentType.name].init();
            } catch (error) {
                window.console.error(error);
            }
        })
    );

    // Global tooltip dismissal on click.
    $(document).on('click', `[data${bsAffix}-toggle="tooltip"]`, function() {
        hideTooltips($(this));
    });

    /**
     * Get visible annotations based on completion status and advanced settings.
     * @param {Array} annos
     * @returns {Array}
     */
    const getVisibleAnnotations = (annos) => {
        if (state.config.iseditor) {
            return annos;
        }
        return annos.filter(x => {
            const advanced = safeParse(x.advanced, {});
            if (advanced.removeaftercompletion == 1 && x.completed == true) {
                // If it's the current one, we keep it visible until the user navigates away.
                if (state.currentanno && state.currentanno.id == x.id) {
                    return true;
                }
                return false;
            }
            if (advanced.removeafteractivitycompletion == 1 && state.config.isCompleted == true) {
                if (state.currentanno && state.currentanno.id == x.id) {
                    return true;
                }
                return false;
            }
            return true;
        });
    };

    /**
     * Interactions that count toward the nav counter: visible, non-chapter, and passing per-type visibility rules.
     *
     * @param {Array} annos
     * @returns {Array}
     */
    const getNavCounterAnnotations = (annos) => {
        return getVisibleAnnotations(annos).filter(item => {
            if (item.type === 'chapter' || isGlobalInteraction(item)) {
                return false;
            }
            const renderer = ctRenderer[item.type];
            if (!renderer || typeof renderer.isVisible !== 'function') {
                return true;
            }
            return renderer.isVisible(item);
        });
    };

    /**
     * Update the interaction counter in the control bar.
     *
     * @param {Array} countableAnnos
     */
    const updateInteractionCounter = (countableAnnos) => {
        const $counter = $controlBar.find('#currentanno');
        if (!$counter.length) {
            return;
        }

        const total = countableAnnos.length;
        let current = 0;
        if (state.currentanno) {
            if (state.currentanno.id === 'endscreen') {
                current = total;
            } else {
                const index = countableAnnos.findIndex(x => String(x.id) === String(state.currentanno.id));
                current = index >= 0 ? index + 1 : 0;
            }
        }

        if (total === 0 || current === 0) {
            $counter.addClass('d-none');
            return;
        }

        $counter.removeClass('d-none');
        $controlBar.find('#thisanno').text(current);
        $controlBar.find('#totalannos').text(total);
    };

    const renderAnnotationItems = async annos => {
        annotations = annos;
        const visibleAnnos = getVisibleAnnotations(annos);
        const countableAnnos = getNavCounterAnnotations(annos);

        const uniqueAnnos = visibleAnnos.filter((x, i) => visibleAnnos.findIndex(y => y.id == x.id) == i);

        // Resolve locked state for chapter panel.
        for (const item of uniqueAnnos) {
            try {
                item.locked = await ctRenderer[item.type].islocked(item, uniqueAnnos);
            } catch (error) {
                item.locked = false;
            }
        }

        state.sequence = buildNavigationSequence(uniqueAnnos);

        // Update xpcounter in the control bar. Count gradable items only (incl.
        // global interactions with completion), matching toggleCompletion().
        const gradable = annotations.filter(x => x.hascompletion == 1);
        let totalXp = gradable.reduce((sum, x) => sum + parseFloat(x.xp || 0), 0);
        let earnedXp = gradable.reduce((sum, x) => sum + parseFloat(x.earned || 0), 0);
        if (totalXp % 1 !== 0) {
            totalXp = Math.round(totalXp * 100) / 100;
        }
        if (earnedXp % 1 !== 0) {
            earnedXp = Math.round(earnedXp * 100) / 100;
        }
        $controlBar.find('#xpearned').text(earnedXp);
        $controlBar.find('#xptotal').text(totalXp);
        if (totalXp === 0) {
            $controlBar.find('#xpcounter').hide();
        } else {
            $controlBar.find('#xpcounter').show();
        }

        updateInteractionCounter(countableAnnos);

        dispatchEvent('annotationsrendered', {annotations});
    };

    // Render the annotations on the control bar.
    renderAnnotationItems(annotations);
    state.annotations = annotations;
    // Sound effects, for the interaction plugins too.
    state.audio = effects();

    ReadingGate.init({
        iseditor: state.config.iseditor,
        // The server's answer at load, before this visit completes anything.
        completedonload: config.isCompleted,
        preventskipping: doptions.preventskipping == 1,
        describe: (id) => ({
            annotation: annotations.find(x => String(x.id) === String(id)),
            countable: getNavCounterAnnotations(annotations),
        }),
    });

    const validateAnnotationAccess = async annotation => {
        // If it's the same annotation, always allow access (used for refreshing).
        if (state.currentanno && state.currentanno.id == annotation.id) {
            return true;
        }

        // Check if there are incomplete annotations with "preventskip" enabled before this annotation.
        // Global interactions are out of the sequence, so they never gate navigation.
        const globalPreventskipping = doptions.preventskipping == 1;
        const incomplete = annotations.find(
            x =>
                !isGlobalInteraction(x) &&
                x.hascompletion == 1 &&
                x.completed == false &&
                (globalPreventskipping || safeParse(x.advanced, {}).preventskip == 1) &&
                x.order < annotation.order
        );
        if (incomplete && !state.config.iseditor) {
            addToast(
                await getString('youmustcompletethisinteractionfirst', 'mod_flexbook'),
                {
                    type: 'default',
                    emoji: '🔐'
                }
            );
            if (incomplete.id != (state.currentanno ? state.currentanno.id : null)) {
                const direction = state.direction;
                // Defer until the current navigation finishes (isTransitioning is still true).
                setTimeout(() => {
                    state.navigateToInteraction(incomplete.id, false, direction);
                }, 0);
            }
            return false;
        }

        if (state.currentanno && state.currentanno.id != 'endscreen') {
            state.currentanno = annotations.find(x => x.id == state.currentanno.id); // Update the currentanno with the latest data.
            // Check if this current annotation can be dismissed or skipped: the rule the next button's lock shows.
            const rules = {preventskipping: globalPreventskipping, iseditor: state.config.iseditor};
            if (ReadingGate.completionHolds(state.currentanno, state.direction, rules)) {
                addToast(
                    await getString(
                        'youmustcompletethisinteractionfirst',
                        'mod_flexbook'
                    ),
                    {
                        type: 'default',
                        emoji: '🔐'
                    }
                );
                return false;
            }
        }

        // UPCOMING FEATURE: Check if the annotation is accessible.
        let accessible = true;
        if (!accessible) {
            return false;
        }

        return true;
    };

    const wait = ms => new Promise(resolve => setTimeout(resolve, ms));

    const showBackgroundLoader = () => {
        $loader.stop(true, true).fadeIn(300);
    };

    const hideBackgroundLoader = () => {
        $loader.stop(true, true).fadeOut(300);
    };

    const animateOutCurrent = async(annotation, force = false, previousAnnotation = state.currentanno) => {
        const direction =
            annotation.order > (previousAnnotation ? previousAnnotation.order : 0)
                ? 'start'
                : 'end';
        const $activeMessage = $wrapper.find('#message[data-id].active');
        let current = annotations.find(x => x.id == previousAnnotation?.id);

        if ($activeMessage.length) {
            const isSame = $activeMessage.attr('data-id') == annotation.id;
            if (isSame && force) {
                // If it is the same annotation and we're forcing a refresh, just remove it and animate in the new one.
                $activeMessage.remove();
                await animateInNew(annotation, force);
                return;
            }

            dispatchEvent('interactionclose', {annotation: current});
            $activeMessage.addClass('slide-out-' + direction);

            await wait(500);
            await animateInNew(annotation, force);

            $activeMessage.removeClass('active show slide-out-start slide-out-end');
            let rerun = false;
            const advanced = safeParse(current?.advanced, {});
            if (
                current &&
                advanced.rerunbeforecompleted == 1 &&
                (current.hascompletion == 0 || current.completed == false)
            ) {
                rerun = true;
            } else if (
                current &&
                advanced.rerunaftercompleted == 1 &&
                current.hascompletion == 1 &&
                current.completed == true
            ) {
                rerun = true;
            }
            if (rerun) {
                // Remove the current annotation.
                $activeMessage.remove();
            }
        } else {
            await animateInNew(annotation, force);
        }
    };

    const animateInNew = async(annotation, force = false) => {
        const id = annotation.id;
        if (id == 'endscreen') {
            const $endscreen = $('#end-screen').removeClass('d-none').addClass('active show');
            // As a page takes it: the focus says what is shown now.
            $endscreen[0]?.focus({preventScroll: true});
            hideBackgroundLoader();
            setTimeout(() => {
                $videowrapper.removeClass('bg-white');
            }, 1000);
            return;
        }
        const $existingMessage = $wrapper.find(`#message[data-id='${id}']`);
        if ($existingMessage.length) {
            if (force) {
                $existingMessage.remove();
            } else {
                // Show it.
                $existingMessage.addClass('active show');
                $existingMessage[0].focus({preventScroll: true});
                hideBackgroundLoader();
                setTimeout(() => {
                    $videowrapper.removeClass('bg-white');
                }, 1000);
                return;
            }
        }
        showBackgroundLoader();
        const renderer = ctRenderer[annotation.type];
        try {
            await renderer.runInteraction(annotation, $wrapper);
        } catch (error) {
            // The page could not be built: it opens all the same, to say so and to leave the way on free.
            window.console.error(error);
            const pageSelector = `#message[data-id='${id}']`;
            if ($wrapper.find(pageSelector).length === 0) {
                await renderer.handleInlineDisplay(annotation, '', $wrapper.find('#annotation-canvas'));
            }
            renderer.showContentError($wrapper.find(pageSelector), () => navigateToAnnotation(id, true));
        }
        state.direction = 'next';
        const $newMessage = $wrapper.find(`#message[data-id='${id}']`);
        $newMessage.addClass('active show');
        if ($newMessage.length || !pendingNavigation) {
            hideBackgroundLoader();
        }
        setTimeout(() => {
            $videowrapper.removeClass('bg-white');
        }, 1000);
    };

    /**
     * Name the page that opens in the address.
     *
     * @param {string} aid The page's id or 'endscreen'.
     * @param {boolean} replace Whether it takes the place of the entry the browser is on, instead of a new one.
     * @returns {void}
     */
    const setAddress = (aid, replace) => {
        const url = new URL(window.location);
        if (url.searchParams.get('aid') != aid) {
            url.searchParams.set('aid', aid);
            window.history[replace ? 'replaceState' : 'pushState']({aid}, '', url);
        }
    };

    /**
     * Open a page, once the one that is opening is there.
     *
     * @param {string|number} id The page's id, 'endscreen', 'firstpage', 'previousinteraction' or 'nextinteraction'.
     * @param {boolean} force Whether to draw it again when it is there already.
     * @param {string} direction 'next' or 'prev': the way the learner is going.
     * @param {boolean} replace Whether the browser's history asked for it, which then gets no new entry.
     * @returns {Promise<void>}
     */
    // eslint-disable-next-line complexity
    const navigateToInteraction = async(id, force = false, direction = 'next', replace = false) => {
        if (!state.ready) {
            return;
        }

        if (state.isTransitioning) {
            pendingNavigation = {id, force, direction, replace};
            return;
        }

        state.isTransitioning = true;
        // For the rules below and a chapter that leads on, which read it: this one may have waited while another page reset it.
        state.direction = direction;
        try {
            // 1. Resolve special identifiers.
            let resolvedId = id;
            // The sequence does not name the end screen, which comes after its last page.
            const onendscreen = state.currentanno && state.currentanno.id == 'endscreen';
            if (id === 'endscreen') {
                resolvedId = 'endscreen';
            } else if (id === 'firstpage' || id === 0) {
                // The chapter plugin's heading over the pages before the first chapter carries the id 0.
                resolvedId = state.sequence[0];
                direction = 'next';
            } else if (id === 'previousinteraction') {
                const index = onendscreen ? state.sequence.length : state.sequence.indexOf(String(state.currentanno?.id));
                resolvedId = index > 0 ? state.sequence[index - 1] : state.sequence[0];
                direction = 'prev';
            } else if (id === 'nextinteraction') {
                const index = state.currentanno ? state.sequence.indexOf(state.currentanno.id.toString()) : -1;
                resolvedId = (!onendscreen && index < state.sequence.length - 1) ? state.sequence[index + 1] : 'endscreen';
                direction = 'next';
            }

            // 2. Normalize numeric ID.
            if (typeof resolvedId === 'string' && resolvedId.startsWith('@@ANNOID#')) {
                resolvedId = resolvedId.replace('@@ANNOID#', '');
            }

            // 3. Handle non-existent or hidden annotations with directional search.
            if (resolvedId != 'endscreen') {
                const visibleAnnos = getVisibleAnnotations(annotations);
                if (!visibleAnnos.find(x => x.id == resolvedId)) {
                    // The target is either deleted or hidden. Find the next/prev available in sequence.
                    const seqIndex = state.sequence.indexOf(String(resolvedId));
                    if (seqIndex !== -1) {
                        let foundId = null;
                        if (direction === 'next') {
                            for (let i = seqIndex; i < state.sequence.length; i++) {
                                if (visibleAnnos.find(x => x.id == state.sequence[i])) {
                                    foundId = state.sequence[i];
                                    break;
                                }
                            }
                            resolvedId = foundId || 'endscreen';
                        } else { // Prev
                            for (let i = seqIndex; i >= 0; i--) {
                                if (visibleAnnos.find(x => x.id == state.sequence[i])) {
                                    foundId = state.sequence[i];
                                    break;
                                }
                            }
                            resolvedId = foundId || state.sequence[0];
                        }
                    } else {
                        // The target is gone (deleted, removed after completion or never copied): the ordinary neighbour
                        // of the current page, or the first page when there is none. From the end screen Back leads to
                        // the last page, and a jump stays there: it may have been pressed on the page before.
                        const here = onendscreen ? state.sequence.length : state.sequence.indexOf(String(state.currentanno?.id));
                        const neighbour = direction === 'prev' ? Math.max(here - 1, 0) : here + 1;
                        resolvedId = state.sequence[neighbour] || 'endscreen';
                    }
                }
            }

            // 4. Actual navigation logic.
            if (resolvedId == 'endscreen') {
                if (state.currentanno && state.currentanno.id == 'endscreen') {
                    return;
                }

                if (!(await validateAnnotationAccess({id: 'endscreen', order: annotations.length + 1}))) {
                    return;
                }

                setAddress(resolvedId, replace);

                const previousAnnotation = state.currentanno;
                const endscreenAnno = {id: 'endscreen', order: annotations.length + 1};
                await animateOutCurrent(endscreenAnno, force, previousAnnotation);
                state.currentanno = endscreenAnno;
                await renderAnnotationItems(annotations);
                $videowrapper.addClass('bg-white');

                dispatchEvent('fb:ended');
                return;
            }

            // Hide endscreen if coming back from it.
            if (state.currentanno && state.currentanno.id == 'endscreen') {
                $('#end-screen').removeClass('active show').addClass('d-none');
            }

            if (state.currentanno && state.currentanno.id == resolvedId && !force) {
                return;
            }

            const annotation = annotations.find(x => x.id == resolvedId);
            if (!annotation) {
                return;
            }

            if (!(await validateAnnotationAccess(annotation))) {
                return;
            }

            // Now we're good to go.
            setAddress(resolvedId, replace);

            const previousAnnotation = state.currentanno;
            await animateOutCurrent(annotation, force, previousAnnotation);
            state.currentanno = annotation;
            await renderAnnotationItems(annotations);
            $videowrapper.addClass('bg-white');

            dispatchEvent('interactionrun', {annotation: annotation});
        } finally {
            state.isTransitioning = false;
            const queued = pendingNavigation;
            pendingNavigation = null;
            if (queued) {
                await navigateToInteraction(queued.id, queued.force, queued.direction, queued.replace);
            }
        }
    };

    const navigateToAnnotation = async(id, force = false) => {
        return navigateToInteraction(id, force);
    };

    state.navigateToInteraction = navigateToInteraction;
    state.navigateToAnnotation = navigateToAnnotation;

    const nextAnnotation = async() => {
        // Content left unread holds next: the press scrolls it instead (the button, the swipe and the arrow key).
        if (ReadingGate.holdsNext()) {
            ReadingGate.nudge();
            return;
        }
        state.direction = 'next';
        if (state.nextAnno) { // This can be used by subplugins to control the next annotation.
            await navigateToAnnotation(state.nextAnno.id);
            delete state.nextAnno;
            return;
        }

        if (state.currentanno) {
            if (state.currentanno.id == 'endscreen') {
                return;
            }
            const advanced = safeParse(state.currentanno.advanced, {});
            if (!advanced.jumpto || advanced.jumpto == '') {
                await navigateToInteraction('nextinteraction', false, 'next');
            } else {
                await navigateToInteraction(advanced.jumpto, false, 'next');
            }
        }
    };

    const prevAnnotation = async() => {
        state.direction = 'prev';
        if (state.prevAnno) { // This can be used by subplugins to control the previous annotation.
            await navigateToInteraction(state.prevAnno.id, false, 'prev');
            delete state.prevAnno;
            return;
        }
        if (state.currentanno) {
            if (state.currentanno.id == 'endscreen') {
                window.history.back();
                return;
            }
            const advanced = safeParse(state.currentanno.advanced, {});
            if (!advanced.backto || advanced.backto == '') {
                await navigateToInteraction('previousinteraction', false, 'prev');
            } else if (advanced.backto == 'previouslyviewed') {
                window.history.back();
            } else {
                await navigateToInteraction(advanced.backto, false, 'prev');
            }
        }
    };

    $controlBar.on('click', '#nextanno', async function() {
        await nextAnnotation();
    });

    $controlBar.on('click', '#prevanno', async function() {
        await prevAnnotation();
    });

    const closeHeaderActionsMenus = () => {
        $('.fb-header-actions-menu.show').removeClass('show fb-header-actions-menu--dropup');
        $('.fb-header-actions-toggle').attr('aria-expanded', 'false');
        $('#message.fb-header-actions-menu-open, #annotation-modal #message.fb-header-actions-menu-open')
            .removeClass('fb-header-actions-menu-open');
    };

    // Header actions dropdown (manual toggle — positioned with CSS, stays inside #message).
    $(document).on('click', '.fb-header-actions-toggle', function(e) {
        e.preventDefault();
        e.stopPropagation();
        const $btn = $(this);
        const $menu = $btn.siblings('.fb-header-actions-menu');
        const wasOpen = $menu.hasClass('show');

        closeHeaderActionsMenus();

        if (!wasOpen) {
            if ($btn.closest('#title').hasClass('bottom-header')) {
                $menu.addClass('fb-header-actions-menu--dropup');
            }
            $menu.addClass('show');
            $btn.attr('aria-expanded', 'true');
            $btn.closest('#message').addClass('fb-header-actions-menu-open');
            setTimeout(() => {
                $(document).one('click.fb-header-actions', (ev) => {
                    if (!$(ev.target).closest('.fb-header-actions-menu, .fb-header-actions-toggle').length) {
                        closeHeaderActionsMenus();
                    }
                });
            }, 0);
        }
    });

    $(document).on('click', '.fb-header-actions .fb-header-action-item', function() {
        if ($(this).data('action') !== 'refresh') {
            closeHeaderActionsMenus();
        }
    });

    // Handle the refresh button:: allowing user to refresh the content
    $wrapper.on('click', '#message [data-action="refresh"]', function(e) {
        e.preventDefault();
        e.stopImmediatePropagation();
        hideTooltips($(this));
        const id = $(this).data('id');
        $(this).find('i').addClass('fa-spin');
        const $message = $(this).closest('#message');
        setTimeout(function() {
            const annotation = annotations.find(x => x.id == id);
            const renderer = state.ctRenderer[annotation?.type];
            if (renderer?.cache) {
                delete renderer.cache[annotation.id];
            }
            if (state.currentanno?.id != id) {
                // Left meanwhile, which its listeners were told: it is drawn anew when the learner comes back.
                $message.remove();
                return;
            }
            // The listeners read the message (an H5P frame's answers), so they are told before it goes. One completed with its
            // answers goes first: a listener would save over the work the completion was given for.
            if (annotation?.completed && annotation.answerslogged !== false) {
                $message.remove();
            }
            dispatchEvent('interactionrefresh', {annotation: annotation});
            $message.remove();
            // Still the current page, or one removed after completion would lead to the next instead.
            navigateToAnnotation(id, true);
        }, 1000);
    });

    /**
     * Starts the item, or resumes it where the learner left off.
     *
     * Both the start button and the automatic resume below come through here. They are not the
     * same event: only a real tap carries the user activation the Fullscreen API demands, so an
     * automatic start must not ask for fullscreen at all rather than ask and be refused.
     *
     * @param {boolean} isgesture Whether this call comes from a real user gesture on the button.
     * @returns {Promise<void>}
     */
    const startOrResume = async(isgesture) => {
        if (annotations.length === 0) {
            addToast(await getString('nointeractionsfound', 'mod_flexbook'), {
                type: 'info',
                emoji: '📄'
            });
            return;
        }

        // Auto fullscreen on mobile, and only when a real tap is paying for it.
        if (
            isgesture &&
            (/Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(
                navigator.userAgent
            ) ||
            $body.hasClass('mobileapp') ||
            navigator.userAgent.includes('MoodleMobile'))
        ) {
            try {
                toggleFullscreen();
            } catch (error) {
                // Going fullscreen is cosmetic and must never stop the item from opening.
                window.console.warn(error);
            }
        }

        const url = new URL(window.location);
        const aid = url.searchParams.get('aid');
        // Globals are out of the sequence and never the start/resume target.
        let annotation = annotations.find(x => x.order == 1)
            || annotations.find(x => !isGlobalInteraction(x)) || annotations[0];
        if (aid && aid != 'endscreen' && aid != '0') {
            const found = annotations.find(x => x.id == aid);
            if (found && !isGlobalInteraction(found)) {
                annotation = found;
            }
        } else if (uprogress.lastviewed && uprogress.lastviewed != 'endscreen' && uprogress.lastviewed != '0') {
            // Resume from last viewed annotation if no aid in URL.
            const found = annotations.find(x => x.id == uprogress.lastviewed);
            if (found && !isGlobalInteraction(found)) {
                annotation = found;
            }
        }
        $startscreen.addClass('slide-out-start active');
        $controlBar.removeClass('no-pointer-events');
        dispatchEvent('fb:started');
        state.ready = true;
        await navigateToAnnotation(annotation.id);
    };

    // Resume and start button.
    $(document).on('click', '#play', async function(e) {
        e.preventDefault();
        await startOrResume(true);
    });

    // Restart button.
    $(document).on('click', '#restart', async function(e) {
        e.preventDefault();
        dispatchEvent('fb:restarted');
        const first = annotations.find(x => x.order == 1)
            || annotations.find(x => !isGlobalInteraction(x)) || annotations[0];
        // Asked for as the first page, since the page itself may be gone. Global interactions alone make no sequence.
        await navigateToInteraction(isGlobalInteraction(first) ? first.id : 'firstpage');
    });

    // Share button.
    $(document).on('click', '#share', async function(e) {
        e.preventDefault();
        const url = window.location.href;
        try {
            await navigator.clipboard.writeText(url);
            addToast(await getString('copiedtoclipboard', 'mod_interactivevideo'), {
                type: 'default',
                emoji: '🔗'
            });
        } catch (err) {
            addToast(await getString('linknotcopied', 'mod_flexbook'), {type: 'danger'});
        }
    });

    // The chapter plugin opens and closes the panel on this same click; the button says what came of it.
    $(document).on('click', '#chaptertoggle .btn', () => setTimeout(syncChapterButton, 0));

    // Handle browser back/forward buttons.
    window.addEventListener('popstate', async() => {
        if (!state.ready) {
            return; // Start screen hasn't been dismissed yet.
        }
        const url = new URL(window.location);
        const aid = url.searchParams.get('aid');
        if (aid) {
            // Mostly the Back button: a page that is gone leads to the one before, never forward.
            await navigateToInteraction(aid, false, 'prev', true);
        } else if (annotations.length > 0) {
            await navigateToInteraction('firstpage', false, 'prev', true);
        }
    });

    $(document).on('click', '#fullscreen', function(e) {
        e.preventDefault();
        toggleFullscreen();
    });

    // Delete progress.
    $(document).on('click', '#deleteprogress', async function(e) {
        e.preventDefault();
        const deleteProgress = () => {
            if (!state.config.completionid) {
                // Nothing was ever stored for this learner, so there is nothing to delete.
                return;
            }
            Ajax.call([{
                methodname: 'mod_flexbook_delete_progress',
                args: {
                    contextid: M.cfg.contextid,
                    recordids: state.config.completionid.toString(),
                    courseid: state.config.courseid,
                    cmid: state.config.cmid
                }
            // eslint-disable-next-line promise/always-return
            }])[0].then(() => {
                window.location.reload();
            }).catch(Notification.exception);
        };

        const [title, question, deleteStr] = await getStrings([
            {key: 'deletecompletion', component: 'mod_flexbook'},
            {key: 'deletecompletiondesc', component: 'mod_flexbook'},
            {key: 'delete', component: 'core'}
        ]);

        try {
            Notification.deleteCancelPromise(title, question, deleteStr)
                // eslint-disable-next-line promise/always-return
                .then(() => {
                    deleteProgress();
                })
                .catch(() => {
                    // Cancelled.
                });
        } catch (error) {
            Notification.saveCancel(title, question, deleteStr, deleteProgress);
        }
    });

    $(document).on('click', '[data-action="delete-completion"]', async function(e) {
        e.preventDefault();
        const id = $(this).attr('data-id');

        const deleteCompletionData = async() => {
            const annotation = annotations.find(x => x.id == id);
            ctRenderer[annotation.type].deleteProgress(annotation);
        };

        const [title, question, deleteStr] = await getStrings([
            {key: 'deletethiscompletion', component: 'mod_interactivevideo'},
            {key: 'deletethiscompletiondesc', component: 'mod_interactivevideo'},
            {key: 'delete', component: 'mod_interactivevideo'},
        ]);
        try {
            Notification.deleteCancelPromise(title, question, deleteStr)
                .then(deleteCompletionData)
                .catch(() => {
                    // Cancelled.
                });
        } catch (error) {
            Notification.saveCancel(title, question, deleteStr, deleteCompletionData);
        }
    });

    // Update UI on completion.
    $(document).on('requireuiupdate', async function(e) {
        annotations = e.originalEvent.detail.annotations;
        await renderAnnotationItems(annotations);
    });

    $(document).on('fb:refresh_interaction', async function(e) {
        const id = e.originalEvent.detail.id;
        await navigateToAnnotation(id, true);
    });

    // Implement keyboard shortcuts.
    document.addEventListener('keydown', async function(e) {
        const ignoreShortcut = shouldIgnoreKeyboardShortcut(e);
        switch (e.key) {
            case 'ArrowLeft':
                if (ignoreShortcut) {
                    return;
                }
                e.preventDefault();
                if (isRtl()) {
                    await nextAnnotation();
                } else {
                    await prevAnnotation();
                }
                break;
            case 'ArrowRight':
                if (ignoreShortcut) {
                    return;
                }
                e.preventDefault();
                if (isRtl()) {
                    await prevAnnotation();
                } else {
                    await nextAnnotation();
                }
                break;
            case 's':
            case 'S':
                if (ignoreShortcut) {
                    return;
                }
                e.preventDefault();
                $('#share').trigger('click');
                break;
            case 'f':
            case 'F':
                if (ignoreShortcut) {
                    return;
                }
                e.preventDefault();
                toggleFullscreen();
                break;
            case 'c':
            case 'C':
                if (ignoreShortcut) {
                    return;
                }
                e.preventDefault();
                $('#chaptertoggle .btn').trigger('click');
                break;
        }
    });

    // Swipe left/right to navigate between annotations (touch devices).

    // Mimics #nextanno (swipe left) and #prevanno (swipe right) clicks.
    (() => {
        // Minimum horizontal distance (px) to register as a swipe.
        const SWIPE_THRESHOLD = 50;
        // Maximum vertical drift (px) allowed — keeps accidental scroll-swipes from triggering.
        const VERTICAL_LIMIT = 75;
        // Minimum swipe speed (px/ms) — filters out slow deliberate drags on scrollable content.
        const MIN_VELOCITY = 0.3;

        let touchStartX = 0;
        let touchStartY = 0;
        let touchStartTime = 0;
        let swipeLocked = false; // True when the touch started inside a no-swipe zone.

        /**
         * Returns true if the element (or any ancestor up to $videowrapper) is a
         * surface that has its own horizontal scrolling or is an interactive embed
         * where a horizontal drag has a different meaning (PDF viewer, iframe, etc.).
         *
         * @param {EventTarget} target - The element where the touch started.
         * @returns {boolean}
         */
        const isNoSwipeTarget = target => {
            const noSwipeSelectors = [
                'iframe', // PDF viewer, embedded content.
                '[contenteditable]',
                'input',
                'textarea',
                'select',
                '.no-swipe', // Opt-out class for custom widgets.
                '.fabric-canvas', // Fabric.js annotation canvas.
                '[data-no-swipe]'
            ];
            let el = target;
            while (el && el !== $videowrapper[0]) {
                // Block swipe if the element itself scrolls horizontally.
                if (el.scrollWidth > el.clientWidth + 2) {
                    return true;
                }
                for (const sel of noSwipeSelectors) {
                    if (el.matches && el.matches(sel)) {
                        return true;
                    }
                }
                el = el.parentElement;
            }
            return false;
        };

        $videowrapper[0].addEventListener(
            'touchstart',
            function(e) {
                const touch = e.touches[0];
                touchStartX = touch.clientX;
                touchStartY = touch.clientY;
                touchStartTime = Date.now();
                swipeLocked = isNoSwipeTarget(e.target);
            },
            {passive: true}
        );

        $videowrapper[0].addEventListener(
            'touchend',
            function(e) {
                if (swipeLocked) {
                    return;
                }
                const touch = e.changedTouches[0];
                const dx = touch.clientX - touchStartX;
                const dy = touch.clientY - touchStartY;
                const dt = Date.now() - touchStartTime || 1; // Avoid division by zero.
                const velocity = Math.abs(dx) / dt;

                // Reject if predominantly vertical, too short, or too slow.
                if (Math.abs(dy) > VERTICAL_LIMIT) {
                    return;
                }
                if (Math.abs(dx) < SWIPE_THRESHOLD) {
                    return;
                }
                if (velocity < MIN_VELOCITY) {
                    return;
                }

                const swipedLeft = dx < 0;
                if (isRtl() ? !swipedLeft : swipedLeft) {
                    nextAnnotation();
                } else {
                    prevAnnotation();
                }
            },
            {passive: true}
        );
    })();


    // Every handler is bound now, so the start button can be trusted to do something.
    $playbutton.prop('disabled', false);
    $playbutton.get(0)?.focus({preventScroll: true});

    bringPlayerIntoView(config.scrollintoview);

    if (await shouldOpenOnLoad()) {
        /* Call the function rather than firing a synthetic click on the button: a
           jQuery-triggered click carries no user activation, so it reached the handler with
           every gesture-only API guaranteed to fail, and it depended on the button being
           bound and enabled at exactly the right moment. */
        await startOrResume(false);
    }
};

export default {
    /**
     * Initialize function on page loads.
     * @param {Object} config The configuration object
     */
    init: init
};
