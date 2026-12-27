# Getting started

## Watch the connection walkthrough

Start with the **[Complete Connection Guide](https://youtu.be/nB4gO7w8uGs)**, or open the step you need:

1. [Connect WordPress to AI](https://youtu.be/46HhCUyQ6H8) — the WordPress-side connection and local delegation.
2. Choose one AI client: [connect ChatGPT to WordPress](https://youtu.be/mL5uYVkFW6c) or [connect Claude AI to WordPress](https://youtu.be/zZtAJ6u8Vog).

All four tutorials have English narration and captions. ChatGPT custom MCP support depends on your account/workspace; Claude uses the MiraQlum Operator Community connector. ChatGPT and Claude are alternatives, not prerequisites for each other.

[Written guide with videos](https://operator.miraqlum.com/how-it-works/#video-tutorials) · [Magyar útmutató, angol videókkal](https://operator.miraqlum.com/hogyan-mukodik/#video-tutorials)

## Install

Use the named **[miraqlum-operator-1.3.43.zip](https://github.com/miraqlum/miraqlum-operator/releases/download/v1.3.43/miraqlum-operator-1.3.43.zip)** asset in [Release v1.3.43](https://github.com/miraqlum/miraqlum-operator/releases/tag/v1.3.43). GitHub's automatic Source code archives include repository documentation and are not the supported WordPress upload.

Requirements: WordPress 6.5+ (tested up to 7.2), PHP 8.0+, an HTTPS website, a WordPress administrator and a MiraQlum account. The hosted service is required. AI-client features and subscriptions are separate.

1. WordPress → Plugins → Add New → Upload Plugin. Upload the named asset and activate it.
2. MiraQlum → Connection. Choose and save the local permissions you want to delegate.
3. Connect WordPress access, then continue with Google to link the correct MiraQlum account.
4. MiraQlum → Setup Guide. Use the supported ChatGPT/Claude connector flow with `https://mcp.miraqlum-operator.com/mcp`.
5. Ask for a read-only site inspection before your first change. For example: “Using MiraQlum, list my WordPress pages. Do not change anything.”

For supported native Elementor tools, enable Elementor's own MCP access if available in your installed version. This does not require a second Elementor connection to the AI client.

## Choose local permissions

Delegate the supported content, design, SEO and content-data operations you want MiraQlum to perform. Save local permissions only when you intend to change that delegation.

Plugin and theme inventory, update checks and diagnostics are read-only in the base plugin. For supported maintenance or website code tasks, you can add MiraQlum Operator Extra to your existing connection.

1. Open **MiraQlum → Overview** and download the free Extra ZIP. [Download the Extra ZIP](https://github.com/miraqlum/miraqlum-operator-extra/releases/latest/download/miraqlum-operator-extra.zip)
2. In WordPress, choose **Plugins → Add New → Upload Plugin**. Select the ZIP, click **Install Now**, then **Activate**.
3. Open **MiraQlum → Extra**, choose the tasks you allow and save. Continue in your existing AI conversation.

**Magyarul.** Az Extra választható. A ZIP letöltése után a WordPressben nyisd meg a **Bővítmények → Új hozzáadása → Bővítmény feltöltése** menüt. Válaszd ki a ZIP-et, kattints a **Telepítés**, majd a **Bekapcsolás** gombra. A **MiraQlum → Extra** oldalon válaszd ki és mentsd az engedélyeket. Ezután folytathatod a meglévő AI-beszélgetést. [Az Extra ZIP letöltése](https://github.com/miraqlum/miraqlum-operator-extra/releases/latest/download/miraqlum-operator-extra.zip)

## First change

Ask for one clearly scoped draft, then check its result. Specify the website when you have more than one. Publication is a separate effect: request it explicitly. The assistant should report what was verified and any remaining gap.

## Existing and legacy installations

- For an ordinary compatible update of this **same public Connector**, update MiraQlum Operator on the WordPress **Plugins** screen, like any other plugin. Keep the existing connection and permissions; do not Disconnect first.
- Only one MiraQlum Connector channel can be active on a site.
- A legacy 0.2.x installation or a change between channels is not an ordinary same-channel update. Use support for a controlled migration, preserving site ownership. Do not blindly copy old credentials or retry failed account linking.
- Back up the site before software updates. A plugin file rollback is not a database rollback.

## Disconnect or revoke

Local permissions can be revoked in MiraQlum → Connection even if the service is unavailable. Deactivation closes the local Connector entry. Removing the plugin preserves WordPress content; it does not cancel a service subscription or erase historical service records.

Local access is revoked independently of remote cleanup. The Connection screen distinguishes confirmed cleanup from unresolved or locally closed states; follow its recovery guidance before removing the plugin. If cleanup remains pending, keep the plugin installed while its available retry completes or contact support. An unresolved cleanup message is not confirmation of server-side revocation.

## Help

[Support](../SUPPORT.md) · [Security reporting](../SECURITY.md) · [Plans](https://operator.miraqlum.com/plans/) · [Product website](https://operator.miraqlum.com/)
