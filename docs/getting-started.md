# Getting started

## Watch the connection walkthrough

Start with the **[Complete Connection Guide](https://youtu.be/nB4gO7w8uGs)**, or open the step you need:

1. [Connect WordPress to AI](https://youtu.be/46HhCUyQ6H8) — the WordPress-side connection and local delegation.
2. Choose one AI client: [connect ChatGPT to WordPress](https://youtu.be/mL5uYVkFW6c) or [connect Claude AI to WordPress](https://youtu.be/zZtAJ6u8Vog).

All four tutorials have English narration and captions. ChatGPT custom MCP support depends on your account/workspace; Claude uses the MiraQlum Operator Community connector. ChatGPT and Claude are alternatives, not prerequisites for each other.

[Written guide with videos](https://operator.miraqlum.com/how-it-works/#video-tutorials) · [Magyar útmutató, angol videókkal](https://operator.miraqlum.com/hogyan-mukodik/#video-tutorials)

## Install

Use the named **[miraqlum-operator-1.3.29.zip](https://github.com/miraqlum/miraqlum-operator/releases/download/v1.3.29/miraqlum-operator-1.3.29.zip)** asset in [Release v1.3.29](https://github.com/miraqlum/miraqlum-operator/releases/tag/v1.3.29). GitHub's automatic Source code archives include repository documentation and are not the supported WordPress upload.

Requirements: WordPress 6.5+, PHP 8.0+, an HTTPS website, a WordPress administrator and a MiraQlum account. The hosted service is required. AI-client features and subscriptions are separate.

1. WordPress â†’ Plugins â†’ Add New â†’ Upload Plugin. Upload the named asset and activate it.
2. MiraQlum â†’ Connection. Choose and save the local permissions you want to delegate.
3. Connect WordPress access, then continue with Google to link the correct MiraQlum account.
4. MiraQlum â†’ Setup Guide. Use the supported ChatGPT/Claude connector flow with `https://mcp.miraqlum-operator.com/mcp`.
5. Ask for a read-only site inspection before your first change. For example: â€śUsing MiraQlum, list my WordPress pages. Do not change anything.â€ť

For supported native Elementor tools, enable Elementor's own MCP access if available in your installed version. This does not require a second Elementor connection to the AI client.

## Choose local permissions

Delegate the supported content, design, SEO and content-data operations you want MiraQlum to perform. Save local permissions only when you intend to change that delegation.

Plugin/theme inventories, update checks and diagnostics are read-only. Version 1.3.29 does not offer remote plugin/theme installation, activation, deactivation, updates, rollback, switching or deletion. Perform software changes in WordPress admin. The former software-maintenance selection controls are no longer part of this release.

## First change

Ask for one clearly scoped draft, then check its result. Specify the website when you have more than one. Publication is a separate effect: request it explicitly. The assistant should report what was verified and any remaining gap.

## Existing and legacy installations

- For an ordinary compatible update of this **same public Connector**, upload the new named ZIP and choose replacement. Keep the existing connection and permissions; do not Disconnect first.
- Only one MiraQlum Connector channel can be active on a site.
- A legacy 0.2.x installation or a change between channels is not an ordinary same-channel update. Use support for a controlled migration, preserving site ownership. Do not blindly copy old credentials or retry failed account linking.
- Back up the site before software updates. A plugin file rollback is not a database rollback.

## Disconnect or revoke

Local permissions can be revoked in MiraQlum â†’ Connection even if the service is unavailable. Deactivation closes the local Connector entry. Removing the plugin preserves WordPress content; it does not cancel a service subscription or erase historical service records.

Local access is revoked independently of remote cleanup. The Connection screen distinguishes confirmed cleanup from unresolved or locally closed states; follow its recovery guidance before removing the plugin. If cleanup remains pending, keep the plugin installed while its available retry completes or contact support. An unresolved cleanup message is not confirmation of server-side revocation.

## Help

[Support](../SUPPORT.md) Â· [Security reporting](../SECURITY.md) Â· [Plans](https://operator.miraqlum.com/plans/) Â· [Product website](https://operator.miraqlum.com/)
