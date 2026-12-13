=== DiluxOne Users+ ===
Contributors: pablodiloreto
Tags: users, login, passwordless, two-factor, account
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.0.0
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
  registration and profile screens.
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
  screen of its own at an address you choose, and the colours from a short
  palette that reads in light and dark (DiluxOne Users+ Pro adds the colours
  from your theme), or no stylesheet at all, for a site that styles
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

Cookies: short-lived ones while somebody signs in, links a social account,
chooses a new password or confirms a request; on a network, one that holds the
page to go back to for twenty minutes; and one for the way in used last.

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

== Changelog ==

= 1.0.0 =
Unreleased.

First public release.

* Signed out on a page of the account area, the "Sign in" button now brings you back to that page and tab once you sign in, instead of to the home page.
* A social sign-in that fails, because it was cancelled at the provider or came back with a state nobody issued here, now leaves a row in the activity log with the network and why, without the code or the state.
* Asking for a sign-in link with an address that has no account no longer creates the account: it is created when the person opens the link mailed to them, so nobody can make an account for somebody else's address.
* Social sign-in with Google and Microsoft uses PKCE, so a code stolen on its way back to your site cannot be used by anyone else. It is on after the update, also for a provider you set up before; Social › the provider › Settings › "Use PKCE" turns it off. A provider that does not support PKCE shows the box switched off and says so.
* Signing in with a social network that does not confirm the email no longer ends in an error when "Only verified addresses" is on: nothing is created or linked yet, a link is mailed to that address and the sign-in page shows it, partly hidden, with "Send it again" and "Use another address". Opening the link, in the browser you signed in from, creates the account or opens the one with that address, links the network and signs you in where you were going, on a network back on the site you started from. "Only verified addresses" is now on unless you turned it off, and its email can be rewritten on E-mail notices › Templates.
* On Linked accounts, with every network on offer already linked, the box "Networks you can link" is open and says "You already have them all linked.", instead of a closed heading with nothing to show under it.
* The phone field reads an Argentine mobile written as it is at home, with the 15 after the area code ("011 15 4123 4567" or "0221 15 412-3456"), instead of refusing it as too long, and saves it as the number that reaches it from anywhere (+54 9 11 4123 4567). A number is grouped by its area code, which can be two, three or four digits long: "221 412 3456", not "22 1412 3456".
* The phone field reads a number written with 00 in place of the + ("0054 9 11 4123 4567") as it reads one with the +: its dialling code picks the country. A Chilean number is grouped as Chile writes it: "9 6123 4567" for a mobile, "2 2123 4567" in Santiago and "32 212 3456" elsewhere.
* Reports › Activity has a fourth group, Social sign-in failures, to record refused social sign-ins without every sign-in and sign-out, as "Social sign-in refused" rows; and a refusal by the site says which rule refused it, such as an address the provider did not verify, instead of "no account found or created".
* The phone field picks the country from a number written with its dialling code: pasting or typing "+54 9 11 4123 4567" switches the country to Argentina and leaves "9 11 4123 4567" in the box, and "+56" typed with another country picked switches it to Chile.
* With Colours › the theme's, on a theme whose buttons keep a dark brand colour in dark mode, the links of the account area's home cards stay readable: the accent used as text is one that reads on the card, while buttons keep the theme's colour.
* On Access › The sign-in page, with the e-mail link as the only way in, the three choices under "If somebody forgets their password" are drawn disabled, as the section says they wait for a password, instead of looking as if they could be picked. The answer stored stays as it was.
* The social sign-in buttons open the provider in a popup and the page you were on stays where it was: once you are in, it reloads signed in or goes on to where the sign-in leads, and the second step, the required fields or an error show up on it. A browser that blocks popups makes the trip in the whole window, as before.
* In the account area's Your data, the pills of a done and a failed request keep their text readable in the dark scheme as in the light one: their green and red lean towards the text's colour.
* The phone field is one control with the height and border of the other inputs, in light, dark and on a phone. Its country is chosen from a list you can search by name or by code ("arg", "54") and use with the keyboard alone, the number is grouped as you type it as that country writes it, and a trunk prefix typed out of habit (the 0 of "011…") is left out. A number too short or too long for its country is refused, with or without JavaScript, with the reason under the field and nothing on the form saved. A number saved before with the wrong length is still shown, and saving the form again asks to put it right.
* The "Complete your details" step after a sign-in is drawn in the account area's own frame, as wide as your Details form and following the account's width setting, with its title above the line that explains it.
* On the sign-in page of its own, the link back to the site under the form is as readable as the rest of the text, in the light and the dark scheme: it takes the text's colour instead of a paler one meant for the card.
* On the sign-in page of its own, with Colours › the theme's, a theme that turns dark with the system's dark mode no longer gets dark text on a dark card: the page reads the theme's own text colour, not the plugin's light default.
* One place decides where people sign in: Access › The sign-in page. With the shape "A page of its own", the page chosen there is drawn as the page of its own at its own address, such as `/entrar/` or `/members/entrar/`, with nothing redirecting; with "No page" it is drawn at the address you type there, `/sign-in/` until you do. Design › The sign-in page no longer has an address field: it says where the page is drawn, with a link to Access. A site that had a page chosen keeps `/sign-in/` sending people to that page.
* On the sign-in page of its own, the text is in the theme's typeface, as it is on a sign-in page inside the site, instead of the system's.
* Design › The account area › "Above and below" is the room above and below the whole account area, in every layout: above the header (or the menu, without one), which no longer sits flush against the theme's, and under the taller of the side menu and the content. `--diluxone-users-body-bottom` sets the room below on its own.
* The centred card on the sign-in page stands apart from the page in light and dark: its edge has a colour of its own, kept at 3:1 or more against the page, and a soft shadow. Everything in it is centred, and the note under the e-mail form and the small print each have room of their own. A site that styled the card's edge through `--diluxone-users-border` now sets `--diluxone-users-card-edge`, and `--diluxone-users-field-gap` sets the gap between fields.
* On a theme that styles a focused button like a hovered one, the plugin's buttons no longer keep the hover colour after a click, and a button reached with the keyboard shows a ring around it.
* Account area › In the site menu says how "Sign in" looks for visitors: a link like the rest of the menu (as before), or a filled or outlined button, in the theme's own button colours or in yours, one set for the light and the dark scheme whose text has to read on it. It also says where the plugin's items sit (at the end, or set apart at the far end of the bar) and how much room comes before them and between them, from 600px up, with a preview. The person's item now tells the theme it has a sub-menu, so themes draw its arrow and drop-down, and the sign-in fields keep the page's colours when the site's light/dark switch flips or the browser fills them in.
* Dark mode can follow the site's own light and dark switch instead of the visitor's device: on Design › Your brand, "Dark mode follows" › "The site's own switch", say what the switch puts on the page (a class such as `.is-dark`, or an attribute such as `data-theme="dark"`, on `<html>` or `<body>`, and optionally the light one). With the theme's colours, the plugin's forms then turn with the switch without a reload, and the sign-in page of its own opens in the scheme the site showed last. A value that is not a class or an attribute is refused with a notice.
* On a site with a dark mode, with Colours › the theme's, the account area follows it: the theme's colours are measured again when the site turns dark or light, the area's ground "The theme's" (the default) is the page's own, and a shade chosen from the palette is mixed from the theme's colours, so it turns with them and its text stays readable.
* Activating the plugin changes nothing on the site: every feature starts off, the activity log records nothing until you choose what to record, and the plugin writes no settings, tables, cron events or rewrite rules of its own until you turn something on.
* The screens say so too: a setting you have not saved reads "Not configured" on every summary, with what WordPress does meanwhile, instead of showing the default as if somebody had chosen it. A choice that depends on another one — what becomes of wp-login.php before a sign-in page is chosen, the second step's methods while it is off, who the dashboard profile rule reaches while the profile is left alone — waits for it, and saving a tab leaves what it did not ask alone.
* Where a feature of Users+ Pro would go, the screen shows the control it would be, switched off and marked Pro, where it belongs: the box, the radio, the button, the network's card or the shape, with one link to read about it, instead of a card after the answers or a blurred picture.
* The column beside each tab's settings says less: the button that saves, how this site stands right now, and a warning only while something needs doing. What a tab is for and where the rest of the subject lives is in its first line or in the documentation, not beside every form.
* On a site that signs in with a password only, a person who creates an account from the registration form is mailed a link to choose their password, instead of a sign-in link the site refuses.
* An account made by the e-mail link or a social network, or one missing a field that became required later, is asked for the required fields it has no answer for right after signing in, on the account page, and then goes on to where it was headed. It can skip it and is asked again at the next sign-in; User fields › After sign-in turns it off.
* Design › The sign-in page has a switch to show the logo above the form or not, so a site whose own header already shows it does not show it twice. It covers signing in, registering, the second step and choosing a new password, and is on by default.
* A sign-in page of its own: choose the shape "A page of its own" and the site answers at the address of the page you chose as the sign-in page, or with no page at `/sign-in/` or an address you pick, with a full screen in your mark and colours, none of the theme's header or footer, and no page to create. Registration, the second step and a new password are drawn on it too, every sign-in link leads there, and a changed address keeps the old one sending people to the new.
* Social buttons that show only the network's logo sit in one row centred under the logo, on the card and wherever else they are drawn, instead of stacked at the left.
* On a theme whose content column has no padding of its own, such as Astra, the account page somebody signed out sees, the hub's door and the join screen keep their title, line and button off the edge, and a button drawn by the plugin is no longer underlined by a theme that underlines the links in its content.
