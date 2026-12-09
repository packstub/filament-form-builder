# Changelog

All notable changes to `packstub/filament-form-builder` are documented here.

## 1.6.0 — 2026-12-09

A security release. Please update: every version up to 1.5.0 is affected, most of all in a panel with tenancy, where the people who build forms are your customers. Thanks to @gek1980 for the report.

**Upgrading:** with `tenancy.enabled`, a field's extra validation rules may only check the value itself; rules such as `exists` and `unique` are skipped, in forms saved earlier too. Set `validation.allowed_rules` to `true` to allow every rule again.

**Upgrading:** with `tenancy.enabled`, forms no longer send a confirmation to the visitor; set `notifications.autoresponder` to `true` to keep it. Every form now sends one confirmation per address an hour and 500 a day (`notifications.autoresponder_per_address`, `autoresponder_per_form`).

**Upgrading:** run `php artisan vendor:publish --tag=packstub-form-builder-migrations` and `php artisan migrate` (a receipts table for forms that don't store submissions). Uploads of such forms from before the update have no receipt: if a sink still points at them, set `uploads.orphan_days` to `0` until you have copied them.

- Security: a form editor could add `exists` or `unique` rules, so a visitor could use a public form to check what any table held, across workspaces; with tenancy, extra rules are now limited to rules on the value itself (`validation.allowed_rules`)
- Security: a visitor's Rich text answer could keep an event handler, a `javascript:` link or a style, which ran when staff opened the submission in the panel; answers are now cleaned by an HTML sanitizer when stored and again when shown, so answers stored earlier are safe too
- Security: the confirmation to the visitor could be used to send spam or phishing from your mailer to any address; it is now limited per address and per form, keeps links out of the subject, and is off with tenancy
- Security: a form's brand colour could carry CSS that covered the page; only a hex colour is accepted and printed now
- Security: an imported form could give a consent field a `javascript:` link, and a text area's rows could add HTML to the script embed; links must now be web or mail addresses and rows a number
- Security: a visitor's answer could put HTML in the panel notification and live links or formatting in Discord and Teams messages; both now show it as typed
- Security: the JSON definition of a password-protected form gave out its fields and a token without the password; it now needs the key from the unlock route (`?_fb_key=`)
- Security: the import action could read a form definition from any path on the default disk; it now takes only the uploaded file
- Security: a field label starting with `=` became a formula in the Excel export's header row; it stays text now
- Security: with private networks off, webhooks now also refuse NAT64, site-local, IPv4-compatible and multicast addresses, ports other than 80 and 443 (`webhooks.ports`), and never go through a proxy, which would skip the address check
- Fixed: when the mailer failed, a form that doesn't store submissions lost the submission before the sinks got it; sinks now run first, and a failing email, notification, webhook or chat message is reported without stopping the rest
- Fixed: on a form that doesn't store submissions, maximum submissions, one per person and a share link's maximum were never reached; such a form now keeps a receipt (no answers) of each submission, which the limits count
- Fixed: `form-builder:prune` deleted the uploads of a form that doesn't store submissions although a sink still pointed at them; files a receipt lists are now kept
- Fixed: a consent box or checkbox could start ticked from the page URL (`?terms=1`) or an imported default, which is not valid consent; checkboxes, toggles and consent fields now always start unticked
- Security: with a database per tenant and an uploads disk the tenants share, two tenants' forms with the same id shared a directory, so deleting a form or `form-builder:prune` could delete the other tenant's files; each tenant's uploads now go under `tenants/{tenant key}` (`uploads.per_tenant`)
- Fixed: deleting a form left its uploaded files on the disk; they now go with the form, and `form-builder:prune` removes the directories of forms deleted some other way
- Fixed: the rate limit was shared by every form, so wrong passwords on one form blocked a visitor from all of them; it now counts per form, apart for submits and passwords
- Fixed: a signed link to a private form stopped working after one wrong password
- Fixed: a revoked or expired share link still showed the success message when its URL carried one; it answers 403 now
- Fixed: a slug such as `contact_us` passed the editor's check and then failed as `contact-us` with a server error, and so did a new form named like an existing one; the editor now checks the slug as saved, and a slug made from the name gets a free suffix
- Fixed: `FormBuilder::find('123')` took an all-digit slug as an id; a slug now wins
- Fixed: on the `sync` queue, a failing webhook was retried inside the visitor's request, up to three times its timeout; it is tried once there, and can be retried from the panel
- Fixed: `formats.date` was ignored; dates now show in it and are stored as `Y-m-d` whatever format they were posted in
- Fixed: a file field's own size limit could be higher than `uploads.max_kb`; it can only lower it now
- Fixed: a dropdown, radio or checkbox list without choices (an empty list, a source that is gone) accepted any value; it accepts none now
- Fixed: an extra rule with an invalid pattern gave a server error on the form's page; the editor now refuses it
- Fixed: on Filament 5.12, creating a new form gave a server error

## 1.5.0 — 2026-11-24

A security release. Please update: most of these fixes matter in a panel with tenancy, where the people who build forms are your customers.

**Upgrading:** with `tenancy.enabled`, a form's custom CSS and JavaScript are off by default; set `frontend.custom_css` or `frontend.custom_js` to `true` to keep them.

**Upgrading:** with `tenancy.enabled`, webhooks and chat channels reach public addresses only; set `webhooks.private_networks` to `true` to allow private ones.

**Upgrading:** a form's token is now valid for `spam.token_ttl` minutes (now 1440 by default): a page open longer asks the visitor to reload it. If you published the config, raise `token_ttl` from 120.

**Upgrading:** with `tenancy.enabled`, a form's own sender address is ignored and its emails come from `notifications.from_email`; set `notifications.custom_from` to `true` to keep it.

- Security: in a panel with tenancy, **Notify in the panel** offered the users of every workspace, and a picked user got the submission's summary from another workspace; it now offers and notifies the workspace's members only (`tenancy.members` names the relationship)
- Security: a form's custom CSS could close its `<style>` element and run a script on the page; both renderers now neutralise `</` in it (a `<` such as `@media (width < 600px)` stays as written)
- Security: a file field accepted any stored path, so a submission could name another file on the uploads disk; it now takes the form's own uploads only
- Security: a condition value or a redirect URL could run a script on the form's page, and visitor values became HTML in the emails; all three are escaped or checked now
- Security: a webhook could reach private addresses (cloud metadata, localhost) and follow redirects; it now connects to the checked public address and follows none
- Security: with tenancy, a choice source on a public page ran outside any workspace and could list every workspace's rows; it now runs inside the form's workspace
- Security: with tenancy, a form could send its emails as any address on your mailer; the sender address is now yours (`notifications.custom_from`)
- Security: importing a form's JSON skipped the editor's checks; users, addresses, URLs and code it would refuse are now dropped
- Security: the endpoint that checks one step of a multi-step form stored uploaded files and ignored private forms and passwords; it now stores nothing, answers only visitors the form would take a submission from, and is rate limited (`submissions.validate_throttle`)
- Security: the Livewire form's password and submit weren't rate limited; they now use the same limit setting as the HTTP routes (`submissions.throttle`), counted separately
- Security: a form's token never expired, so it kept a private form open, and two posts racing with one token could both be stored; tokens now expire and are claimed before the insert
- Security: a value starting with `=` became a live formula in the Excel and CSV exports; exports now keep it as text
- Security: file download links from the panel never expired; they now last a day (`uploads.link_minutes`)
- Security: reCAPTCHA must answer for the form's own action, and with `spam.allowed_origins` set a captcha solved on another site is refused
- Custom CSS and JavaScript can be turned off for every form (`frontend.custom_css`, `frontend.custom_js`)
- Fixed: two submissions arriving together could both take a form's or a share link's last place
- Fixed: a single file posted without `[]` in the field name gave a server error
- Fixed: a second form whose name gives no slug ("!!!") gave a server error
- Fixed: files uploaded to a form that doesn't store submissions stayed on the disk; `form-builder:prune` now deletes uploads no submission holds after `uploads.orphan_days`
- Fixed: with panels of different tenant models, the plugin took the first panel's instead of the current one's
- Fixed: choices from your data were kept after a failed queued job
- Fixed: links to a form's submissions in emails, panel notifications and chat messages were left out in a panel with tenancy
- Fixed: on Filament 5.12, the Livewire form's stylesheet missed the loading placeholder Filament now shows while a field loads
- `composer.json`'s homepage points at the package's page on packstub.dev

## 1.4.0 — 2026-10-02

- With `packstub/filament-rating` installed, Rating fields get a star input, a star column with the average and the distribution, and a stars filter (#14)
- Radio buttons and checkbox lists can lay out their choices in up to four columns
- Docs: a shorter Features list, and screenshots of the star input and the star column

## 1.3.0 — 2026-10-01

**Upgrading:** run `php artisan vendor:publish --tag=packstub-form-builder-migrations` and `php artisan migrate`. Share links answer at `/f/{token}`: exclude `f` from a catch-all route, or change `routes.share_prefix`. A private form now takes submissions only from a page the server rendered; a headless client sends back `protection.token` from the definition endpoint.

- Choices from your own data, registered with `FormBuilder::choices()` (#5)
- An Address field (#6)
- A message per submission to Slack, Discord or Microsoft Teams (#7)
- Your logo and brand colour on the emails (#8)
- Share links for private forms, with a label, an expiry and a submission cap (#9)
- A submissions-per-day chart, form owners with a My forms filter, and `FormBuilder::fake()` for tests (#10, #11, #12)
- Fixed: the plugin on a panel other than the default one

## 1.2.0 — 2026-09-25

The big one: conditions, multi-step forms, 14 new field types and a lot more around submissions.

**Upgrading:** run `php artisan vendor:publish --tag=packstub-form-builder-migrations`, `php artisan migrate`, then `php artisan filament:assets`. `SubmissionsCsv` is now `SubmissionsExport`, with the same methods.

- Show, hide or require a field based on other answers, checked on the server too
- Sections and multi-step forms with a progress bar and validation per step
- New field types such as file upload, rich text, rating, toggle and consent, on a twelve-column grid
- Captcha (Turnstile, hCaptcha, reCAPTCHA v3), passwords, submission limits and blocklists
- Signed webhooks with retries, emails with merge tags and a confirmation to the visitor
- Twenty templates, a live preview, JSON import and export, embeds, prefill and retention

## 1.1.1 — 2026-09-18

- A leaner download: development files stay in the repository. Nothing to do when upgrading.

## 1.1.0 — 2026-09-17

- The Livewire renderer needs nothing but `<livewire:form-builder>`: Filament's styles and scripts are added for you
- Blade renderer: your site's CSS no longer overrides the form's own margins
- Livewire renderer: the gap above the submit button is back on pages without the Blade stylesheet
- Docs: screenshots of the panel and both renderers

## 1.0.0 — 2026-09-09

First release of Filament Form Builder: design forms in a Filament resource, render them with Blade, Livewire or JSON, and store, email or export the submissions.

- 14 field types, each with a label, help text, default, width and Laravel rules
- Stored submissions with read state, filters and a CSV export, plus notification emails
- Blade, Livewire and JSON renderers, and a hosted page per form
- Spam protection without a captcha: a honeypot, a time trap and a rate limit
- Custom field types, submission sinks and events when you need more

Docs: https://packstub.dev/docs/filament-form-builder
