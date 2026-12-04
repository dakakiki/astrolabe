import { afterEach, describe, expect, it, vi } from 'vitest';

import { blobErrorData, downloadFile, fileNameOf } from '@/lib/download';
import http from '@/lib/http';

import en from '../../resources/js/i18n/locales/en.json';

import { files } from './helpers/templates';

/**
 * Files from the API saved by the browser (lib/download.js): the chart PDFs, invoices and the
 * payments CSV, fetched with the session and saved under the server's name.
 */

const adapter = http.defaults.adapter;

afterEach(() => {
    http.defaults.adapter = adapter;
    vi.restoreAllMocks();
});

/** A document whose links are kept, so the click and the name can be checked. */
function page() {
    const link = { click: vi.fn(), remove: vi.fn() };
    const appended = [];

    return {
        link,
        appended,
        doc: { createElement: vi.fn(() => link), body: { append: (element) => appended.push(element) } },
    };
}

describe('downloads', () => {
    it('take the name from Content-Disposition, or the fallback', () => {
        expect(fileNameOf({ 'content-disposition': 'attachment; filename="ana-natal-chart.pdf"' }, 'x.pdf')).toBe(
            'ana-natal-chart.pdf',
        );
        expect(fileNameOf({ 'content-disposition': 'attachment; filename=payments.csv' }, 'x')).toBe('payments.csv');
        expect(fileNameOf({}, 'chart.pdf')).toBe('chart.pdf');
        expect(fileNameOf(undefined, 'chart.pdf')).toBe('chart.pdf');
    });

    it('fetch the file with its parameters and save it under the server’s name', async () => {
        const sent = [];
        http.defaults.adapter = async (config) => {
            sent.push({ url: config.url, params: config.params, responseType: config.responseType });

            return {
                data: new Blob(['%PDF-1.7'], { type: 'application/pdf' }),
                status: 200,
                statusText: 'OK',
                headers: { 'content-disposition': 'attachment; filename="ana-transits-2026-12-04.pdf"' },
                config,
                request: {},
            };
        };
        vi.spyOn(URL, 'createObjectURL').mockReturnValue('blob:pdf');
        const revoke = vi.spyOn(URL, 'revokeObjectURL').mockImplementation(() => {});
        const { link, appended, doc } = page();

        const params = { at: '2026-12-04T12:00', timezone: 'Europe/Belgrade' };
        await expect(
            downloadFile(http, '/clients/5/transits/pdf', { params, fallback: 'chart.pdf' }, doc),
        ).resolves.toBe('ana-transits-2026-12-04.pdf');

        expect(sent).toEqual([{ url: '/clients/5/transits/pdf', params, responseType: 'blob' }]);
        expect(link).toMatchObject({ href: 'blob:pdf', download: 'ana-transits-2026-12-04.pdf' });
        expect(link.click).toHaveBeenCalled();
        expect(link.remove).toHaveBeenCalled();
        expect(appended).toEqual([link]);
        expect(revoke).toHaveBeenCalledWith('blob:pdf');
    });

    it('read the JSON of a refusal out of its Blob, and leave anything else as it came', async () => {
        const body = { message: 'The birth data is not complete.', missing: ['birth_time'] };

        await expect(blobErrorData(new Blob([JSON.stringify(body)], { type: 'application/json' }))).resolves.toEqual(
            body,
        );

        const pdf = new Blob(['%PDF-1.7'], { type: 'application/pdf' });
        await expect(blobErrorData(pdf)).resolves.toBe(pdf);
        const broken = new Blob(['{not json'], { type: 'application/json' });
        await expect(blobErrorData(broken)).resolves.toBe(broken);
        await expect(blobErrorData({ message: 'already parsed' })).resolves.toEqual({ message: 'already parsed' });
    });
});

describe('the chart PDF button', () => {
    const source = (name) => files.find((file) => file.name === name).source;

    it('sits on the natal chart, transits and synastry, sending what the card shows', () => {
        expect(source('resources/js/pages/clients/ClientPage.vue')).toContain(
            ':pdf="`/clients/${client.id}/chart/pdf`"',
        );
        expect(source('resources/js/pages/related/RelatedPersonPage.vue')).toContain(
            ':pdf="`/related-people/${person.id}/chart/pdf`"',
        );

        const natal = source('resources/js/components/NatalChart.vue');
        expect(natal).toContain('{ house_system: houses.value.requested_system }');
        expect(natal).toContain('<ChartPdfButton v-if="pdf"');

        // Transits for the moment shown, also when the card shows "now".
        const transits = source('resources/js/components/TransitsPanel.vue');
        expect(transits).toContain('({ at: shownMoment.value, timezone: zone.value })');
        expect(transits).toContain(':endpoint="`${endpoint}/pdf`"');

        // The synastry of the person shown, in the open view.
        const synastry = source('resources/js/components/SynastryPanel.vue');
        expect(synastry).toContain('({ ...synastryQuery(ready.value.other), view: props.view })');
        expect(synastry).toContain(':kind="view"');
    });

    it('has a tooltip for each kind of PDF and for the lock', () => {
        for (const kind of ['natal', 'transits', 'synastry', 'composite', 'locked']) {
            expect(en.tips.chartPdf[kind], kind).toBeTruthy();
        }
        expect(en.chartPdf.download).toBe('PDF');
        expect(en.subscription.locks.chartPdf).toBe('Chart PDFs come with the Professional plan.');
    });
});
