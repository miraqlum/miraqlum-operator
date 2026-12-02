# Getting started

## Install

Use the named **[miraqlum-operator-1.3.27.zip](https://github.com/miraqlum/miraqlum-operator/releases/download/v1.3.27/miraqlum-operator-1.3.27.zip)** asset in [Release v1.3.27](https://github.com/miraqlum/miraqlum-operator/releases/tag/v1.3.27). GitHub's automatic Source code archives include repository documentation and are not the supported WordPress upload.

Requirements: WordPress 6.5+, PHP 8.0+, an HTTPS website, a WordPress administrator and a MiraQlum account. The hosted service is required. AI-client features and subscriptions are separate.

1. WordPress → Plugins → Add New → Upload Plugin. Upload the named asset and activate it.
2. MiraQlum → Connection. Choose and save the local permissions you want to delegate.
3. Connect WordPress access, then continue with Google to link the correct MiraQlum account.
4. MiraQlum → Setup Guide. Use the supported ChatGPT/Claude connector flow with `https://mcp.miraqlum-operator.com/mcp`.
5. Ask for a read-only site inspection before your first change. For example: “Using MiraQlum, list my WordPress pages. Do not change anything.”

For supported native Elementor tools, enable Elementor's own MCP access if available in your installed version. This does not require a second Elementor connection to the AI client.

## Choose local permissions

Delegate the content, design and installed-software operations you want MiraQlum to perform. Plugin **Select all** and **Deselect all** buttons change only enabled Allow selections. They do not change exclusions, protected Connector entries or permission modes, and they do not save or start any task. Review your selections, then save them.

For eligible software you install or trust locally, the optional current-and-future-plugin mode avoids repeating the same selections after each local installation. Exclusions still apply. New plugins and themes are installed by you in WordPress; this permission does not enable remote new-software installation.

## First change

Ask for one clearly scoped draft, then check its result. Specify the website when you have more than one. Publication is a separate effect: request it explicitly. The assistant should report what was verified and any remaining gap.

## Existing and legacy installations

- For an ordinary compatible update of this **same public Connector**, upload the new named ZIP and choose replacement. Keep the existing connection and permissions; do not Disconnect first.
- Only one MiraQlum Connector channel can be active on a site.
- A legacy 0.2.x installation or a change between channels is not an ordinary same-channel update. Use support for a controlled migration, preserving site ownership. Do not blindly copy old credentials or retry failed account linking.
- Back up the site before software updates. A plugin file rollback is not a database rollback.

## Disconnect or revoke

Local permissions can be revoked in MiraQlum → Connection even if the service is unavailable. Deactivation closes the local Connector entry. Removing the plugin preserves WordPress content; it does not cancel a service subscription or erase historical service records.

If Disconnect cannot confirm server-side cleanup, local access remains revoked and the Connection screen shows cleanup as pending. The plugin retries through WordPress scheduling or before reconnecting; **Retry server-side revocation** lets you try again. Keep the plugin installed and active until confirmation so those retries can complete. The retained cleanup credential does not authorize WordPress tasks.

## Help

[Support](../SUPPORT.md) · [Security reporting](../SECURITY.md) · [Plans](https://operator.miraqlum.com/plans/) · [Product website](https://operator.miraqlum.com/)
