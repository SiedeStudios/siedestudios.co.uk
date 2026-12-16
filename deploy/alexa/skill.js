'use strict';

const Alexa = require('ask-sdk-core');

/** "2 minutes ago", for speech. */
function ago(iso, now) {
    const seconds = Math.max(0, Math.round((now - Date.parse(iso)) / 1000));
    if (!Number.isFinite(seconds)) return 'a while ago';
    if (seconds < 45) return 'just now';
    if (seconds < 90) return 'a minute ago';

    const minutes = Math.round(seconds / 60);
    if (minutes < 60) return `${minutes} minutes ago`;

    const hours = Math.round(minutes / 60);
    if (hours < 24) return hours === 1 ? 'an hour ago' : `${hours} hours ago`;

    const days = Math.round(hours / 24);
    return days === 1 ? 'a day ago' : `${days} days ago`;
}

/** A commit subject is free text, so make it safe to read out inside SSML. */
const speakable = (text) => Alexa.escapeXmlCharacters(String(text ?? '').replace(/[\u0000-\u001f]/g, ' ').slice(0, 140).trim());

function statusSpeech(report, siteName, now) {
    if (!report) return `The ${siteName} hasn't been updated by voice yet.`;

    if (report.state === 'running') return `An update started ${ago(report.started_at, now)} and is still running.`;

    const when = ago(report.finished_at ?? report.started_at, now);
    if (report.state === 'succeeded') {
        const change = report.commit_subject ? ` The latest change is: ${speakable(report.commit_subject)}.` : '';
        return `The last update finished ${when} and went fine.${change}`;
    }
    return `The last update failed ${when}. Check the deploy log on the server.`;
}

/**
 * @param {{ skillId: string, deployer: ReturnType<import('./deploy').createDeployer>, siteName?: string, invocationName?: string, now?: () => number, log?: (line: string) => void }} options
 */
function createSkill({ skillId, deployer, siteName = 'portfolio', invocationName = 'site manager', now = () => Date.now(), log = () => {} }) {
    const intent = (name) => (input) => Alexa.getRequestType(input.requestEnvelope) === 'IntentRequest' && Alexa.getIntentName(input.requestEnvelope) === name;
    const menu = 'Say update to deploy the website, or status to hear how the last update went.';

    const Launch = {
        canHandle: (input) => Alexa.getRequestType(input.requestEnvelope) === 'LaunchRequest',
        handle: (input) => input.responseBuilder.speak(menu).reprompt('Say update, or status.').getResponse(),
    };

    const Update = {
        canHandle: intent('UpdateIntent'),
        handle(input) {
            let started;
            try {
                started = deployer.request();
            } catch (error) {
                log(`update: could not write the trigger (${error.code ?? error.message})`);
                return input.responseBuilder.speak(`Sorry, I couldn't start the update. Check the Alexa service on the server.`).getResponse();
            }

            log(started ? 'update: deploy requested' : 'update: already running');
            return input.responseBuilder
                .speak(started
                    ? `Okay, updating the ${siteName} now. It usually takes a minute or two. Ask ${invocationName} for the status to hear how it went.`
                    : 'An update is already running. Ask me for the status in a minute or two.')
                .getResponse();
        },
    };

    const Status = {
        canHandle: intent('StatusIntent'),
        handle: (input) => input.responseBuilder.speak(statusSpeech(deployer.status(), siteName, now())).getResponse(),
    };

    const Help = {
        canHandle: (input) => intent('AMAZON.HelpIntent')(input) || intent('AMAZON.FallbackIntent')(input),
        handle: (input) => input.responseBuilder.speak(`I can update the ${siteName}, or tell you how the last update went. ${menu}`).reprompt('Say update, or status.').getResponse(),
    };

    const Stop = {
        canHandle: (input) => ['AMAZON.CancelIntent', 'AMAZON.StopIntent', 'AMAZON.NavigateHomeIntent'].some((name) => intent(name)(input)),
        handle: (input) => input.responseBuilder.speak('Okay.').getResponse(),
    };

    const SessionEnded = {
        canHandle: (input) => Alexa.getRequestType(input.requestEnvelope) === 'SessionEndedRequest',
        handle: (input) => input.responseBuilder.getResponse(),
    };

    return Alexa.SkillBuilders.custom()
        // Anyone can point a skill of their own at this URL, and Amazon would sign its requests too.
        // The skill ID is what makes this endpoint answer to this skill only.
        .withSkillId(skillId)
        .addRequestHandlers(Launch, Update, Status, Help, Stop, SessionEnded)
        .addErrorHandlers({
            canHandle: () => true,
            handle(input, error) {
                log(`error: ${error.message}`);
                return input.responseBuilder.speak('Sorry, something went wrong with that.').getResponse();
            },
        })
        .create();
}

module.exports = { createSkill, statusSpeech, ago };
