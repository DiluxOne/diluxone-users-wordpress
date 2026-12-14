# Roadmap

What comes after 1.0.0, and what the plugin will not do. Each version gets its plan before its code.

## 1.0.1: the screens say what the site does

- **Out of the box the site is WordPress, and every screen shows it.** Every default is WordPress's own behaviour, and every control shows, chosen, what the site does now: no radio group with nothing chosen, no Summary row that says "Not configured" beside a tab that shows a value ([#286](https://github.com/DiluxOne/diluxone-users-wordpress/issues/286)).
- **The social buttons start off.** Setting up a provider no longer puts its button on the sign-in page by itself ([#284](https://github.com/DiluxOne/diluxone-users-wordpress/issues/284)).
- **The Open sessions report takes the whole width.** No empty band beside the table, and no header broken inside a word ([#288](https://github.com/DiluxOne/diluxone-users-wordpress/issues/288)).

## 1.1.0: set it up in one go

- **A setup assistant.** Full screen, one question per step, with presets ("WordPress as it is", "Passwordless", "Passwordless with Google and Microsoft"…) to start from. Nothing is saved until its review is accepted, it can run again from the site's current settings, and it ends with what is left to do ([#287](https://github.com/DiluxOne/diluxone-users-wordpress/issues/287)).
- **Moving from Nextend Social Login in one step**, keeping every social link ([#269](https://github.com/DiluxOne/diluxone-users-wordpress/issues/269)).

## 2.0.0: spam checks on registration

- **A cap on new accounts, a honeypot, and a seam before a new account is created**, on the registration form and on social sign-up ([#267](https://github.com/DiluxOne/diluxone-users-wordpress/issues/267)). The invisible challenge, allowed domains and approval belong to Users+ Pro.

## The add-on

**DiluxOne Users+ Pro** is a separate, paid add-on, not on wordpress.org. It requires this plugin and adds to it through the hooks in [`extending.md`](extending.md); no Pro code ships here, and what Pro shows inside this plugin's screens is described there, under "Users+ Pro on these screens".

## Will not do

- **Deprovisioning** (deleting or anonymising a WordPress user when the account is deleted at the provider: SCIM, RISC/SSF). The plugin does what the market does: the account stays in WordPress and cannot sign in once the provider refuses it. A site that needs more builds it on the plugin's hooks; diluxone.com does it in its own site plugin.
