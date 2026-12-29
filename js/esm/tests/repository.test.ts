// This file is part of the customcert module for Moodle - http://moodle.org/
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
 * Tests for rearranger repository helpers.
 *
 * @copyright  2026 Mark Nelson <mdjnelson@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import * as Ajax from '@moodle/lms/core/ajax';
import {
    addElement,
    confirmDiscard,
    loadAddElementFragment,
    loadEditElementFragment,
    notifyException,
    savePositions,
    serializeForm,
} from '../src/repository';

describe('loadEditElementFragment', () => {
    it('processes the collected fragment javascript via core/fragment before returning it', async() => {
        jest.spyOn(Ajax, 'fetchOne').mockResolvedValue({
            html: '<div>Element form</div>',
            javascript: '<script>collected script markup</script>',
        });
        const processCollectedJavascript = jest.fn().mockReturnValue('processed js');
        mockAmdModule('core/fragment', {
            processCollectedJavascript,
        });

        const result = await loadEditElementFragment(42, 7, 12);

        expect(processCollectedJavascript).toHaveBeenCalledWith('<script>collected script markup</script>');
        expect(result.javascript).toBe('processed js');
        expect(result.javascript).not.toBe('<script>collected script markup</script>');
    });
});

describe('loadAddElementFragment', () => {
    it('requests the addelement fragment for the template, page and type, and processes its javascript', async() => {
        const fetchOne = jest.spyOn(Ajax, 'fetchOne').mockResolvedValue({
            html: '<div>New element form</div>',
            javascript: 'collected',
        });
        mockAmdModule('core/fragment', {
            processCollectedJavascript: jest.fn().mockReturnValue('processed js'),
        });

        const result = await loadAddElementFragment(42, 7, 3, 'text');

        expect(fetchOne).toHaveBeenCalledWith({
            methodname: 'core_get_fragment',
            args: {
                component: 'mod_customcert',
                callback: 'addelement',
                contextid: 42,
                args: [
                    {name: 'templateid', value: '7'},
                    {name: 'pageid', value: '3'},
                    {name: 'element', value: 'text'},
                ],
            },
        });
        expect(result).toEqual({html: '<div>New element form</div>', javascript: 'processed js'});
    });
});

describe('addElement', () => {
    it('creates the element through mod_customcert_add_element and returns what was persisted', async() => {
        const created = {
            id: 21,
            name: 'Heading',
            posx: 0,
            posy: 0,
            width: null,
            refpoint: 0,
            alignment: 'L',
            html: '<span>Heading</span>',
        };
        const fetchOne = jest.spyOn(Ajax, 'fetchOne').mockResolvedValue(created);

        await expect(addElement(7, 3, 'text', [{name: 'name', value: 'Heading'}])).resolves.toEqual(created);

        expect(fetchOne).toHaveBeenCalledWith({
            methodname: 'mod_customcert_add_element',
            args: {templateid: 7, pageid: 3, element: 'text', values: [{name: 'name', value: 'Heading'}]},
        });
    });
});

describe('savePositions', () => {
    const originalFetch = globalThis.fetch as typeof fetch | undefined;

    afterEach(() => {
        globalThis.fetch = originalFetch as typeof fetch;
    });

    /**
     * Replaces fetch, which jsdom does not provide.
     *
     * @param response Response returned to the save.
     * @returns The mocked fetch.
     */
    function mockFetch(response: Partial<Response>): jest.Mock {
        const mock = jest.fn().mockResolvedValue(response);
        globalThis.fetch = mock as unknown as typeof fetch;

        return mock;
    }

    it('resolves when the endpoint accepts the positions', async() => {
        const fetch = mockFetch({ok: true, redirected: false});

        await expect(savePositions(7, [{id: 11, posx: 20, posy: 30}])).resolves.toBeUndefined();
        expect(fetch).toHaveBeenCalledTimes(1);
    });

    it('rejects an error response', async() => {
        mockFetch({
            ok: false,
            redirected: false,
            status: 403,
            statusText: 'Forbidden',
            text: async() => 'No access',
        });

        await expect(savePositions(7, [])).rejects.toThrow('403 Forbidden: No access');
    });

    it('rejects a redirected response, as an expired session ends at the login page with a 200', async() => {
        mockFetch({
            ok: true,
            redirected: true,
            status: 200,
            url: 'https://example.com/login/index.php',
        });

        await expect(savePositions(7, [])).rejects.toThrow('redirected');
    });
});

describe('confirmDiscard', () => {
    it('resolves true when the user confirms discarding', async() => {
        const saveCancelPromise = jest.fn().mockResolvedValue(undefined);
        mockAmdModule('core/notification', {saveCancelPromise});

        await expect(confirmDiscard('Title', 'Question', 'Discard')).resolves.toBe(true);
        expect(saveCancelPromise).toHaveBeenCalledWith('Title', 'Question', 'Discard');
    });

    it('resolves false when the user cancels or closes the dialogue', async() => {
        mockAmdModule('core/notification', {saveCancelPromise: jest.fn().mockRejectedValue(undefined)});

        await expect(confirmDiscard('Title', 'Question', 'Discard')).resolves.toBe(false);
    });
});

describe('notifyException', () => {
    it('waits for core/notification to display the exception, so its failures are not left unhandled', async() => {
        const exception = jest.fn().mockRejectedValue(new Error('display failed'));
        mockAmdModule('core/notification', {exception});

        await expect(notifyException(new Error('save failed'))).rejects.toThrow('display failed');
        expect(exception).toHaveBeenCalledTimes(1);
    });
});

describe('serializeForm', () => {
    it('collects string name/value pairs from a form', () => {
        document.body.innerHTML = `
            <form id="editelementform">
                <input type="hidden" name="sesskey" value="abc" />
                <input type="text" name="name" value="Title" />
                <select name="refpoint">
                    <option value="0">Left</option>
                    <option value="1" selected>Center</option>
                </select>
                <input type="checkbox" name="flag" value="1" checked />
            </form>
        `;

        const form = document.getElementById('editelementform') as HTMLFormElement;
        const values = serializeForm(form);

        expect(values).toEqual(expect.arrayContaining([
            {name: 'sesskey', value: 'abc'},
            {name: 'name', value: 'Title'},
            {name: 'refpoint', value: '1'},
            {name: 'flag', value: '1'},
        ]));
    });
});
