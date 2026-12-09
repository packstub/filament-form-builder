# Security policy

Filament Form Builder puts forms on public pages and stores what anonymous visitors type, so it sits between the open internet and your panel. In a panel with tenancy, the people who build forms are your customers. Please report vulnerabilities privately, so a fix can ship before details become public.

## Supported versions

Security fixes are released for the latest minor version.

| Version | Supported |
| ------- | --------- |
| 1.x     | Yes       |

## Reporting a vulnerability

Email **security@packstub.dev**. Please don't open a public GitHub issue, discussion or pull request for a security problem.

Include what you can:

- The package version (`composer show packstub/filament-form-builder`) and your Filament and Laravel versions.
- Whether `tenancy.enabled` is on, and which renderer is involved (hosted page, Blade, Livewire, JSON API, script embed).
- A description of the issue and its impact, ideally with a minimal reproduction.

What to expect:

- **Acknowledgment within 48 hours**, from a person.
- Updates as we validate, fix and release.
- **Coordinated disclosure:** please keep the details private until a patched release is out. We credit you in the release notes unless you prefer otherwise.

## Scope

Treated as **highest priority**:

- **Anything an anonymous visitor can do** through a public form, the JSON API, the validate endpoint, share links or the script embed: running script in the panel or on the site, reading other submissions or files, reaching your database, mailer or internal network.
- **Tenant isolation** with `tenancy.enabled`: a form editor in one workspace reading, notifying or affecting another workspace, or running code on your application's origin.
- **Data protection**: limits, passwords, private forms and retention that don't hold, or uploads that outlive their submission.

Also in scope: the Filament resource and relation managers, the Livewire form, the controllers, the artisan commands and the published views.

Out of scope: vulnerabilities in Laravel, Filament or Livewire themselves (report those upstream; we still ship a mitigation when our exposure is specific), issues that need an already-compromised admin account or server, and missing hardening in your own application.

## Hardening guidance for integrators

When your customers build forms (`tenancy.enabled`), the defaults already keep their reach small: no custom CSS or JavaScript, no sender address of their own, no confirmation emails, webhooks to public addresses only, and extra validation rules that look at the value only. Turn any of these back on (`frontend.custom_css`, `frontend.custom_js`, `notifications.custom_from`, `notifications.autoresponder`, `webhooks.private_networks`, `validation.allowed_rules`) only if you trust everyone who can edit a form.

- **A database per tenant** (Filament Tenancy): form ids repeat from one tenant to the next. Keep stancl's `FilesystemTenancyBootstrapper` on for the uploads disk, or leave `uploads.per_tenant` at its default, which then puts each tenant's uploads under `tenants/{tenant key}`. Never set it to `false` with a disk the tenants share.
- **Uploads** stay on a private disk (`local` by default). Never point `uploads.disk` at a public one.
- **Hidden fields** come from the browser like any other input. Set prices, user ids and anything your code trusts in a sink or a `SubmissionReceived` listener, never from a hidden field.
- **Spam and mail**: turn on a captcha on public forms that send a confirmation to the visitor, and schedule `form-builder:prune` daily.
