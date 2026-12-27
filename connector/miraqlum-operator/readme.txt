=== MiraQlum Operator – MCP for ChatGPT & Claude ===
Contributors: miraqlum
Tags: mcp, chatgpt, claude, elementor, ai-agent
Requires at least: 6.5
Tested up to: 7.2
Stable tag: 1.3.43
Requires PHP: 8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Edit WordPress and Elementor with ChatGPT or Claude. Your AI does the work. MiraQlum verifies the result.

== Description ==

= Ask in plain words. Your AI does the work. MiraQlum checks the result. =

MiraQlum Operator connects your WordPress website to ChatGPT or Claude through the Model Context Protocol (MCP). Ask for what you need in an ordinary conversation, for example:

* "Change the headline on my homepage."
* "Write a draft post about our winter opening hours."
* "Which of my plugins have an update available?"

You choose what your AI may do on your site, and you can withdraw that permission at any time. If a change cannot be confirmed, MiraQlum tells you instead of calling it done.

A MiraQlum account is required, and a Free plan is available. Your ChatGPT or Claude account must support custom MCP connections.

= What can MiraQlum help you do? =

* **Pages and posts:** create drafts, edit supported WordPress content, work with media and publish when authorized.
* **Gutenberg and Elementor:** use supported native editing capabilities, including compatible Elementor elements and styles. Elementor's own MCP access must be enabled for native Elementor tools.
* **SEO:** review and change supported SEO metadata through the installed provider's native capabilities and permissions.
* **Content data:** work with supported WooCommerce product fields, ACF values and other qualified native content operations within local permissions.
* **Read-only software checks:** inspect installed plugins and themes and check their available update offers. Software administration is performed locally in WordPress.
* **Site checks:** inspect available WordPress capabilities, check supported website health information and review the results of tasks.

Capabilities depend on installed plugins, WordPress versions, available native APIs and your permissions. Not every plugin or setting is supported.

Supported native editors handle their own structured design properties and validation. The Connector does not provide a general custom-code insertion endpoint. Existing locally stored design and service-portal content is preserved only within its actual target and field during supported edits.

= One connection. Clear permissions. Verifiable work. =

Your AI client uses one MiraQlum MCP connection. You choose which actions the site permits under **MiraQlum > Connection**. Approved tasks can then run within that scope without repeated wp-admin clicks for every internal step.

This release supports non-administrative work: content, media, native design, supported SEO and content data, metrics, cache and non-sensitive settings. Read-only plugin/theme inventories and update checks remain available. Native permissions, schemas and result checks still apply to every supported task.

= A Connector for a hosted management service =

The required MiraQlum hosted service runs at https://mcp.miraqlum-operator.com . It provides account and site authorization, capability discovery, task planning, exact task acceptance, durable execution coordination and result verification. WordPress performs the native operations on your site under its current local permissions.

You request and approve work in your chosen AI client, outside the WordPress dashboard. The WordPress plugin provides the connection, locally revocable permissions, setup guidance and diagnostics. It does not provide a plugin/theme shop, a software catalogue or a separate external-code distribution service. The hosted service is not just a license-key check, and this plugin does not run a standalone AI model.

= Software administration stays in WordPress =

This Connector does not remotely install, update, activate, deactivate, delete or restore plugins, or install, update or switch themes. There is no remote executable-package upload, vendor-package installation or hidden setting that enables those actions. The site owner manages installed software locally in WordPress, including normal updates to this Connector.

Direct administration of WordPress users, roles, passwords and sessions is unavailable through the delegated task connection. Unsupported or unverifiable actions are reported rather than silently bypassing permissions. Verified results are checked against WordPress; incomplete work is reported honestly.


= Optional extension: MiraQlum Operator Extra =

MiraQlum Operator Extra is a free add-on for your existing WordPress MCP connection. With your permission, your AI can install or update supported plugins and themes, restore supported plugin versions, and place tracking codes, pixels, chat widgets or site verification codes through a compatible plugin.

Download the installable ZIP from the [official Extra release on GitHub](https://github.com/miraqlum/miraqlum-operator-extra/releases/latest), upload it under **Plugins > Add Plugin > Upload Plugin** and activate it. Choose the tasks you allow under **MiraQlum > Extra**, then continue in the same AI conversation. Operator works on its own, and the same MiraQlum service terms apply.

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

**Read-only software checks:** Requested inventory and update checks may contact https://api.wordpress.org and the update services registered by installed plugins through native WordPress APIs. The destinations depend on the software installed on your site. The Connector does not download or install executable update packages through remote tasks.

A WordPress page with a MiraQlum service portal loads a first-party script in the visitor's browser. Depending on the embed, it uses the [current portal script](https://mcp.miraqlum-operator.com/web/assets/app-v2.js) or the [earlier version](https://mcp.miraqlum-operator.com/web/assets/app-v1.js). The portal uses Google sign-in through MiraQlum OAuth. When a local administrator saves permissions, the Connector applies Subresource Integrity hashes to recognized script tags already on the site. The browser checks the hash before running a pinned script.

**What is protected:** Permissions are stored and checked on your WordPress site. The remote credential is limited to the Connector endpoint; it is not a WordPress Application Password and cannot log in to wp-admin, Core REST or XML-RPC. The service cannot expand local permissions. Native WordPress permissions still apply. A compromised service could still misuse your delegated scope, and trusted plugin PHP is not sandboxed.

**Revoking access:** You can revoke local permission even if the service is unreachable. Disconnecting or deactivating stops new tasks through that grant. Normal compatible updates preserve the site connection. Removing the plugin keeps WordPress content, but does not erase service records or cancel subscriptions. The plugin's local audit records task/connection metadata and sanitized error codes; service-side retention and privacy rights are described in the Privacy Notice.

The Connection screen distinguishes confirmed remote cleanup from unresolved or locally closed states. An unresolved outcome is not confirmation that remote cleanup completed; follow the displayed recovery guidance. While cleanup is pending, the plugin retains only the connection identifiers and cleanup credential needed for retries through WordPress scheduling or before reconnecting. Keep the plugin installed and active while those retries are pending; removing it stops them. Local access remains revoked, and cleanup material does not authorize WordPress tasks.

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

= Can my AI administer plugins or themes? =
The base Connector provides read-only software checks. You can manage software in WordPress or install the optional MiraQlum Operator Extra add-on and give your AI permission for supported maintenance tasks.

= What happens when I upgrade from an earlier Connector release? =
A normal compatible upgrade preserves the existing connection, site identity and local content permissions. Earlier software-maintenance permissions do not authorize remote software administration in this release. No additional permission save or reconnect is required merely to apply this narrower release.

= Does every small step require another WordPress approval? =
No. Initial connection and local permission choices take place in WordPress. Your AI client approves the requested task under its own workflow; the site checks each action against the saved permissions.

= Do I need a separate Elementor MCP connection? =
No. Enable native Elementor MCP access in Elementor's settings when available. MiraQlum can discover supported abilities through the same MiraQlum connection.

= Is connecting free? =
The service offers an eligible Free experience. See [current plans and allowances](https://operator.miraqlum.com/plans/). AI client subscriptions are separate.

= Does activating the plugin share my site's data? =
Activation by itself does not connect the site. Authorized connection and tasks exchange relevant information with the required MiraQlum service and your AI provider, as explained above.

= How do I revoke access or update the plugin? =
Use **MiraQlum > Connection** to revoke local permissions or disconnect. Update MiraQlum Operator on the WordPress Plugins screen, like any other plugin. Existing content stays in WordPress. Changing local permissions requires reconnecting; ordinary compatible version updates preserve the existing connection.

= Where can I get help? =
Contact support@operator.miraqlum.com, or privacy@miraqlum.com for privacy requests. See the [legal and support information](https://operator.miraqlum.com/legal-compliance/).

== Screenshots ==

1. The MiraQlum overview in WordPress shows your connection and the next step.
2. ChatGPT reports a new draft page with its verified result.
3. The draft page in Elementor, made of regular editable elements.
4. A post in the block editor with an image, caption and alternative text.
5. A product page on the WooCommerce demo site.
6. The finished homepage of the demo site.

== Changelog ==

= 1.3.43 =
* MiraQlum opens right after you activate the plugin, so you can see the next step. The Plugins list now has a Settings link and the MiraQlum icon.
* Messages explain what happened and what you can do next. The activity log uses your site's own time and plain descriptions.
* Every MiraQlum tab name can be read on a phone, and each tab has a link to Help.
* The update instructions now point to the WordPress Plugins screen. Your connection and permissions stay in place.
* After your AI has completed several changes, the Overview may ask for an optional review. One click hides it for good.

= 1.3.42 =
* Content edits no longer stop when WordPress or another installed plugin updates its own data in the background, for example to clear a cache or schedule a task. User accounts, roles, the site address, active plugins and themes, updates and the MiraQlum connection stay protected.
* Fixed a case where an embedded YouTube video could stop a page from being read or saved.
* Fixed Elementor pages with icon lists, maps, forms or custom HTML that could not be read or retitled.
* Existing maps, forms and custom code stay in place when you change the page title or edit a different Elementor element. New scripts are still refused.
* An installed plugin can be looked up by its WordPress.org name when a single-file plugin is also installed.

= 1.3.41 =
* Read official plugin versions without refreshing the site’s update list. Find the optional MiraQlum Operator Extra add-on and its settings on the Overview screen.

= 1.3.40 =
* Keep one-time LiteSpeed Cache dashboard notices out of the admin queue during background content edits and report their severity to the caller.

= 1.3.39 =
* Let Elementor finish a native edit when LiteSpeed Cache refreshes its generated CSS and JavaScript files.

= 1.3.38 =
* Refresh the published page's Elementor styles after a native publish so visitors see the styling saved in the draft.

= 1.3.37 =
* Preserve existing responsive images and formatting during native document edits, reordering and revision saves. New content remains subject to local safety checks.
* Skip invalid copies of temporary render caches when saving a revision, so the document and its undo history can still be saved.
* Report pending autosaves during authenticated page checks so native publishing can avoid overwriting unsaved work.

= 1.3.36 =
* Recognize the current portal script in existing embeds and document how the portal signs in with Google.
* Preserve existing image decoding and link underline formatting when editing text in a WordPress post or page. Distinguish content safety checks from local permission errors.
* Make the version label, clipboard accessibility text and diagnostic status labels translatable.

= 1.3.35 =
* Improve native capability discovery with locally derived execution-contract information and explicit input-scope requirements.
* Preserve native permission checks, existing local data scopes, content editing and connection security.

= 1.3.34 =
* Improve compatibility with native WordPress HTML normalization while preserving existing editorial content and styles.
* Qualify delegated native Core reads using actual callback provenance, schemas and native permissions.
* Preserve local content permissions and non-sensitive settings boundaries across native read interfaces.
* Preserve native REST response field selection for efficient discovery and readback.

= 1.3.31 =
* Declare tested compatibility with WordPress 7.2; retain the 1.3.30 functional source and T9 corrections unchanged.

= 1.3.30 =
* Apply native markup sanitization consistently to sitewide layout changes while preserving supported native styling.
* Improve diagnostic source labels for customized WordPress plugin and theme directories.
* Clarify internal naming and scoped non-administrative execution without changing existing connection or replay records.


= 1.3.29 =
* Remove remote plugin and theme administration; retain read-only inventory and update checks.
* Preserve supported native content, media, structured design, SEO and content-data workflows.
* Remove software-maintenance permission controls while preserving compatible connections and the local revocation safeguards introduced in 1.3.28.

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
