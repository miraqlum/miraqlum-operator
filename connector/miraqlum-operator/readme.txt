=== MiraQlum Operator ===
Contributors: miraqlum
Tags: mcp, chatgpt, claude, elementor, seo
Requires at least: 6.5
Tested up to: 7.1
Stable tag: 1.3.28
Requires PHP: 8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Connect WordPress to ChatGPT and Claude via MCP. Edit supported pages, improve SEO and manage trusted plugins with checked results.

== Description ==

= Tell your AI what you want to do in WordPress =

MiraQlum Operator connects your WordPress website to ChatGPT and Claude using the Model Context Protocol (MCP). Ask for a supported task in plain English. MiraQlum discovers what your site allows, coordinates the authorized work and checks the result.

= A Connector for a hosted management service =

The required MiraQlum hosted service runs at https://mcp.miraqlum-operator.com . It provides account and site authorization, capability discovery, task planning, exact task acceptance, durable execution coordination and result verification. WordPress performs the native operations on your site under its current local permissions.

You request and approve work in your chosen AI client, outside the WordPress dashboard. The WordPress plugin provides the connection, locally revocable permissions, setup guidance and diagnostics. It does not provide a plugin/theme shop, a software catalogue or a separate external-code distribution service. The hosted service is not just a license-key check, and this plugin does not run a standalone AI model.

= What can MiraQlum help you do? =

* **Pages and posts:** create drafts, edit supported WordPress content, work with media and publish when authorized.
* **Gutenberg and Elementor:** use supported native editing capabilities, including compatible Elementor elements and styles. Elementor's own MCP access must be enabled for native Elementor tools.
* **SEO:** review and change supported SEO metadata through the installed provider's native capabilities and permissions.
* **Installed-software maintenance:** inspect installed plugins, activate or deactivate approved targets, apply supported updates and carry out bounded recovery tasks. Supported installed themes can be selected locally for switching and WordPress.org updates.
* **Site checks:** inspect available WordPress capabilities, check supported website health information and review the results of tasks.

Capabilities depend on installed plugins, WordPress versions, available native APIs and your permissions. Not every plugin or setting is supported.

Supported native editors handle their own structured design properties and validation. The Connector does not provide a general custom-code insertion endpoint. Existing locally stored design and service-portal content is preserved only within its actual target and field during supported edits.

= One connection. Clear permissions. Verifiable work. =

Your AI client uses one MiraQlum MCP connection. You choose which actions the site permits under **MiraQlum > Connection**. Approved tasks can then run within that scope without repeated wp-admin clicks for every internal step.

You can opt in to maintaining **current and future plugins you install or trust locally**. With this setting, a newly installed eligible plugin can join the maintenance scope without another round of checkboxes. You can exclude individual plugins. This does **not** start automatic updates, permit arbitrary remote software installation or allow MiraQlum to manage its own Connector. Each requested task still follows the AI client's approval and the site's native permission checks.

New plugins and themes are installed locally by the site owner in WordPress. MiraQlum works with supported already-installed software under local permissions. It does not offer remote installation of new plugins/themes or accept a caller-supplied executable ZIP or package URL.

= How installed-software maintenance works =

An approved plugin update uses the current update offer supplied to WordPress for that installed plugin, then the native WordPress upgrader. The offer can come from WordPress.org or from the installed plugin's vendor updater. An existing premium plugin update may therefore download an executable package from that vendor's server. MiraQlum does not replace this with its own software catalogue or let the AI supply an arbitrary package source.

Supported plugin version recovery is limited to verified WordPress.org release history and replacement of an already-installed, locally authorized target. It does not install an absent plugin or restore the plugin's database. Supported theme updates use verified WordPress.org packages. Back up your site before software changes; native update mechanisms do not eliminate software compatibility or supply-chain risks.

Direct administration of WordPress users, roles, passwords and sessions is unavailable through the delegated task connection. Unsupported or unverifiable actions are reported rather than silently bypassing permissions. Verified results are checked against WordPress; incomplete work is reported honestly.


= Get started =

1. Install and activate **MiraQlum Operator** on your WordPress site.
2. Open **MiraQlum > Connection**. Choose and save the WordPress permissions you want to delegate, then connect WordPress access.
3. Sign in with Google to link your MiraQlum account.
4. Open **MiraQlum > Setup Guide**, copy the MCP Server URL and add it to ChatGPT or Claude using that client's supported connection method.
5. Ask your AI to inspect your site before making a change.

**First request to try:** "Using my MiraQlum connection, show me the pages on my WordPress website. Do not change anything."

**Elementor users:** If available in your installed version, turn on **Elementor > Elementor MCP > Enable MCP access** in WordPress. You do not need to add a second Elementor connection to your AI client for the supported tools MiraQlum can discover.

An eligible Free service plan is available within the service's current allowances; see [current plans](https://operator.miraqlum.com/plans/). The service account and supported AI-client access are required. ChatGPT or Claude eligibility, subscriptions and usage limits are separate; a MiraQlum account does not include an AI-client subscription.

= External service and privacy =

**Required service:** The plugin connects over HTTPS to the MiraQlum MCP/Gateway at https://mcp.miraqlum-operator.com . Product information, plans, account pages and support are at https://operator.miraqlum.com/ . The service is necessary for account linking and AI-client task execution. The hosted service and AI clients have separate terms and release cycles from this GPL-licensed Connector.

**Connection and task data:** Installing or activating the plugin alone does not connect your site. After a WordPress administrator saves local permissions and chooses to connect, the plugin sends the site's URL, connection and endpoint identifiers, Connector version, relevant capability information and the dedicated Connector credential to the service over HTTPS. The service verifies the site and returns its connection identity. Account linking opens a browser sign-in flow using Google; do not enter or paste a WordPress password into an AI chat. The Cloudflare-hosted MiraQlum OAuth service handles that Google account link separately from WordPress authentication.

After connection, opening the plugin's admin page can check connection/account-link status with the service. Running the administrator's Health Check contacts the service health endpoint and, when connected, checks the site state. These requests include technical connection/request information; the disconnected Health Check does not submit site content. Running the explicit write-access test requests one unpublished test draft.

When you request AI work, the site, MiraQlum service and your chosen ChatGPT or Claude client exchange the relevant instructions, WordPress content, media references or files, capability/schema information and results needed for that task. This can include personal information contained in your site or request. The service may use server-side AI for planning or recovery as described in the Privacy Notice. Google sign-in and your AI client's own interactions are governed by their respective terms; the Connector does not receive your Google or AI-client password.

**Native maintenance connections:** Requested installed-software checks, updates and supported recovery may contact WordPress.org APIs and downloads at https://api.wordpress.org and https://downloads.wordpress.org through native WordPress APIs. Updates can also use the installed plugin's vendor-supplied update service and package URL, as explained above. Those destinations depend on the software already installed on your site. They are not a MiraQlum-operated external plugin store.

**Service-portal frontend assets:** WordPress pages containing MiraQlum service-portal embeds depend on first-party JavaScript at https://mcp.miraqlum-operator.com/web/assets/app-v1.js and https://mcp.miraqlum-operator.com/web/assets/auth0.js . The visitor's browser requests these assets when viewing a page that includes their script tags. The Connector bundles Subresource Integrity hashes for these fixed assets and handles their pinned tags during content processing. These scripts are not automatically enqueued throughout wp-admin by plugin installation or activation.

**What is protected:** Permissions are stored and checked on your WordPress site. The remote credential is limited to the Connector endpoint; it is not a WordPress Application Password and cannot log in to wp-admin, Core REST or XML-RPC. The service cannot expand local permissions. Native WordPress permissions still apply. A compromised service could still misuse your delegated scope, and trusted plugin PHP is not sandboxed.

**Revoking access:** You can revoke local permission even if the service is unreachable. Disconnecting or deactivating stops new tasks through that grant. Normal compatible updates preserve the site connection. Removing the plugin keeps WordPress content, but does not erase service records or cancel subscriptions. The plugin's local audit records task/connection metadata and sanitized error codes; service-side retention and privacy rights are described in the Privacy Notice.

If the service cannot confirm a disconnect, local access remains revoked and the Connection screen shows remote cleanup as pending. The plugin retains only the connection identifiers and cleanup credential needed to finish that revocation, and retries through WordPress scheduling or before reconnecting. Keep the plugin installed and active until cleanup is confirmed; removing it stops those retries. This cleanup material does not authorize WordPress tasks.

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

= Can an installed plugin update download a package from its vendor? =
Yes. Eligible installed plugin updates use WordPress's native current update offer, which may be supplied by that plugin's vendor updater. The AI cannot supply an arbitrary executable package. Plugin recovery and supported theme updates are limited to the WordPress.org paths described above.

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

= 1.3.28 =
* Keep local revocation and newer permissions authoritative during concurrent connection actions.
* Preserve current identities during delayed replies, cleanup retries and connection replacement.
* Retain native WordPress editing and installed-software maintenance within local permissions.

= 1.3.27 =
* Check the native post-creation capability as well as connection-management permission before creating a connection-test draft.
* Read an existing identifier option only after the current native initialization contract requires it; avoid unrelated option lookups.

= 1.3.26 =
* Allow native Elementor editing to invalidate its derived page-assets cache without granting option-value writes or unrelated option deletion.
* Add Select all and Deselect all controls for plugin Allow selections; exclusions and Connector self-protection remain in force.

= 1.3.25 =
* Validate native post HTML after WordPress filtering, allowing harmless editor-generated markup normalization while retaining input and existing-content protections.

= 1.3.24 =
* Scope existing-content preservation to the actual native target and field instead of global HTML filters.
* Preserve supported native editor styling and unchanged, previously stored Global Styles CSS during authorized edits.
* Remove the Connector's raw sitewide stylesheet writer and new style-element insertion path.
* Enqueue the admin menu icon through WordPress and remove unused Core library includes.
* Revoke local access immediately and retain minimal, generation-bound remote disconnect cleanup until confirmed.
* Check the native attachment deletion lifecycle before side effects.

= 1.3.23 =
* Clarify the required hosted management service, AI-client interaction and local WordPress authorization.
* Document connection and diagnostic data exchange, native vendor update packages and bounded WordPress.org recovery.
* Correct pinned service-portal script preservation by binding it to the prior target, field and occurrence count; retain existing portal embeds without permitting new script insertion.
* Keep the existing local permissions and connection model.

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
