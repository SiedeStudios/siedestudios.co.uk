# Deploy the site by voice with Alexa

Say **"Alexa, update portfolio"** (or **"Alexa, update website"**) and the server runs `deploy/update.sh`, exactly as if you had run it over SSH. Ask **"Alexa, ask site manager for the status"** to hear how it went.

It has two parts:

- **On your server:** a small service that answers Alexa, set up by `deploy/alexa.sh`.
- **On Amazon:** a private skill, which only you can use, set up in the Alexa developer console. Nothing is published.

Custom skills always need a name to call them by, so the skill is called **site manager**. The short phrases "update portfolio" and "update website" come from two Alexa Routines that call the skill for you (step 6).

Allow about 20 minutes.

---

## Before you start

- The site is installed with `deploy/install.sh` and has an HTTPS certificate. Alexa only talks to HTTPS.
- This code is on the server. If `deploy/alexa.sh` isn't in `/var/www/siedestudios` yet, run `sudo bash /var/www/siedestudios/deploy/update.sh` first.
- Use **the same Amazon account** that your Echo Dot is registered to for the developer console. A skill in development only works on that account's devices.
- Check your Echo's language in the Alexa app: **Devices → Echo & Alexa → your Echo Dot → Language**. These steps assume **English (United Kingdom)**; pick the same language for the skill in step 1.

---

## 1. Create the skill on Amazon

1. Go to <https://developer.amazon.com/alexa/console/ask> and sign in with your Amazon account. The first time, you'll be asked to fill in a short developer profile; it's free.
2. Click **Create Skill**.
3. **Name your skill:** `Site Manager`. **Primary locale:** English (UK). Click **Next**.
4. **Type of experience:** Other. **Model:** Custom. **Hosting services:** Provision your own. Click **Next**.
5. **Template:** Start from Scratch. Click **Next**, then **Create Skill** on the review page.
6. Wait for the build to finish (a minute or so).

Now copy the **Skill ID**. It is shown on the **Endpoint** page (under **Build** in the left menu) as "Your Skill ID", and in your skills list under the skill's name (**Copy Skill ID**). It looks like `amzn1.ask.skill.12345678-abcd-1234-abcd-123456789abc`.

## 2. Install the service on your server

SSH into the server and run:

```bash
sudo bash /var/www/siedestudios/deploy/alexa.sh
```

When it asks, paste the Skill ID. Press Enter to accept the defaults for the other two questions (invocation name `site manager`, and Alexa calls the site "portfolio").

It installs everything it needs and ends by printing your endpoint, for example:

```
Endpoint for the Alexa developer console:  https://siedestudios.co.uk/alexa
```

The script is safe to run again. Run it again whenever this folder changes, or to change the Skill ID.

## 3. Paste in what the skill understands

Back in the developer console, in your skill's **Build** tab:

1. Open **Interaction Model → JSON Editor**.
2. Delete everything in the editor and paste in the contents of [`interaction-model.json`](interaction-model.json). It is also on the server at `/opt/siedestudios-alexa/interaction-model.json`; `cat` it and copy it.
3. Click **Save** (Save Model), then **Build skill**. Wait for "Build Successful".

This sets the invocation name to `site manager` and teaches the skill phrases like "update the website", "deploy", "status" and "did it work".

## 4. Point the skill at your server

1. In the left menu, click **Endpoint**.
2. Choose **HTTPS**.
3. **Default Region:** your endpoint from step 2, e.g. `https://siedestudios.co.uk/alexa`.
4. In the drop-down below it, choose **My development endpoint has a certificate from a trusted certificate authority**. Your Let's Encrypt certificate counts.
5. Click **Save Endpoints**.

## 5. Turn testing on and try it

1. Open the **Test** tab at the top.
2. Change **Skill testing is enabled in** from **Off** to **Development**.
3. In the simulator, type `ask site manager for the status`. You should hear "The portfolio hasn't been updated by voice yet."

Your Echo Dot can now use the skill too. Try **"Alexa, ask site manager for the status"**.

## 6. Add "Alexa, update portfolio" with Routines

In the **Alexa app** on your phone:

1. Tap **More → Routines**, then **+**.
2. **Enter routine name:** Update portfolio.
3. **When this happens → Voice:** type `update portfolio`.
4. **Add action → Custom** (in the UK app it may be called **Customised**): type `ask site manager to update the website`.
5. Under **From**, pick your Echo Dot, or leave it as the device you speak to. Tap **Save**.

Repeat with the phrase `update website` so both work.

Now say **"Alexa, update portfolio"**. Alexa answers "Okay, updating the portfolio now…" and the deploy starts on the server.

---

## Everything you can say

| Say | What happens |
|---|---|
| "Alexa, update portfolio" / "Alexa, update website" | Deploys (through the routines) |
| "Alexa, ask site manager to update" / "…to deploy the site" | Deploys (no routine needed) |
| "Alexa, ask site manager for the status" / "…did it work" | Tells you how the last deploy went and its latest change |
| "Alexa, open site manager" | Asks whether you want to update or hear the status |

If an update is already running, asking again does nothing and Alexa says so.

## What it can and can't do

- It only ever runs `deploy/update.sh` on the branch the server is already on. Nothing Alexa sends can change what is deployed or run anything else.
- Every request must be signed by Amazon, be less than 150 seconds old, and come from **your** Skill ID. Anything else is refused before the skill sees it.
- The skill runs as its own locked-down user, which can only write one "please deploy" file. A separate root service watches for that file and runs the deploy.
- Anyone who can talk to your Echo can start a deploy. That redeploys what's already on the branch, so the worst case is an unplanned redeploy of your own code.

## Checking on it

```bash
journalctl -fu siedestudios-alexa-deploy        # watch a voice deploy as it runs
sudo cat /var/lib/siedestudios-alexa/last-deploy.log   # the last deploy's full output
journalctl -u siedestudios-alexa -n 50          # the skill's own log
systemctl status siedestudios-alexa             # is the skill service running?
```

## If something goes wrong

- **"There was a problem with the requested skill's response."** Alexa couldn't reach the server, or got an error. Check `journalctl -u siedestudios-alexa -n 50`, and that `https://<your domain>/alexa` is the exact Endpoint URL.
- **The server log says "Skill ID verification failed".** The Skill ID on the server doesn't match. Run `sudo ALEXA_SKILL_ID=amzn1.ask.skill.… bash /var/www/siedestudios/deploy/alexa.sh`.
- **"The skill ID has not been set on the server yet"** in the log: same fix.
- **The Echo says it doesn't know that skill.** Check testing is set to **Development** (step 5), the Echo is on the same Amazon account as the developer console, and its language matches the skill's (English (UK)).
- **It works in the simulator but not on the Echo.** Usually the language. Either change the Echo to English (UK), or in the developer console add your Echo's language under the language drop-down at the top, paste the same JSON into it and build again.
- **The site is behind the Cloudflare proxy and nothing arrives.** Cloudflare's Bot Fight Mode or a WAF rule can block Amazon's requests. Allow requests to `/alexa`, or switch Bot Fight Mode off.
- **The routine says "Sorry, I don't know that".** Open the routine's action and check it reads exactly `ask site manager to update the website`.

## Removing it

```bash
sudo bash /var/www/siedestudios/deploy/alexa.sh --uninstall
```

Then delete the skill in the developer console and the two routines in the Alexa app.

## For developers

- `server.js`: the HTTP endpoint (Express + the Alexa Skills Kit SDK), localhost only.
- `skill.js`: what the skill says and does.
- `deploy.js`: writes the trigger file and reads `status.json`.
- `run-deploy.sh`: the root-owned runner that systemd starts.
- `interaction-model.json`: the voice model to paste into the console.

Run the tests with `npm ci && npm test` in this folder.
