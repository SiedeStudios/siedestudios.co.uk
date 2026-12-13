// Sends a large file to the server in pieces, so it is not bound by PHP's upload size.

const xsrf = () => decodeURIComponent(document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
const parse = (text) => {
    try {
        return JSON.parse(text);
    } catch {
        return {};
    }
};

function request(url, body, onProgress) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest();
        xhr.open('POST', url);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.setRequestHeader('X-XSRF-TOKEN', xsrf());
        if (!(body instanceof FormData)) xhr.setRequestHeader('Content-Type', 'application/json');
        if (onProgress) xhr.upload.onprogress = (e) => onProgress(e.loaded);
        xhr.onload = () => resolve({ status: xhr.status, data: parse(xhr.responseText) });
        xhr.onerror = () => reject(new Error('The connection dropped. Check your internet and try again.'));
        xhr.send(body instanceof FormData ? body : JSON.stringify(body));
    });
}

const fail = ({ status, data }) => {
    const error = new Error(
        status === 419 ? 'Your session expired. Refresh the page and try again.' : (data.message ?? `The server refused the upload (${status}).`),
    );
    error.errors = data.errors ?? {};
    return error;
};

export async function postJson(url, body) {
    const response = await request(url, body);
    if (response.status >= 200 && response.status < 300) return response.data;
    throw fail(response);
}

/** Uploads `file` piece by piece and resolves with the id the server knows it by. */
export async function uploadInChunks(file, { url, chunkBytes, onProgress = () => {} }) {
    const uploadId = crypto.randomUUID();
    let offset = 0;
    let retries = 0;

    while (offset < file.size) {
        const body = new FormData();
        body.append('upload_id', uploadId);
        body.append('offset', offset);
        body.append('chunk', file.slice(offset, offset + chunkBytes), 'chunk');

        let response;
        try {
            const start = offset;
            response = await request(url, body, (sent) => onProgress(Math.min(file.size, start + sent)));
        } catch (error) {
            if (++retries > 4) throw error;
            await new Promise((done) => setTimeout(done, 1500 * retries));
            continue;
        }

        // 409: the server already has a different amount (a piece whose reply was lost), so carry on from there.
        if (response.status !== 200 && response.status !== 409) throw fail(response);
        if (response.status === 409 && ++retries > 4) throw new Error('The upload got out of step. Please try that file again.');
        if (response.status === 200) retries = 0;

        offset = response.data.received;
        onProgress(Math.min(file.size, offset));
    }

    return uploadId;
}
