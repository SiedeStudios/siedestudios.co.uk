'use strict';

// Talks to the root-owned deploy runner through two files in the state directory:
//   trigger/request  written here to ask for a deploy (a systemd path unit is watching for it)
//   status.json      written by the runner, read here to report how the last deploy went
// This process never runs the deploy itself and has no way to pass it any input.

const fs = require('node:fs');
const path = require('node:path');

// A deploy that has claimed to be running for this long is assumed to have died.
const STALE_AFTER_MS = 20 * 60 * 1000;

function createDeployer(stateDir, now = () => Date.now()) {
    const triggerFile = path.join(stateDir, 'trigger', 'request');
    const statusFile = path.join(stateDir, 'status.json');

    /** The runner's last report, or null if there has never been a deploy. */
    function status() {
        try {
            const report = JSON.parse(fs.readFileSync(statusFile, 'utf8'));
            return report && typeof report === 'object' ? report : null;
        } catch {
            return null;
        }
    }

    function isBusy() {
        if (fs.existsSync(triggerFile)) return true;
        const report = status();
        return report?.state === 'running' && now() - Date.parse(report.started_at) < STALE_AFTER_MS;
    }

    /** Ask for a deploy. Returns false if one is already waiting or running. */
    function request() {
        if (isBusy()) return false;
        fs.writeFileSync(triggerFile, `${new Date(now()).toISOString()}\n`, { mode: 0o600 });
        return true;
    }

    return { status, isBusy, request };
}

module.exports = { createDeployer, STALE_AFTER_MS };
