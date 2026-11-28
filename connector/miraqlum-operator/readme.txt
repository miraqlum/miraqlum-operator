=== MiraQlum Operator ===
Contributors: miraqlum
Tags: mcp, chatgpt, claude, elementor, seo
Requires at least: 6.5
Tested up to: 7.1
Stable tag: 1.3.22
Requires PHP: 8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect WordPress to ChatGPT and Claude via MCP. Edit supported pages, improve SEO and manage trusted plugins with checked results.

== Description ==

= Tell your AI what you want to do in WordPress =

MiraQlum Operator connects your WordPress website to ChatGPT and Claude using the Model Context Protocol (MCP). Ask for a supported task in plain English. MiraQlum discovers what your site allows, performs the authorized work and checks the result.

= What can MiraQlum help you do? =

* **Pages and posts:** create drafts, edit supported WordPress content, work with media and publish when authorized.
* **Gutenberg and Elementor:** use supported native editing capabilities, including compatible Elementor elements and styles. Elementor's own MCP access must be enabled for native Elementor tools.
* **SEO:** review and change supported SEO metadata through the installed provider's native capabilities and permissions.
* **Plugin maintenance:** inspect installed plugins, activate or deactivate approved targets, apply supported updates and carry out bounded recovery tasks.
* **Site checks:** inspect available WordPress capabilities, check supported website health information and review the results of tasks.

Capabilities depend on installed plugins, WordPress versions, available native APIs and your permissions. Not every plugin or setting is supported.

= One connection. Clear permissions. Verifiable work. =

Your AI client uses one MiraQlum MCP connection. You choose which actions the site permits under **MiraQlum > Connection**. Approved tasks can then run within that scope without repeated wp-admin clicks for every internal step.

You can opt in to maintaining **current and future plugins you install or trust locally**. With this setting, a newly installed eligible plugin can join the maintenance scope without another round of checkboxes. You can exclude individual plugins. This does **not** start automatic updates, permit arbitrary remote software installation or allow MiraQlum to manage its own Connector. Each requested task still follows the AI client's approval and the site's native permission checks.

New plugins and themes are installed locally by the site owner in WordPress. MiraQlum works with supported already-installed software under local permissions. It cannot remotely install new software or accept executable ZIP files.

Direct administration of WordPress users, roles, passwords and sessions is unavailable through the delegated task connection. Unsupported or unverifiable actions are reported rather than silently bypassing permissions. Verified results are checked against WordPress; incomplete work is reported honestly.


= Get started =

1. Install and activate **MiraQlum Operator** on your WordPress site.
2. Open **MiraQlum > Connection**. Choose and save the WordPress permissions you want to delegate, then connect WordPress access.
3. Sign in with Google to link your MiraQlum account.
4. Open **MiraQlum > Setup Guide**, copy the MCP Server URL and add it to ChatGPT or Claude using that client's supported connection method.
5. Ask your AI to inspect your site before making a change.

**First request to try:** "Using my MiraQlum connection, show me the pages on my WordPress website. Do not change anything."

**Elementor users:** If available in your installed version, turn on **Elementor > Elementor MCP > Enable MCP access** in WordPress. You do not need to add a second Elementor connection to your AI client for the supported tools MiraQlum can discover.

An eligible Free service plan is available; see [current plans](https://operator.miraqlum.com/plans/). ChatGPT or Claude access, subscriptions and usage limits are separate.

= External service and privacy =

**MiraQlum is a hosted service integration, not a standalone AI model.** The plugin connects to the MiraQlum MCP/Gateway service at https://mcp.miraqlum-operator.com . Product information and setup are at https://operator.miraqlum.com/ . The service is necessary for account linking, MCP requests and remote task execution.

**When information is sent:** Installing or activating the plugin alone does not connect your site. After a WordPress administrator authorizes the connection, the plugin sends site and connection identifiers, relevant endpoint/capability information and a Connector-only credential to the service over HTTPS. When you request work, the site and service exchange the relevant WordPress data, instructions and results with your chosen AI client. Task data may include personal information. The hosted service may use server-side AI for task planning or recovery, as described in the Privacy Notice. The Cloudflare-hosted OAuth service uses Google sign-in; it does not receive your WordPress password through this plugin.

**What is protected:** Permissions are stored and checked on your WordPress site. The remote credential is limited to the Connector endpoint; it is not a WordPress Application Password and cannot log in to wp-admin, Core REST or XML-RPC. The service cannot expand local permissions. Native WordPress permissions still apply. A compromised service could still misuse your delegated scope, and trusted plugin PHP is not sandboxed.

**Revoking access:** You can revoke local permission even if the service is unreachable. Disconnecting or deactivating stops new tasks through that grant. Normal compatible updates preserve the site connection. Removing the plugin keeps WordPress content, but does not erase service records or cancel subscriptions.

Read the [Terms of Service](https://operator.miraqlum.com/terms-of-service/), [Privacy Notice](https://operator.miraqlum.com/privacy-notice/), and [Data Processing Agreement](https://operator.miraqlum.com/data-processing-agreement/). Your AI provider's own terms also apply.

== Installation ==

1. Install and activate MiraQlum Operator.
2. Go to **MiraQlum > Connection**. Save the local permissions and connect your site.
3. Link your MiraQlum account through Google sign-in.
4. Copy the MCP Server URL from **MiraQlum > Setup Guide** into a supported ChatGPT or Claude connection.
5. Start with a read-only request; enable native Elementor MCP access separately only if you want supported Elementor editing.

== Frequently Asked Questions ==

= Will it work with every WordPress plugin? =
No. MiraQlum discovers available native WordPress and plugin capabilities. Some actions may be unsupported or require a plugin's own settings or permissions.

= Do I have to select each plugin for maintenance? =
No. A WordPress administrator can enable maintenance of current and future locally trusted installed plugins, with optional exclusions. This only authorizes eligible maintenance requests; it does not run updates without a task.

= Can my AI install any new plugin? =
No. The site owner installs new plugins and themes locally in WordPress. MiraQlum can then maintain supported installed software within the saved permissions.

= Does every small step require another WordPress approval? =
No. Initial connection and local permission choices take place in WordPress. Your AI client approves the requested task under its own workflow; the site checks each action against the saved permissions.

= Do I need a separate Elementor MCP connection? =
No. Enable native Elementor MCP access in Elementor's settings when available. MiraQlum can discover supported abilities through the same MiraQlum connection.

= Is connecting free? =
The service offers an eligible Free experience. See [current plans and allowances](https://operator.miraqlum.com/plans/). AI client subscriptions are separate.

= Does activating the plugin share my site's data? =
Activation by itself does not connect the site. Authorized connection and tasks exchange relevant information with the required MiraQlum service and your AI provider, as explained above.

= How do I revoke access or update the plugin? =
Use **MiraQlum > Connection** to revoke local permissions or disconnect. For a normal compatible update, replace the plugin without disconnecting first. Existing content stays in WordPress. Changing local permissions requires reconnecting; ordinary compatible version updates preserve the existing connection.

= Where can I get help? =
Contact support@operator.miraqlum.com, or privacy@miraqlum.com for privacy requests. See the [legal and support information](https://operator.miraqlum.com/legal-compliance/).

== Changelog ==

= 1.3.22 =
* Preserve native URL data during approved content edits and subsequent native saves.
* Keep WordPress HTML filtering, local permissions and existing connections unchanged.

= 1.3.21 =
* Keep exact content operations separate from unrelated global site settings.
* Preserve locally approved settings and native lifecycle behaviour.

= 1.3.20 =
* Support qualified native content operations within exact local permissions.
* Preserve native schema alternatives and existing content during supported workflows.

= 1.3.19 =
* Preserve safe native HTML formatting and entity normalization within local permissions.

= 1.3.18 =
* Support verified native image uploads and normal stylesheet cache invalidation within local permissions.

= 1.3.17 =
* Preserve safe native rich text in structured metadata without changing local permissions.

= 1.3.16 =
* Preserve native Elementor editing with current schema discovery and its non-security site marker.


= 1.3.15 =
* Remove redundant provider-specific cache fallbacks; retain the common native lifecycle boundary.

= 1.3.14 =
* Preserve authorized native content lifecycle callbacks and their derived cache updates without provider-specific exceptions.

= 1.3.13 =
* Preserve native CSS raw text and non-submitting radio/checkbox controls during authorized content edits.


= 1.3.12 =
* Preserve activation using the native update lifecycle and check newly installed dependency headers.
* Allow delegated native maintenance callbacks while retaining local access and exact-target protections.
* Preserve verified installed identity after a completed update even if later activation needs recovery.

= 1.3.11 =
* Removed remote new-software installation and its catalog grants.
* Added exact installed-theme updates through the native WordPress updater.
* Removed legacy credential handling and preserved Connector-only local authorization.

= 1.3.2 =
* Introduced site-enforced authorization with Connector-only credentials and local revocation.
