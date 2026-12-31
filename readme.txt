=== DiluxOne Users+ ===
Contributors: pablodiloreto
Tags: users, login, passwordless, two-factor, account
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Custom user fields, a front-end account area, passwordless sign-in, social login, 2FA and session control.

== Description ==

Everything about the people who use your site, in one place.

**Activating it changes nothing.** Sign-in, registration, wp-login.php, the
e-mails WordPress sends, avatars, the toolbar, session lengths, the Users list
and everybody's profile stay exactly as WordPress has them, nothing is recorded
and nothing is sent anywhere, until an administrator turns each feature on.
Only the plugin's own screens appear, in the dashboard.

* **A setup assistant**, opened from Overview whenever you want it: one
  question per step — how people sign in, who can register, the sign-in and
  account pages, the second step, the look — starting from what the site has
  or from a preset (WordPress as it is, passwordless, passwordless with Google
  and Microsoft, a members' site). Nothing is saved until you accept the list
  of what changes, and the end says what is left to do. It never opens by
  itself.
* **User fields** defined from the dashboard: type, whether it is required,
  where it shows and who can change it, and how many times. A new site asks
  for WordPress's own first and last name only; a country, a date of birth, a
  gender and a phone are suggested, one tick away.
* **An account area on the front end**: Home, Your details, Linked accounts,
  Security, Notifications and Your data, as tabs or a side menu. Sections can
  be renamed, reordered and turned off, and take the site's own words or
  another plugin's shortcode before, after or instead of what they show.
* **How people get in**: a sign-in link sent to the e-mail address they type
  (the box takes an address only), WordPress's own password form, or both;
  a registration form of the plugin's own; and control over WordPress's own
  registration and profile screens. New accounts are limited per address and
  per hour through every way of creating one, the form carries a hidden field
  that stops scripts without a captcha, and an add-on can refuse a new account
  with its own message.
* **Social login** with Google and Microsoft, a step-by-step guide for each
  console and a live test before one is turned on. DiluxOne Users+ Pro, a
  separate add-on, adds ten more providers.
* **Two-step verification**: a code by e-mail, with backup codes for when the
  inbox is out of reach, optional or required, asked after the e-mail link as
  after a password. DiluxOne Users+ Pro adds an authenticator app, asking it
  of some roles only, and not asking again on a browser that passed it.
* **Sessions**: how long they last (WordPress's own length until you choose
  one), every open session on **Reports → Open sessions** with a button to
  close them, and, once you show it, each person's own list on their
  account's Security tab.
* **Design**: the sign-in page left in your page, in a centred card or on a
  screen of its own at an address you choose; the colours from your theme,
  following it into its dark mode (the Google and Microsoft buttons turn to
  their official dark ones), or from a short palette that reads in light and
  dark, with the sizes and spacing; the person in the site's own menu, their
  account a drop-down away; or no stylesheet at all, for a site that styles
  everything itself.
* **An activity log** of its own, off until you tick what to record: who
  signed in, who was refused and what changed. It records IP addresses; see
  Privacy below.
* **Privacy**: WordPress's own export and erasure requests answer for
  everything this plugin stores and, once you turn it on, people can ask for
  their data or delete their account from the account area.

== External services ==

= Social sign-in providers =

The plugin talks to a third-party service only when an administrator has
entered that provider's credentials and turned it on, and only when somebody
uses its button — on the sign-in or registration page, or to link it from
their account — or an administrator runs its live test. With no provider on,
it makes no outbound request at all.

What is sent: the client ID and secret you registered with the provider, the
authorisation code the browser came back with and your site's redirect URL;
then the access token the provider issued, to read the person's profile. What
comes back: the person's identifier at that provider, their name and their
e-mail address.
The requests carry WordPress's usual user-agent, which names your site's
address; nothing else about your site or its visitors is sent.

* **Google** — accounts.google.com, oauth2.googleapis.com, openidconnect.googleapis.com. [Terms](https://policies.google.com/terms), [Privacy](https://policies.google.com/privacy)
* **Microsoft** — login.microsoftonline.com, graph.microsoft.com. [Terms](https://www.microsoft.com/servicesagreement), [Privacy](https://privacy.microsoft.com/privacystatement)

The settings screens link to each provider's console and docs (links, not requests).

= Gravatar =

**Gravatar** (Automattic) is WordPress's own avatar service. Activating the
plugin leaves it exactly as WordPress uses it (Settings → Discussion decides
whether avatars show at all): browsers request avatars from gravatar.com, which
receives a hash of the e-mail address and the visitor's IP. The plugin itself
makes no request to it. Turned off on **DiluxOne Users+ → Design → Profile
photo**, the plugin draws them instead and nobody's browser asks gravatar.com.
[Terms](https://automattic.com/terms/), [Privacy](https://automattic.com/privacy/)

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/` and activate it.
2. On **DiluxOne Users+ → Access**, pick (or create) the sign-in page, or
   choose the shape "A page of its own", which needs no page.
3. On **DiluxOne Users+ → Account area**, pick (or create) the account page.

Every way in the plugin adds starts off; turn each one on where it lives, on
**Access**, **Registration**, **Security** and **Social login**.

== Privacy ==

= What it stores =

In each person's profile: the answers to your fields, their public name and
picture, which social accounts are linked, whether two-step verification is
on, a hash of each browser they signed in from (so "a new device signed in"
is said once), their notification choices and, on a network, the sites an
administrator removed them from.

In its own table, `{prefix}diluxone_users_log`, once you tick what to record
on **Reports → Log settings**: one row per event with the date, the account,
the **IP address** and the browser's user-agent; for a refused sign-in, the
name typed; for a changed account, the old and new e-mail or public name.
Rows are kept 90 days unless you choose otherwise.

In a second table, `{prefix}diluxone_users_held`, only while an add-on holds a
new account before it is created: the e-mail address, which way it came in
(and the social network), what the registration form answered, the site, and
when it expires (30 minutes unless the add-on says otherwise, 30 days at most).
Each row is deleted a day after it expires.

Cookies: short-lived ones while somebody signs in, links a social account,
chooses a new password or confirms a request; while an add-on holds their new
account, one that holds a random secret for as long as the hold lasts; on a
network, one that holds the page to go back to for twenty minutes; and one for
the way in used last.

The plugin itself sends nothing anywhere: no telemetry, no licence check.

= Export and erasure =

**Tools → Export / Erase Personal Data** answer for all of the above. The
export leaves out credentials such as backup-code hashes, which the erasure
removes. Refused sign-ins that typed a name are exported, and kept on erasure
as security evidence until the log removes them; so is, on a network, the list
of sites an administrator removed somebody from, which keeps them from being
added back. Turned on (**Account area → Your data**), people can also ask for
their data, or delete their account, from the account area.

= Deleting the plugin =

Deleting the plugin leaves everything in place unless **Remove everything this
plugin wrote** was ticked first, on **Maintenance → Tools** (on a network, on
**Network Admin → DiluxOne Users+ → Overview**). The pages it created are your
content and stay either way.

== Third-party resources ==

The social buttons show each network's logo as inline SVG
(`includes/sso-icons.php`). The logos are trademarks of their owners, shown
only to identify the button that signs in with that service, as their brand
guidelines allow. Everything else is original work under GPLv2 or later; no
third-party library is bundled.

== Frequently Asked Questions ==

= Which shortcodes are there? =

`[diluxone_users_login]` and `[diluxone_users_register]` for the sign-in and
registration pages, `[diluxone_users_account]` for the account area and
`[diluxone_users_account_nav]` for its menu alone. The account's pieces work on
their own too: `[diluxone_users_fields]`, `[diluxone_users_avatar]`,
`[diluxone_users_handle]`, `[diluxone_users_accounts]`,
`[diluxone_users_sessions]` and `[diluxone_users_notifications]`. On a
network they are the main site's: placed on another site, each one draws a
button to the main site's page, which brings people back afterwards. On a
network, `[diluxone_users_join]` tells somebody signed in whom an administrator
removed from that site that they are not a member of it; it draws nothing on a
single site.

= Does it work on multisite? =

Yes, activated for the whole network: WordPress offers only **Network
Activate**. The second step, sessions, the proxy, social sign-in, the user
fields and the activity log are set once, in **Network Admin → DiluxOne
Users+**; the sign-in, registration and account pages, and how they look, on
the main site. Each site keeps its own menus, reports and maintenance.

Ticking **Network Admin → DiluxOne Users+ → Overview → Signing in across the
network** has people sign in, register and keep their account on the main
site, and sends them back to the site they came from; until then every site
keeps its own wp-login.php. Social sign-in works on the main site only. Which
sites an account belongs to is decided on **Network Admin → DiluxOne Users+ →
Membership**; the free answer is every live site, and nothing is added until
you confirm it there.

Subdirectory and subdomain networks are supported; on a subdomain network, do
not pin `COOKIE_DOMAIN` to one host in `wp-config.php`. A site on a domain of
its own is not supported in this version. The rest is in
[docs/multisite.md](https://github.com/DiluxOne/diluxone-users-wordpress/blob/main/docs/multisite.md).

= I'm locked out. How do I get back in? =

Add `define( 'DILUXONE_USERS_SAFE_MODE', true );` to `wp-config.php`. While it
is there the plugin steps aside: nothing redirects, wp-login.php signs people
in the way WordPress does on every site, nobody is asked for the second step, and
social sign-in and every add-on's door are off, so your WordPress username (or
e-mail address) and password get you in.
Every dashboard page says safe mode is on; fix the cause and remove the line.
With no sign-in page chosen, the second step is asked on wp-login.php itself.

= Does it work with page caching? =

Yes. The sign-in, registration and account pages, and any page with one of the
plugin's shortcodes, send no-cache headers and define `DONOTCACHEPAGE`.

= Is it behind a proxy or a CDN? =

Then say so on **DiluxOne Users+ → Security → Behind a proxy** (on a network,
in Network Admin): pick the
header your proxy writes and list its addresses. Until then the plugin ignores
every forwarding header, because a header nobody is writing is one a visitor
can write.

= I'm moving from Nextend Social Login. Do people keep their accounts? =

Yes. On **Maintenance → Tools**, "Move from Nextend Social Login" counts the
links Nextend kept, tries the move without changing anything, and moves them
(or `wp diluxone-users migrate nextend`), with the client IDs and secrets and
two settings if you tick them. Nothing of Nextend's is changed. A Microsoft
link becomes a working link on that person's first sign-in; until then the
plugin also asks Microsoft for `User.Read` and reads `graph.microsoft.com/v1.0/me` once.

== Screenshots ==

1. The sign-in page in the site's theme: social networks, a link by email or a password, a tab each.
2. The account area on the front end, in the site's own theme: its sections and the cards of its home.
3. Security in the account area: how you get in, two-step verification and where you are signed in.
4. The second step at sign-in: a six-digit code sent by email, or a backup code in the same box.
5. Overview: accounts, open sessions, fields in use and social providers, and what people use.
6. Access › Summary: every way into the site and the state it is in, with the “Right now” box.
7. Two-step verification: when it is asked for and with what, with Users+ Pro's choices shown off.
8. Social login: Google and Microsoft set up and active, beside the networks Users+ Pro adds.
9. User fields: the titles of the boxes, and each field with its type, where it goes and who can change it.
10. Design › Account area: the shape, the header and the menu, with a live preview.
11. Reports › Open sessions: who is signed in, from where and until when, with a button to close them.
12. The Access column WordPress's own Users list gains.
13. Maintenance › Status: each check and its state, the usage and the environment.
14. The setup assistant at “How people sign in”, with the preset “Passwordless with Google and Microsoft” chosen.

== Changelog ==


= 1.3.0 =
* Add-ons can now read a new account they are holding before they create it or turn it down: the way the person came, the address, the social network, whether it is still waiting and until when. Reading changes nothing and is documented for developers, and what the person answered on the form or shared from the social network is not handed over.

= 1.2.0 =
* New accounts are limited through every way of creating one: social sign-in now counts new accounts per address like the registration form and the e-mail link do (six an hour), and a new Registration › Limits tab caps how many new accounts the whole site, or network, takes in an hour (200 by default, 0 for no limit). Past a limit the person is told there are too many new accounts right now, people who already have an account are never stopped, and the activity log says once an hour which limit stopped them and where.
* The registration form now carries a hidden field that only scripts fill in: they get the answer of a registration that worked while no account is created and nothing is mailed, and the activity log says so once an hour. Add-ons can now refuse a new account through the form, the e-mail link or social sign-in, with their own message shown on the form or the sign-in page; people who already have an account are never asked about.
* Add-ons can now hold a new account before it is created, through the registration form, the e-mail link or social sign-in, and send the person to a page of their own for one more step; the add-on then creates it or turns it down. Resumed in the same browser, a person who came through the e-mail link or social sign-in ends signed in as with any other way in, while one who came through the registration form gets the way in by e-mail, as the form always does; resumed anywhere else, the account is created and the way in goes by e-mail. The site's limits on new accounts are asked again when it is created.

= 1.1.0 =
* User fields, Social login and Design open on a Summary of what each has set up, like Access, Security and the account area, and every Summary (and the network's Membership screen) lists, one row each, what DiluxOne Users+ Pro would add to it. Every "Learn about Users+ Pro" link goes to the same page in every language.
* Move from Nextend Social Login: on Maintenance › Tools (or with `wp diluxone-users migrate nextend`), the links Nextend kept are counted per provider, tried without changing anything and moved, so the same people sign in to the same accounts; the client IDs and secrets and the "Link accounts by email" and "Create accounts" settings come too when ticked, each provider off until its live test passes. A Microsoft link starts working on that person's first sign-in. Nothing of Nextend's is changed or deleted.
* A setup assistant: "Set up Users+" on Users+ › Overview asks how people sign in, who can register, where they sign in, whether there is an account area, the second step and the look, one question at a time, starting from what the site has or from a preset. Nothing is saved until you accept the list of what changes, and the end lists what is left to do. While nothing is set up yet, Overview invites you to it.

= 1.0.1 =
* Every screen shows what the site does: with nothing saved, each choice is drawn at the value in force (WordPress's own behaviour), no Summary row reads "Not configured", and saving a tab without changing anything changes nothing. Setting up a social provider no longer puts its button on the sign-in form until "A social account" is ticked on Access › Ways in.
* Reports › Open sessions uses the whole width of the screen, and its column headers, IP addresses and e-mail addresses are no longer cut in the middle of a word; no admin screen keeps an empty column beside it any more.

= 1.0.0 =
First public release.

It needs PHP 8.3 and WordPress 6.2 or later.

* User fields defined from the dashboard: type, whether it is required, where it shows and who can change it, with a country, a date of birth, a gender and a phone one tick away.
* An account area on the front end, with Home, Your details, Linked accounts, Security, Notifications and Your data, as tabs or a side menu.
* Ways in: a sign-in link sent by e-mail, a password, or both, on a sign-in page inside the site or on a page of its own, with the plugin's own registration form.
* Social login with Google and Microsoft, with a guide for each console and a live test, and each brand's official dark button on a dark page.
* Two-step verification by e-mail code and backup codes, optional or required.
* Sessions: how long they last, and every open session, for administrators and, once shown, for each person on their account, with a button to close them.
* Design: the sign-in page and the account area in your theme's colours, following it into its dark mode, or in a short palette that reads in light and dark, or with no stylesheet at all; and the person in the site's own menu, with their account a drop-down away.
* An activity log, off until you choose what to record; WordPress's export and erasure requests for everything the plugin stores; and multisite, one set of rules for the whole network.
