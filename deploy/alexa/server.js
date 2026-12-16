'use strict';

// Alexa skill endpoint for "Alexa, update portfolio". Listens on localhost only;
// nginx forwards POST /alexa to it. Every request must be signed by Amazon,
// recent, and addressed to this skill's ID before a handler runs.

const express = require('express');
const { ExpressAdapter } = require('ask-sdk-express-adapter');
const { createDeployer } = require('./deploy');
const { createSkill } = require('./skill');

const SKILL_ID_FORMAT = /^amzn1\.ask\.skill\.[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/;

/** Fixed-window limit across all callers: a real Echo sends a handful of requests, a flood is someone else. */
function rateLimit(perMinute, now = () => Date.now()) {
    let windowStart = 0;
    let count = 0;

    return (req, res, next) => {
        if (now() - windowStart >= 60_000) {
            windowStart = now();
            count = 0;
        }
        if (++count > perMinute) return res.status(429).send('Too many requests');
        next();
    };
}

/**
 * `verify` exists for the tests only. It is never read from the environment, so
 * a running service always checks Amazon's signature and the request's age.
 */
function createApp({ skillId, stateDir, siteName, invocationName, verify = true, log = console.log }) {
    const app = express();
    app.disable('x-powered-by');

    app.get('/health', (req, res) => res.json({ ok: true, configured: SKILL_ID_FORMAT.test(skillId ?? '') }));

    if (!SKILL_ID_FORMAT.test(skillId ?? '')) {
        // Fail closed: without a skill ID there is no way to tell whose skill is calling.
        app.post('/alexa', (req, res) => res.status(503).send('The skill ID has not been set on the server yet.'));
    } else {
        const skill = createSkill({ skillId, deployer: createDeployer(stateDir), siteName, invocationName, log });
        app.post('/alexa', rateLimit(60), new ExpressAdapter(skill, verify, verify).getRequestHandlers());
    }

    app.use((req, res) => res.status(404).send('Not found'));

    return app;
}

module.exports = { createApp, rateLimit, SKILL_ID_FORMAT };

if (require.main === module) {
    const port = Number(process.env.PORT || 3917);
    const skillId = (process.env.ALEXA_SKILL_ID || '').trim();

    createApp({
        skillId,
        stateDir: process.env.STATE_DIR || '/var/lib/siedestudios-alexa',
        siteName: process.env.SITE_NAME || 'portfolio',
        invocationName: process.env.INVOCATION_NAME || 'site manager',
    }).listen(port, '127.0.0.1', () => {
        console.log(`Alexa skill endpoint listening on 127.0.0.1:${port}`);
        if (!SKILL_ID_FORMAT.test(skillId)) console.log('ALEXA_SKILL_ID is not set: every request is refused until it is.');
    });
}
