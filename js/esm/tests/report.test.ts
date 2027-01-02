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
 * Tests for the report page: amd/src/report.js and Interactive Video's report_base.js around a stand-in for the
 * DataTables table, on a page load where Bootstrap registered no jQuery interface.
 *
 * @copyright  2026 Anderson Blaine
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {isolatePages, openPage, settle, until, type Page} from './amd_page';

const DETAIL = JSON.stringify({id: 11, xp: 1, hasDetails: true, reportView: '##today|1m|1'});
const ROW = {
    id: 4, completionid: 7, fullname: 'Ana "Souza"', picture: 'Ana', timecreated: 1, timecompleted: 1, xp: 1,
    completionpercentage: 100, completeditems: '["11"]', completiondetails: JSON.stringify([DETAIL]),
};
const PROP = {name: 'fixture', fbamdmodule: 'local_fixture/fbmain', icon: 'bi bi-star'};
const ITEM = {id: '11', type: 'fixture', title: 'Quiz', formattedtitle: 'Quiz', xp: 1, advanced: '{}', prop: JSON.stringify(PROP)};
const BODY = `
    <textarea id="doptions">{}</textarea>
    <textarea id="itemsdata">${JSON.stringify([ITEM])}</textarea>
    <textarea id="contenttypes">${JSON.stringify([PROP])}</textarea>
    <div id="reporttable"><div id="background-loading"></div>
    <table id="completiontable"><thead><tr><th id="participant">Participant</th>
        <th class="rotate" data-item="11" data-type="fixture"><a role="button" tabindex="0">Quiz</a></th>
        <th class="profilefield" id="city">City</th><th class="profilefield" id="profile_field_motto">Motto</th></tr></thead>
        <tbody><tr id="4"><td class="learner"></td><td class="data-cell" data-item="11" data-type="fixture"></td></tr>
        </tbody></table></div>`;

interface Report {
    page: Page;
    /** What the table was built with, or null when it never was. */
    options: any;
    /** Draw the table, as DataTables says it did. */
    draw: () => void;
    /** What was asked to show an interaction's report. */
    opened: jest.Mock;
}

isolatePages();
jest.setTimeout(30000);

/** The report page. */
const open = async({lost = false, broken = false} = {}): Promise<Report> => {
    const page = openPage(BODY);
    const {$} = page;
    (window as any).M.version = 503;
    const draws: (() => void)[] = [];
    const report: Report = {page, options: null, draw: () => draws.forEach((draw) => draw()), opened: jest.fn()};
    const table: any = {
        on: (name: string, callback: () => void) => {
            if (name === 'draw') {
                draws.push(callback);
            }
            return table;
        },
        one: () => table, draw: () => table, table: () => ({body: () => $('#completiontable tbody')[0]}),
        rows: () => ({data: () => ({toArray: () => [ROW]})}), row: () => ({data: () => ROW}),
    };
    page.modules['mod_interactivevideo/sound'] = {effects: () => ({})};
    page.modules['mod_interactivevideo/spreadsheet_export'] = {spreadsheetSafe: (value: unknown) => value};
    page.modules['mod_interactivevideo/report_tab_export'] = {init: jest.fn()};
    const Base = page.load('mod_flexbook/type/base').default;
    page.modules['local_fixture/fbmain'] = {default: class extends Base {
        constructor(annotations: unknown, properties: unknown) {
            super(annotations, properties);
            if (broken) {
                throw new Error('broken type');
            }
        }
        displayReportView(...args: unknown[]) {
            report.opened(...args);
        }
    }};
    page.answer(() => lost ? Promise.reject(new Error('lost')) : Promise.resolve({status: 'success', data: JSON.stringify([ROW])}));
    $.fn.dataTable = {ext: {search: [], type: {search: {}}}, render: {text: () => ({display: (value: unknown) => value})}};
    $.fn.DataTable = function(options: any) {
        report.options = options;
        const fill = (cell: string, column: any) =>
            $(cell).html(column.render((ROW as any)[column.data] ?? ROW, 'display', ROW));
        fill('td.learner', options.columns.find((column: any) => column.data === 'picture'));
        fill('td.data-cell', options.columns.find((column: any) => column.itemid));
        return table;
    };
    page.load('mod_flexbook/report').init({
        groupid: 0, itemids: [11], cmid: 3, courseid: 2, grademax: 10, completionpercentage: 0, access: {canedit: 1},
        servermode: false, interactionsort: false, iseditor: false,
    }).catch(() => null);
    await until(() => report.options !== null || loading().style.display === 'none');
    await settle(20);
    return report;
};

const press = (target: Element, key: string, type = 'keydown') =>
    target.dispatchEvent(new KeyboardEvent(type, {key, bubbles: true, cancelable: true}));

const loading = () => document.getElementById('background-loading') as HTMLElement;

describe('a report that cannot be loaded', () => {
    test('says so instead of loading for ever', async() => {
        const {page, options} = await open({lost: true});
        expect(options).toBeNull();
        expect(loading().style.display).toBe('none');
        expect(page.load('core/notification').addNotification).toHaveBeenCalledWith(
            expect.objectContaining({type: 'error', message: '[reportnotloaded, mod_interactivevideo]'}));
    });

    test('is shown without the content type that cannot start', async() => {
        const {options} = await open({broken: true});
        expect(options).not.toBeNull();
        expect(document.querySelector('td.data-cell .completion-detail')).not.toBeNull();
    });
});

test('its tooltips are Bootstrap\'s own, drawn once however often the table is', async() => {
    const {page, draw} = await open();
    const mark = document.querySelector('td.data-cell [data-bs-toggle="tooltip"]') as HTMLElement;
    draw();
    const tooltip = page.bootstrap.Tooltip.getInstance(mark);
    expect(tooltip).not.toBeNull();
    draw();
    expect(page.bootstrap.Tooltip.getInstance(mark)).toBe(tooltip);
});

test('Enter on an interaction\'s title opens its report once and does not sort', async() => {
    const {opened} = await open();
    const sorted = jest.fn();
    const header = document.querySelector('th.rotate') as HTMLElement;
    header.addEventListener('keydown', sorted);
    header.addEventListener('keypress', sorted);
    const title = header.querySelector('a') as HTMLElement;
    press(title, 'a');
    expect(sorted).toHaveBeenCalledTimes(1);
    press(title, 'Enter');
    press(title, 'Enter', 'keypress');
    await settle(20);
    expect(sorted).toHaveBeenCalledTimes(1);
    expect(opened).toHaveBeenCalledTimes(1);
    const dialog = document.getElementById('annotation-modal') as HTMLElement;
    const name = document.getElementById(dialog.getAttribute('aria-labelledby') as string);
    expect(name?.textContent?.trim()).toBe('Quiz');
    expect(dialog.contains(name)).toBe(true);
});

test('closing an interaction\'s report leaves nothing of it', async() => {
    const {page} = await open();
    (document.querySelector('th.rotate a') as HTMLElement).click();
    await settle(20);
    page.$('#annotation-modal').trigger('modal:hidden');
    expect(document.getElementById('annotation-modal')).toBeNull();
});

test('the selection box carries the learner\'s name', async() => {
    await open();
    expect(document.querySelector('td.learner input.bulk')?.getAttribute('aria-label')).toBe('Ana "Souza"');
});

test('what a learner wrote is text in the search as in the cell, and is sorted as written', async() => {
    const {options} = await open();
    const written = '<img src="x" onerror="alert(1)"> & co';
    const text = '&lt;img src=&quot;x&quot; onerror=&quot;alert(1)&quot;&gt; &amp; co';
    const row = {city: written, customfields: [{shortname: 'motto', value: written, formatted: '<p>Shown</p>'}]};
    const cell = (id: string, type: string) => options.columns.find((column: any) => column.data === id)
        .render((row as any)[id], type, row);
    const types = ['display', 'filter', 'sort'];
    expect(types.map((type) => cell('city', type))).toEqual([text, text, written]);
    expect(types.map((type) => cell('profile_field_motto', type))).toEqual(['<p>Shown</p>', text, written]);
});
