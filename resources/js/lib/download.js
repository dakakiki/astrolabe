/**
 * Files the API sends to be saved — a chart PDF, an invoice, the payments as CSV. They are
 * fetched with the session like any other request (the API is not open to a plain link) and
 * handed to the browser as a download under the server's name. Covered by Vitest.
 */

/** The name in a download's Content-Disposition, or `fallback`. */
export function fileNameOf(headers, fallback) {
    const disposition = headers?.['content-disposition'] ?? '';

    return /filename="?([^";]+)"?/.exec(disposition)?.[1] ?? fallback;
}

/** Saves `blob` as `name` through a link that is clicked and removed again. */
export function saveBlob(blob, name, doc = globalThis.document) {
    const url = URL.createObjectURL(blob);
    const link = Object.assign(doc.createElement('a'), { href: url, download: name });

    doc.body.append(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
}

/** GETs `url` as a file and saves it; resolves with the name it was saved under. */
export async function downloadFile(client, url, { params, fallback = 'download' } = {}, doc = globalThis.document) {
    const response = await client.get(url, { params, responseType: 'blob' });
    const name = fileNameOf(response.headers, fallback);
    saveBlob(response.data, name, doc);

    return name;
}

/**
 * A refusal answered to a file request — the plan's 403, a 422, a 503 — arrives as a Blob of
 * JSON. Returns the parsed object, so the code and the message read as for any other request;
 * anything else is returned as it came.
 */
export async function blobErrorData(data) {
    if (typeof Blob === 'undefined' || !(data instanceof Blob) || !/json/i.test(data.type)) return data;

    try {
        return JSON.parse(await data.text());
    } catch {
        return data;
    }
}
