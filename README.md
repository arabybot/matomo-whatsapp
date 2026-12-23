# WhatsApp reports for Matomo

## Description

Matomo can already send scheduled reports and Custom Alerts to a phone as a text message. This plugin sends the same messages on **WhatsApp**, from your company's own WhatsApp Business number.

- **Scheduled reports.** The visits, actions, goals and revenue of one website, or of all of them, every day, week or month, on the phones you choose.
- **Custom Alerts.** With the CustomAlerts plugin, a message the day after traffic drops or a goal stops.
- **The phone is confirmed first**, with a code that also arrives on WhatsApp, the way Matomo does it for text messages.
- **The official WhatsApp Business API.** No phone has to stay connected and no WhatsApp Web session is used.

The plugin adds one provider, "WhatsApp (ArabyBot)", to the list Matomo already has under Mobile Messaging. Nothing else in Matomo changes.

### Before you start

You need an [ArabyBot](https://arabybot.com/?lang=en) account with your WhatsApp Business number connected to it. ArabyBot is a paid service with a trial period, and Meta charges for template messages by the receiver's country.

### Setting it up

1. In ArabyBot, open Developer tools and create a send key.
2. Create a utility template named `matomo_report` with two variables, and wait until Meta approves it. This text works:

   ```
   Matomo report: {{1}}

   {{2}}

   Sent by your Matomo.
   ```

   The first variable is the report's title and the second is its text. Meta does not accept a template that starts or ends with a variable, so keep a few words around them.
3. In Matomo, open Administration › System › Mobile Messaging, choose "WhatsApp (ArabyBot)" and fill in the key, your WhatsApp Business number, the template's name and its language. The plugin checks the key and the template at once and says what is missing.
4. Add your phone number on the same page and enter the code that arrives on WhatsApp.
5. Under Personal › Scheduled Reports (Email Reports in some versions), create a report, choose to send it via "mobile", and tick your number.

The [guide with pictures](https://arabybot.com/integrations/matomo?lang=en) explains each step.

### What leaves your server

The phone number, the title and the text of each message go to ArabyBot, which passes them to WhatsApp. The key and the template's name are sent with them. Nothing else from Matomo is sent. Matomo's phone reports hold totals of a website, never a single visitor.

### Requirements

Matomo 5 or 6 with scheduled tasks running. Each version is tested on real installations of Matomo 5.0, 5.8, 5.14 and 6.0.

### About

Made by [ArabyBot](https://arabybot.com/?lang=en), a business messaging platform from Cairo and a Meta Business Partner.

This plugin is not made or endorsed by the Matomo project or by WhatsApp. Matomo is a trademark of InnoCraft Ltd, and WhatsApp is a trademark of WhatsApp LLC.
