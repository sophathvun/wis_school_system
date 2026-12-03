import test from 'node:test';
import assert from 'node:assert/strict';
import {readG9CertificateResponse} from '../../resources/js/helpers/g9CertificateResponse.js';

test('shows upload and correction validation errors instead of session expiry', async () => {
    const errors = {receipt_file: ['Choose a file between 1 byte and 20 MB.'], reason: ['Enter a correction reason of at least five characters.']};
    await assert.rejects(readG9CertificateResponse(new Response(JSON.stringify({errors}), {status: 422})),
        {message: Object.values(errors).flat().join('\n')});
});

test('identifies actual expired sessions and login redirects', async () => {
    for (const status of [401, 419]) {
        await assert.rejects(readG9CertificateResponse(new Response('', {status})), /Your session expired/);
    }
    await assert.rejects(readG9CertificateResponse({status: 200, redirected: true, url: 'https://school.test/login'}), /Your session expired/);
});

test('does not label arbitrary redirects as session expiry or success', async () => {
    await assert.rejects(readG9CertificateResponse({status: 200, redirected: true, url: 'https://school.test/g9-national-exams/certificates'}), /redirected.*unexpectedly/);
});

test('explains request limits and handles non-JSON errors without leaking HTML', async () => {
    await assert.rejects(readG9CertificateResponse(new Response('<html>Too large</html>', {status: 413})), /server upload limit/);
    await assert.rejects(readG9CertificateResponse(new Response('<html>Forbidden</html>', {status: 403})), /do not have permission/);
    await assert.rejects(readG9CertificateResponse(new Response('<html>Server error</html>', {status: 500})), /could not complete/);
});

test('returns successful save and tracking responses', async () => {
    const data = {message: 'G9 certificate documents and tracking saved.'};
    assert.deepEqual(await readG9CertificateResponse(new Response(JSON.stringify(data))), data);
});
