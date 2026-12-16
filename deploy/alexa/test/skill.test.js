'use strict';

const { test, beforeEach } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const os = require('node:os');
const path = require('node:path');
const http = require('node:http');

const { createApp, rateLimit, SKILL_ID_FORMAT } = require('../server');
const { createDeployer, STALE_AFTER_MS } = require('../deploy');
const { createSkill, ago } = require('../skill');

const SKILL_ID = 'amzn1.ask.skill.11111111-2222-3333-4444-555555555555';
const OTHER_SKILL_ID = 'amzn1.ask.skill.99999999-8888-7777-6666-555555555555';
const NOW = Date.parse('2026-12-16T12:00:00Z');

let stateDir;
let triggerFile;
let statusFile;

beforeEach(() => {
    stateDir = fs.mkdtempSync(path.join(os.tmpdir(), 'alexa-test-'));
    fs.mkdirSync(path.join(stateDir, 'trigger'));
    triggerFile = path.join(stateDir, 'trigger', 'request');
    statusFile = path.join(stateDir, 'status.json');
});

const envelope = (request, applicationId = SKILL_ID) => ({
    version: '1.0',
    session: { new: true, sessionId: 'amzn1.echo-api.session.test', application: { applicationId }, user: { userId: 'amzn1.ask.account.TEST' } },
    context: { System: { application: { applicationId }, user: { userId: 'amzn1.ask.account.TEST' }, device: { deviceId: 'test', supportedInterfaces: {} } } },
    request: { requestId: 'amzn1.echo-api.request.test', timestamp: new Date().toISOString(), locale: 'en-GB', ...request },
});
const intent = (name) => ({ type: 'IntentRequest', intent: { name, confirmationStatus: 'NONE' } });
const skill = () => createSkill({ skillId: SKILL_ID, deployer: createDeployer(stateDir, () => NOW), now: () => NOW });
const say = async (request, applicationId) => (await skill().invoke(envelope(request, applicationId))).response;
const report = (state, extra = {}) => fs.writeFileSync(statusFile, JSON.stringify({ state, started_at: '2026-12-16T11:55:00Z', finished_at: null, ...extra }));

/** POST to the app over real HTTP, as nginx would. */
async function post(app, body, headers = {}, method = 'POST', url = '/alexa') {
    const server = http.createServer(app);
    await new Promise((done) => server.listen(0, '127.0.0.1', done));
    try {
        const response = await fetch(`http://127.0.0.1:${server.address().port}${url}`, {
            method,
            headers: { 'Content-Type': 'application/json', ...headers },
            body: method === 'GET' ? undefined : typeof body === 'string' ? body : JSON.stringify(body),
        });
        return { status: response.status, text: await response.text() };
    } finally {
        server.close();
    }
}

// --- What the skill says and does ---------------------------------------------------

test('"update" asks for a deploy and says so', async () => {
    const response = await say(intent('UpdateIntent'));

    assert.match(response.outputSpeech.ssml, /updating the portfolio now/);
    assert.ok(fs.existsSync(triggerFile), 'the trigger file is what starts the deploy');
    assert.notEqual(response.shouldEndSession, false);
});

test('a second "update" while one is waiting or running does not queue another', async () => {
    await say(intent('UpdateIntent'));
    const stamp = fs.readFileSync(triggerFile, 'utf8');

    const waiting = await say(intent('UpdateIntent'));
    assert.match(waiting.outputSpeech.ssml, /already running/);
    assert.equal(fs.readFileSync(triggerFile, 'utf8'), stamp);

    // The runner has picked the request up and is now working.
    fs.rmSync(triggerFile);
    report('running');
    const running = await say(intent('UpdateIntent'));
    assert.match(running.outputSpeech.ssml, /already running/);
    assert.ok(!fs.existsSync(triggerFile));
});

test('a deploy that died without reporting does not block updates for ever', async () => {
    report('running', { started_at: new Date(NOW - STALE_AFTER_MS - 1000).toISOString() });

    const response = await say(intent('UpdateIntent'));

    assert.match(response.outputSpeech.ssml, /updating the portfolio now/);
    assert.ok(fs.existsSync(triggerFile));
});

test('opening the skill only offers the choices; it never deploys by itself', async () => {
    const response = await say({ type: 'LaunchRequest' });

    assert.match(response.outputSpeech.ssml, /Say update to deploy/);
    assert.equal(response.shouldEndSession, false);
    assert.ok(!fs.existsSync(triggerFile));
});

test('help, fallback, stop and status never start a deploy', async () => {
    for (const name of ['AMAZON.HelpIntent', 'AMAZON.FallbackIntent', 'AMAZON.StopIntent', 'AMAZON.CancelIntent', 'AMAZON.NavigateHomeIntent', 'StatusIntent', 'SomethingUnknownIntent']) {
        const response = await say(intent(name));
        assert.ok(response.outputSpeech.ssml.length > 0, name);
    }
    await say({ type: 'SessionEndedRequest', reason: 'USER_INITIATED' });

    assert.ok(!fs.existsSync(triggerFile));
});

test('"status" reports how the last deploy went', async () => {
    assert.match((await say(intent('StatusIntent'))).outputSpeech.ssml, /hasn't been updated by voice yet/);

    report('running');
    assert.match((await say(intent('StatusIntent'))).outputSpeech.ssml, /started 5 minutes ago and is still running/);

    report('succeeded', { finished_at: '2026-12-16T11:58:00Z', commit_subject: 'Add file requests' });
    assert.match((await say(intent('StatusIntent'))).outputSpeech.ssml, /finished 2 minutes ago and went fine\. The latest change is: Add file requests\./);

    report('failed', { finished_at: '2026-12-16T09:00:00Z' });
    assert.match((await say(intent('StatusIntent'))).outputSpeech.ssml, /failed 3 hours ago/);

    fs.writeFileSync(statusFile, '{ not json');
    assert.match((await say(intent('StatusIntent'))).outputSpeech.ssml, /hasn't been updated by voice yet/);
});

test('a commit message cannot break or inject into the spoken reply', async () => {
    report('succeeded', { finished_at: '2026-12-16T11:59:50Z', commit_subject: `Fix <b>bold</b> & "quotes" </speak><audio src="https://evil.example/x.mp3"/>${'x'.repeat(500)}` });

    const { ssml } = (await say(intent('StatusIntent'))).outputSpeech;

    assert.ok(!ssml.includes('<audio'));
    assert.ok(!ssml.includes('</speak><'));
    assert.match(ssml, /&lt;b&gt;bold&lt;\/b&gt; &amp;/);
    assert.ok(ssml.length < 500, 'long subjects are cut short');
});

test('if the trigger cannot be written the skill says so instead of claiming success', async () => {
    fs.rmSync(path.join(stateDir, 'trigger'), { recursive: true });

    const response = await say(intent('UpdateIntent'));

    assert.match(response.outputSpeech.ssml, /couldn't start the update/);
});

test('times are spoken naturally', () => {
    const at = (seconds) => ago(new Date(NOW - seconds * 1000).toISOString(), NOW);

    assert.equal(at(5), 'just now');
    assert.equal(at(60), 'a minute ago');
    assert.equal(at(600), '10 minutes ago');
    assert.equal(at(3600), 'an hour ago');
    assert.equal(at(7200), '2 hours ago');
    assert.equal(at(86400), 'a day ago');
    assert.equal(at(86400 * 3), '3 days ago');
    assert.equal(ago('nonsense', NOW), 'a while ago');
    assert.equal(at(-30), 'just now');
});

// --- Who is allowed to call it ------------------------------------------------------

test('requests for any other skill ID are refused before a handler runs', async () => {
    await assert.rejects(() => say(intent('UpdateIntent'), OTHER_SKILL_ID), /Skill ID verification failed/i);
    assert.ok(!fs.existsSync(triggerFile));
});

test('unsigned requests are rejected by the running service', async () => {
    const app = createApp({ skillId: SKILL_ID, stateDir, log: () => {} });

    const response = await post(app, envelope(intent('UpdateIntent')));

    assert.equal(response.status, 400);
    assert.match(response.text, /verification failed/i);
    assert.ok(!fs.existsSync(triggerFile));
});

test('a made-up signature, or a certificate hosted anywhere but Amazon, is rejected', async () => {
    const app = createApp({ skillId: SKILL_ID, stateDir, log: () => {} });
    const body = envelope(intent('UpdateIntent'));
    const forged = [
        { Signature: 'AAAA', 'Signature-256': 'AAAA', SignatureCertChainUrl: 'https://evil.example/echo.api/cert.pem' },
        { 'Signature-256': 'AAAA', SignatureCertChainUrl: 'https://s3.amazonaws.com.evil.example/echo.api/cert.pem' },
        { 'Signature-256': 'AAAA', SignatureCertChainUrl: 'http://s3.amazonaws.com/echo.api/cert.pem' },
        { 'Signature-256': 'AAAA', SignatureCertChainUrl: 'https://s3.amazonaws.com/not-echo/cert.pem' },
        { 'Signature-256': 'AAAA', SignatureCertChainUrl: 'https://s3.amazonaws.com:8443/echo.api/cert.pem' },
        { 'Signature-256': 'AAAA', SignatureCertChainUrl: 'https://s3.amazonaws.com/echo.api/../evil/cert.pem' },
    ];

    for (const headers of forged) {
        const response = await post(app, body, headers);
        assert.equal(response.status, 400, headers.SignatureCertChainUrl);
    }
    assert.ok(!fs.existsSync(triggerFile));
});

test('the service refuses everything until a valid skill ID is configured', async () => {
    for (const skillId of [undefined, '', 'amzn1.ask.skill.', 'not-a-skill-id', `${SKILL_ID}x`]) {
        assert.ok(!SKILL_ID_FORMAT.test(skillId ?? ''));
        const response = await post(createApp({ skillId, stateDir, verify: false, log: () => {} }), envelope(intent('UpdateIntent')));
        assert.equal(response.status, 503);
    }
    assert.ok(!fs.existsSync(triggerFile));
});

test('only POST /alexa exists', async () => {
    const app = createApp({ skillId: SKILL_ID, stateDir, log: () => {} });

    assert.equal((await post(app, null, {}, 'GET')).status, 404);
    assert.equal((await post(app, {}, {}, 'POST', '/')).status, 404);
    assert.equal((await post(app, {}, {}, 'POST', '/alexa/../admin')).status, 404);
    assert.equal((await post(app, {}, {}, 'PUT')).status, 404);
    assert.equal((await post(app, null, {}, 'GET', '/health')).text, JSON.stringify({ ok: true, configured: true }));
});

test('with verification passed, a request travels the whole way through HTTP', async () => {
    // verify:false stands in for Amazon's signature, which cannot be produced in a test.
    const app = createApp({ skillId: SKILL_ID, stateDir, verify: false, log: () => {} });

    const ok = await post(app, envelope(intent('UpdateIntent')));
    assert.equal(ok.status, 200);
    assert.match(JSON.parse(ok.text).response.outputSpeech.ssml, /updating the portfolio now/);
    assert.ok(fs.existsSync(triggerFile));

    fs.rmSync(triggerFile);
    const wrongSkill = await post(app, envelope(intent('UpdateIntent'), OTHER_SKILL_ID));
    assert.notEqual(wrongSkill.status, 200);
    assert.ok(!fs.existsSync(triggerFile));

    assert.notEqual((await post(app, 'this is not json')).status, 200);
});

test('a flood of requests is cut off', () => {
    let time = 0;
    const limit = rateLimit(3, () => time);
    const hit = () => {
        let result = 'passed';
        limit({}, { status: (code) => ({ send: () => (result = code) }) }, () => {});
        return result;
    };

    assert.deepEqual([hit(), hit(), hit(), hit(), hit()], ['passed', 'passed', 'passed', 429, 429]);
    time = 60_000;
    assert.equal(hit(), 'passed');
});
