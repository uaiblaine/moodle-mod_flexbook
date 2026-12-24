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
 * Tests for the learner's player: amd/src/view.js with the base content type (type/base.js), on a page load where
 * Bootstrap registered no jQuery interface.
 *
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {isolatePages, openPage, settle, type Page} from './amd_page';

const BODY = `
    <div id="interactivevideo-container"><div id="wrapper"><div class="toast-wrapper"></div>
        <div id="video-wrapper" class="d-none">
            <div id="background-loading" style="display: none"></div>
            <div id="start-screen"><button id="play"></button></div>
            <div id="end-screen" class="d-none" tabindex="-1"></div>
            <div id="annotation-canvas"></div>
        </div>
        <div id="controller">
            <div id="chaptertoggle"><button id="chapterbutton" class="btn"><i></i></button></div>
            <button id="prevanno"></button><button id="nextanno"></button>
            <button id="share" data-bs-toggle="tooltip" title="Share"></button>
            <button id="fullscreen" data-bs-toggle="tooltip" title="Fullscreen"><i class="bi-fullscreen"></i></button>
        </div></div></div>`;

const TYPES = [
    {name: 'fixture', fbamdmodule: 'local_fixture/fbmain', icon: 'bi bi-star'},
    {name: 'other', fbamdmodule: 'local_other/fbmain', icon: 'bi bi-star'},
    {name: 'chapter', fbamdmodule: 'ivplugin_chapter/fbmain', icon: 'bi bi-collection'},
];

/** A page of the book as the server sends it. */
const item = (id: number, more: any = {}) => ({
    id: String(id), type: 'fixture', timestamp: 0, title: `Page ${id}`, formattedtitle: `Page ${id}`, xp: 1, hascompletion: '1',
    completiontracking: 'complete', requiremintime: 0, contextid: 5, ...more, advanced: JSON.stringify({...more.advanced}),
});

isolatePages();

/** The player page with these pages in it, started. */
const start = async(items: any[], {missing = [] as string[], before = (_: Page) => {
    // Nothing to prepare.
}} = {}): Promise<Page> => {
    const page = openPage(BODY);
    const global = window as any;
    global.ResizeObserver = class {
        observe() {
            // The size does not matter here.
        }
        disconnect() {
            // Nothing was observed.
        }
    };
    Element.prototype.scrollIntoView = jest.fn();
    Element.prototype.scrollBy = jest.fn() as any;
    global.matchMedia = () => ({matches: false, addEventListener: jest.fn()});
    navigator.sendBeacon = jest.fn();
    global.M.version = 503;
    page.modules['mod_interactivevideo/sound'] = {
        effects: () => Object.fromEntries(['pop', 'point', 'undo'].map((name) => [name, {play: jest.fn()}])),
    };
    missing.forEach((id) => page.missing.add(id));
    const Base = page.load('mod_flexbook/type/base').default;
    ['local_fixture/fbmain', 'local_other/fbmain', 'ivplugin_chapter/fbmain'].forEach((id) => {
        page.modules[id] = {default: class extends Base {}};
    });
    const data = {
        doptions: {}, annotations: items, contenttypes: TYPES, progress: {id: 7, completeditems: '[]', completiondetails: '[]'},
        sequence: items.map(({id}) => id).join(','),
    };
    Object.entries(data).forEach(([id, value]) => {
        const holder = document.createElement('textarea');
        holder.id = id;
        holder.textContent = typeof value === 'string' ? value : JSON.stringify(value);
        document.body.appendChild(holder);
    });
    window.history.replaceState({}, '', '/mod/flexbook/view.php?id=3');
    before(page);
    await page.load('mod_flexbook/view').default.init({cmid: 3, flexbook: 1, courseid: 2, userid: 4, completionpercentage: 0, grademax: 10});
    document.getElementById('play')?.click();
    await wait();
    return page;
};

/** Let a page slide in: the old one takes 500 ms to leave. */
const wait = () => settle(600);

const shown = (id: number) => document.querySelector(`#message[data-id="${id}"]`) as HTMLElement;
const loading = () => (document.getElementById('background-loading') as HTMLElement).style.display !== 'none';
const next = async() => {
    document.getElementById('nextanno')?.click();
    await wait();
};
const lost = () => Promise.reject(new Error('connection lost'));

describe('on a page load without Bootstrap\'s jQuery interface', () => {
    test('a page with a minimum time opens and shows how long it asks for', async() => {
        const page = await start([item(11, {completiontracking: 'manual', requiremintime: 1})]);
        expect(shown(11).classList.contains('active')).toBe(true);
        expect(loading()).toBe(false);
        const info = shown(11).querySelector('.info') as HTMLElement;
        await settle(2100);
        expect(page.bootstrap.Tooltip.getInstance(info)).not.toBeNull();
    });

    test('a button with a tooltip still does what it does', async() => {
        await start([item(11)]);
        const writeText = jest.fn(() => Promise.resolve());
        Object.assign(navigator, {clipboard: {writeText}});
        document.getElementById('share')?.click();
        document.getElementById('fullscreen')?.click();
        await settle();
        expect(writeText).toHaveBeenCalledTimes(1);
        expect(document.getElementById('wrapper')?.classList.contains('fullscreen')).toBe(true);
    });
});

describe('a page whose content cannot be fetched', () => {
    test('says so, leaves the way on free, and shows the content on a second try', async() => {
        const page = await start([item(11), item(12)]);
        page.content(lost);
        await next();
        expect(loading()).toBe(false);
        expect(shown(12).classList.contains('active')).toBe(true);
        expect(shown(12).querySelector('[role="alert"]')?.textContent).toContain('[contentnotloaded, mod_interactivevideo]');

        page.content(() => Promise.resolve('<p>Second try</p>'));
        shown(12).querySelector<HTMLElement>('[role="alert"] button')?.click();
        await settle();
        expect(shown(12).querySelector('.modal-body')?.innerHTML).toBe('<p>Second try</p>');

        page.content(lost);
        document.getElementById('prevanno')?.click();
        await wait();
        expect(shown(11).classList.contains('active')).toBe(true);
    });

    test('says so when what fails is around the content', async() => {
        const page = await start([item(11), item(12)]);
        const {render} = page.load('core/templates');
        page.load('core/templates').render = lost;
        await next();
        expect(loading()).toBe(false);
        expect(shown(12).classList.contains('active')).toBe(true);

        page.load('core/templates').render = render;
        shown(12).querySelector<HTMLElement>('[role="alert"] button')?.click();
        await wait();
        expect(document.querySelectorAll('#message[data-id="12"]').length).toBe(1);
        expect(shown(12).querySelector('.modal-body')?.innerHTML).toBe('<p>Content</p>');
    });

    test('keeps the content when the error comes after it', async() => {
        await start([item(11)], {before: (page) => {
            page.modules['local_fixture/fbmain'].default.prototype.postContentRender = lost;
        }});
        expect(shown(11).querySelector('.modal-body')?.innerHTML).toBe('<p>Content</p>');
        expect(loading()).toBe(false);
    });
});

describe('a content type that does not load', () => {
    const PAGES = [item(11, {type: 'other'}), item(12), item(13, {advanced: {preventskip: 1}})];
    const MISSING = {missing: ['local_other/fbmain']};

    test('has its pages left out, with a notice', async() => {
        const page = await start(PAGES, MISSING);
        expect(shown(11)).toBeNull();
        expect(shown(12).classList.contains('active')).toBe(true);
        expect(page.toasts.map(({message}) => message)).toEqual([expect.stringContaining('pagesnotloaded')]);
        // The last page keeps its hold on the end screen, which comes after the pages that are left.
        await next();
        await next();
        expect(shown(13).classList.contains('active')).toBe(true);
        expect(document.getElementById('end-screen')?.classList.contains('d-none')).toBe(true);
    });

    test('does not make the rest of the book the whole of it', async() => {
        const completed = async(options: any) => {
            const page = await start(PAGES, options);
            const renderer = page.load('mod_flexbook/state').default.ctRenderer.fixture;
            for (const {id} of renderer.annotations) {
                await renderer.toggleCompletion(id, 'mark-done', 'automatic');
            }
            return page.calls.filter(({methodname}) => methodname === 'mod_flexbook_save_progress').pop().args.c;
        };
        expect(await completed(MISSING)).toBe(0);
        expect(await completed({})).toBe(1);
    });

    test('is not missed when every type loads', async() => {
        const page = await start(PAGES);
        expect(shown(11).classList.contains('active')).toBe(true);
        expect(page.toasts).toEqual([]);
        expect(document.getElementById('chaptertoggle')).not.toBeNull();
    });
});

describe('a completion the server did not save', () => {
    const NOTICE = {message: 'completionnotsaved', config: {type: 'danger'}};
    const refuse = (page: Page) => page.answer(({methodname}) =>
        methodname === 'mod_flexbook_save_progress' ? lost() : Promise.resolve({status: 'success', data: '{}'}));

    test('is told when the content type does not wait for it', async() => {
        const page = await start([item(11)]);
        const renderer = page.load('mod_flexbook/state').default.ctRenderer.fixture;
        await renderer.toggleCompletion('11', 'mark-done', 'automatic');
        expect(page.toasts.filter(({message}) => message === NOTICE.message)).toEqual([]);

        refuse(page);
        const saved = jest.fn();
        renderer.toggleCompletion('11', 'mark-done', 'automatic').then(saved, () => null);
        await settle();
        expect(saved).not.toHaveBeenCalled();
        expect(page.toasts.filter(({message}) => message === NOTICE.message)).toEqual([NOTICE]);
    });

    test('is told once by the completion button, which goes back to what it was', async() => {
        const page = await start([item(11, {completiontracking: 'manual'})]);
        refuse(page);
        const button = shown(11).querySelector('#completiontoggle') as HTMLButtonElement;
        button.click();
        await settle();
        expect(page.toasts).toEqual([NOTICE]);
        expect(button.disabled).toBe(false);
    });

    test('is asked for again before it is told, on a page completed by viewing it', async() => {
        const page = await start([item(11, {completiontracking: 'view'})], {before: refuse});
        expect(page.calls.filter(({methodname}) => methodname === 'mod_flexbook_save_progress').length).toBe(1);
        expect(page.toasts).toEqual([]);
    });

    test('is told when the learner\'s own deletion is refused', async() => {
        const page = await start([item(11)]);
        page.answer(() => Promise.reject(new Error('Not <b>yours</b>')));
        await page.load('mod_flexbook/state').default.ctRenderer.fixture.deleteProgress(item(11));
        await settle();
        expect(page.toasts).toEqual([{message: 'Not &lt;b&gt;yours&lt;/b&gt;', config: {type: 'danger'}}]);
        expect(page.calls.some(({methodname}) => methodname === 'mod_flexbook_delete_own_completion_data')).toBe(false);
    });
});
