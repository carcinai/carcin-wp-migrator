=== Carcin Migrator ===
Contributors: carcin
Tags: migration, backup, cloudflare
Requires at least: 5.6
Tested up to: 6.6
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later

One-shot migration tool. Exposes an authenticated REST API that lets Carcin lift this WordPress site onto Cloudflare (R2 + D1 + Workers). Deactivate after cutover.

== Description ==

Install, activate, share your one-time API token with your Carcin operator, and they'll handle the rest. Full DB dump, full wp-content transfer, full site manifest — no SSH, no cPanel, no client involvement beyond the initial admin invite.

Uninstall after your new site on carcin.app is fully verified.

== Installation ==

1. Upload the zip via Plugins > Add New > Upload.
2. Activate.
3. Go to Tools > Carcin Migrator and copy the token shown once.
4. Send the token to your Carcin operator.

== Changelog ==

= 0.1.0 =
* Initial release.
