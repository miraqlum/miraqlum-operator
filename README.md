<div align="center">
<img src="connector/miraqlum-operator/assets/miraqlum-symbol.png" alt="MiraQlum" width="88">

# MiraQlum Operator

**Your AI can work on your WordPress site. You stay in control.**

Connect WordPress to ChatGPT and Claude through MCP. Ask for supported website work, then see verified results.

[**Download the WordPress plugin**](https://github.com/miraqlum/miraqlum-operator/releases/download/v1.3.22/miraqlum-operator-1.3.22.zip) · [Getting started](docs/getting-started.md) · [Official website](https://operator.miraqlum.com/)

![Connector release](https://img.shields.io/badge/Connector-1.3.22-blue) ![License](https://img.shields.io/badge/license-GPL--2.0--or--later-green)
</div>

## From a request to checked WordPress work

MiraQlum connects your AI assistant to the native capabilities available on your authorized WordPress website. It discovers what the site supports, prepares a bounded task, executes accepted work and reads back the result.

**One connection → native capabilities → authorized work → verified results.**

| Work on | Supported workflows |
|---|---|
| Content | Create drafts, edit and publish pages or posts; native Gutenberg blocks and media |
| Elementor | Native editable elements and supported styles, where Elementor's MCP access is enabled |
| Media | Supported image transfer/import and native WordPress media processing |
| SEO | Read and update supported fields through your installed provider's native API |
| Maintenance | Inspect and maintain eligible installed plugins and supported installed themes |
| Site checks | Discover capabilities and inspect supported health information |

Availability depends on your installed WordPress, plugins, native APIs, AI client and locally delegated permissions. This is not a promise to support every plugin or setting. New plugins and themes are installed locally by the site owner.

## Download and get started

1. Download **`miraqlum-operator-1.3.22.zip`** from [Releases](https://github.com/miraqlum/miraqlum-operator/releases). Choose the named plugin asset, **not GitHub's “Source code” ZIP**.
2. In WordPress, open **Plugins → Add New → Upload Plugin**, upload the ZIP and activate **MiraQlum Operator**.
3. Open **MiraQlum → Connection**. Choose and save the local permissions, connect WordPress access and link your MiraQlum account with Google.
4. Follow **MiraQlum → Setup Guide** to connect ChatGPT or Claude. MCP server: `https://mcp.miraqlum-operator.com/mcp`.
5. Start safely: **“Using MiraQlum, list the pages on my website. Do not change anything.”**

**Requirements:** WordPress 6.5+, PHP 8.0+, HTTPS and a MiraQlum service account. ChatGPT/Claude availability and subscriptions are separate. An eligible Free plan is available; [current allowances and prices](https://operator.miraqlum.com/plans/) are published on the website.

Already using this same public Connector? A normal compatible update replaces it in WordPress without Disconnect, Reconnect or permission changes. Older legacy/DEV installations need the [migration guidance](docs/getting-started.md#existing-and-legacy-installations).

## Security architecture

- A WordPress administrator grants and can revoke the permitted scope locally.
- A Connector-only credential authenticates signed requests to the plugin endpoint. It is not a WordPress Application Password or a wp-admin login.
- The site checks current grant, actor, target and native permissions. The service cannot expand the local grant or administer WordPress users, roles, passwords or sessions through it.
- Exact task acceptance, duplicate protection, durable jobs and native readback support trustworthy results. A successful request alone is not a verified outcome.
- Installed-software maintenance can use WordPress's native vendor update offers; existing premium-plugin updates can download the vendor's package. There is no caller-supplied executable ZIP input or remote new-software installer.

A compromised service could misuse the scope you have delegated until revoked. Trusted installed third-party PHP is not sandboxed. Read [security and privacy](docs/security-architecture.md) and report vulnerabilities privately through [SECURITY.md](SECURITY.md).

## Releases and source

This is the official public **Connector source and release repository**. The hosted Gateway is a separate service; its code, credentials and customer data are not included.

- [Release downloads](https://github.com/miraqlum/miraqlum-operator/releases) include the installable plugin ZIP and SHA-256 checksums.
- [`connector/miraqlum-operator/`](connector/miraqlum-operator/) contains the complete readable plugin source.
- [`release-manifest.json`](release-manifest.json) ties the original 1.3.22 ZIP to every shipped source file. The first GitHub publication preserves the original ZIP bytes.
- [Changelog](CHANGELOG.md) · [Release process](docs/releases.md) · [Distribution and future updates](docs/distribution.md)

Installation is currently a manual ZIP upload. **No GitHub auto-updater has been added.** This independent distribution does not claim WordPress.org approval. Any future WordPress.org distribution will retain its own update channel.

## Development roadmap

Keep the Connector thin, preserve native WordPress capabilities and local authority, improve clarity from task planning to verified results, and maintain transparent releases. [Roadmap and non-promises](docs/roadmap.md).

## Support and community

[Getting started](docs/getting-started.md) · [Support](SUPPORT.md) · [Report a reproducible bug](https://github.com/miraqlum/miraqlum-operator/issues/new/choose) · [Contributing](CONTRIBUTING.md)

For account, billing or site-specific help: [support@operator.miraqlum.com](mailto:support@operator.miraqlum.com). Do not post credentials, private site content or sensitive logs in public issues.

## License and service disclosures

Connector source: **GPL-2.0-or-later**, see [LICENSE.txt](LICENSE.txt). [Notices](connector/miraqlum-operator/NOTICE.txt) describe bundled assets and third-party interoperability. Brand names and logos identify their owners; no third-party endorsement is implied.

The hosted service is required for account linking and MCP task execution. Authorized tasks exchange relevant site information, instructions and results with MiraQlum and your chosen AI client. Review the [plugin's external-service disclosure](connector/miraqlum-operator/readme.txt), [Terms](https://operator.miraqlum.com/terms-of-service/), [Privacy Notice](https://operator.miraqlum.com/privacy-notice/) and [DPA](https://operator.miraqlum.com/data-processing-agreement/) before connecting.
