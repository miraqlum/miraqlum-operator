<div align="center">

<img src="connector/miraqlum-operator/assets/miraqlum-symbol.png" width="96" alt="MiraQlum logo">

# MiraQlum Operator

### Your AI can work on your WordPress site.

Connect WordPress to ChatGPT or Claude through the **Model Context Protocol (MCP)**.  
Ask for real website work, keep control of permissions, and check the result.

[![Download free WordPress plugin](https://img.shields.io/badge/Download%20free%20plugin-v1.3.28-8055D6?style=for-the-badge&logo=wordpress&logoColor=white)](https://github.com/miraqlum/miraqlum-operator/releases/download/v1.3.28/miraqlum-operator-1.3.28.zip)

[Download ZIP](https://github.com/miraqlum/miraqlum-operator/releases/download/v1.3.28/miraqlum-operator-1.3.28.zip) · [Quick start](docs/getting-started.md) · [Install in Claude](https://claude.ai/plugins/id/plugin_01W4g4sYRKFDDb9NbdSasqQC) · [Official website](https://operator.miraqlum.com/)

[![GPL-2.0-or-later](https://img.shields.io/badge/Connector-GPL--2.0--or--later-238636)](LICENSE.txt)
[![MCP](https://img.shields.io/badge/Protocol-MCP-8055D6)](https://operator.miraqlum.com/how-it-works/)
[![Free plan](https://img.shields.io/badge/Start-Free-238636)](https://operator.miraqlum.com/plans/)
[![Release](https://img.shields.io/badge/Release-v1.3.28-357CFA)](https://github.com/miraqlum/miraqlum-operator/releases/tag/v1.3.28)
[![mcptry](https://mcptry.com/badge/io.github.miraqlum/miraqlum-operator)](https://mcptry.com/servers/io.github.miraqlum/miraqlum-operator)
[![M8ven Score](https://m8ven.ai/badge/mcp/miraqlum-miraqlum-operator-xehuvu?v=3cc82d2e8a8130221a3d4b29e8dfeab0)](https://m8ven.ai/mcp/miraqlum-miraqlum-operator-xehuvu?s=readme)

[Official MCP Registry — public server record](https://registry.modelcontextprotocol.io/v0.1/servers/io.github.miraqlum%2Fmiraqlum-operator/versions/latest) · [mcptry — independent availability status](https://mcptry.com/servers/io.github.miraqlum/miraqlum-operator)

[Connect ChatGPT as a custom MCP plugin](https://operator.miraqlum.com/how-it-works/) (eligible accounts and workspaces; full write access depends on client permissions).

**Install → Connect → Ask → Verify**

</div>

---

| For website owners & agencies | For developers & technical evaluators |
| :--- | :--- |
| [Get started](docs/getting-started.md) | [Architecture & MCP](docs/architecture.md) |
| [What you can do](#what-you-can-do) | [Security and permissions](docs/security-architecture.md) |
| [Free plan and subscriptions](https://operator.miraqlum.com/plans/) | [GPL Connector source](connector/miraqlum-operator/) |
| [Product evolution](https://operator.miraqlum.com/roadmap/) | [Release integrity and verification](docs/releases.md) |
| [Help and support](SUPPORT.md) | [AI-readable documentation](llms.txt) |

## What you can do

Use natural language in a supported AI client to work with the native capabilities of your connected WordPress site.

| Capability | Example |
| --- | --- |
| **WordPress Core & Gutenberg** | Create a draft, edit content, or publish an approved page. |
| **Elementor** | Edit supported native elements while preserving the existing design. |
| **Media** | Use supported AI-conversation images or WordPress media in your content. |
| **SEO** | Read or update supported SEO fields through native provider interfaces. |
| **WooCommerce** | Work with qualified product-content operations, where supported. |
| **Maintenance & diagnostics** | Inspect site health and maintain eligible installed software. |

Capabilities depend on your WordPress installation, native provider interfaces, AI client and local permissions. New plugin and theme installation remains a local administrator action.

## Get started

1. **[Download MiraQlum Operator 1.3.28](https://github.com/miraqlum/miraqlum-operator/releases/download/v1.3.28/miraqlum-operator-1.3.28.zip)** — the named installable ZIP, not GitHub's automatic Source code archive.
2. In WordPress, open **Plugins → Add New → Upload Plugin**. Install and activate.
3. In **MiraQlum → Connection**, choose the local permissions and link your MiraQlum account using Google.
4. Follow **MiraQlum → Setup Guide**, or [install the Claude Community connector](https://claude.ai/plugins/id/plugin_01W4g4sYRKFDDb9NbdSasqQC). Use a compatible AI client.
5. Try: *“Using MiraQlum, list my WordPress pages. Do not change anything.”*

**Requirements:** WordPress 6.5+, PHP 8.0+, HTTPS, a WordPress administrator and a MiraQlum account. Start with the [Free plan](https://operator.miraqlum.com/plans/); hosted-service and AI-client terms apply separately.

Already using the same public Connector? See [update and migration guidance](docs/getting-started.md#existing-and-legacy-installations).

## What changed since 1.3.23

- **Smoother native editing:** preserve supported editor markup, existing design and query-string links while WordPress applies its normal filtering. Native Elementor edits can invalidate their derived page-assets cache without granting a general options writer.
- **Stronger connection handling:** improved local revocation reliability and connection-state consistency. Local access is revoked independently of remote cleanup. The Connection screen distinguishes confirmed cleanup from unresolved or locally closed states; follow its recovery guidance before removing the plugin.
- **Quicker permission selection:** Select all and Deselect all affect the plugin Allow selections; exclusions and Connector self-protection remain in force.
- **More accurate checks:** creating a connection-test draft requires WordPress's native post-creation capability as well as connection-management permission. Identifier initialization avoids unrelated option lookups.
- **Compatible updates:** retain the existing connection and local permissions during an ordinary same-channel ZIP replacement.

Supported native design controls remain available. The Connector does not provide a general custom-code insertion endpoint. WordPress.org review is in progress; independent GitHub publication does not imply WordPress.org approval. ChatGPT custom MCP setup is separate from any OpenAI Directory review.

## Built for real work

- **Native editing:** supported content remains editable in its WordPress editor.
- **Durable execution:** accepted work can continue independently of the AI conversation; its outcome can be checked later.
- **Adaptive execution:** specific supported workflows have demonstrated feedback-driven correction and reuse of verified technical solutions without expanding permissions.
- **Verified results:** the service checks the actual WordPress state after a supported change.

Read the [public product roadmap](https://operator.miraqlum.com/roadmap/) for demonstrated milestones and development directions. These are scoped capabilities, not a universal compatibility guarantee.

---

## Developer and security reference

MiraQlum combines a small MCP control surface, dynamic capability discovery, a hosted execution service and an open-source WordPress Connector.

```mermaid
flowchart LR
  A["ChatGPT / Claude"] --> B["MiraQlum MCP service"]
  B --> C["Locally authorized Connector"]
  C --> D["Native WordPress capabilities"]
  D --> E["Verified result"]
  E --> B
```

**MCP endpoint:** `https://mcp.miraqlum-operator.com/mcp`

WordPress-side authorization is locally granted and revocable. A Connector-specific credential is restricted to the plugin endpoint, not general WordPress authentication. The external service cannot expand its local grant or administer WordPress users, roles or credentials through that credential. A compromised service could misuse the already delegated scope until revoked; trusted installed third-party PHP is not sandboxed. Eligible installed-plugin updates may retrieve native vendor packages.

| Technical documentation | Purpose |
| --- | --- |
| [Architecture & execution model](docs/architecture.md) | Component responsibilities, capability discovery, durable execution and verification |
| [Security architecture](docs/security-architecture.md) | Local authority, trust boundary, data exchange and limitations |
| [Connector source](connector/miraqlum-operator/) | Complete readable GPL-2.0-or-later plugin source |
| [Release manifest](release-manifest.json) · [Release process](docs/releases.md) | File-level integrity and version provenance |
| [Distribution & updates](docs/distribution.md) | Independent distribution and future update channel |
| [AI-readable product facts](llms.txt) | Current canonical product and setup links |

The official MCP Registry record describes the same hosted MCP endpoint; its version history is separate from the running service version. Earlier Registry entries and Connector releases remain available as history. Claude is listed in the Community directory, not Anthropic Verified.

## Releases and licensing

[**Release v1.3.28**](https://github.com/miraqlum/miraqlum-operator/releases/tag/v1.3.28) includes the original installable ZIP, SHA-256 checksum and source manifest. The hosted service is separate from the public Connector.

[Changelog](CHANGELOG.md) · [GPL-2.0-or-later license](LICENSE.txt) · [Notices](connector/miraqlum-operator/NOTICE.txt)

Current installation and compatible updates use manual ZIP upload. No automatic GitHub updater is included. Independent GitHub publication does not imply WordPress.org approval.

## Support and community

[Getting started](docs/getting-started.md) · [Help](https://operator.miraqlum.com/help/) · [Report a reproducible Connector bug](https://github.com/miraqlum/miraqlum-operator/issues/new/choose) · [Contributing](CONTRIBUTING.md) · [Private security reporting](SECURITY.md)

For account, billing or site-specific assistance: [support@operator.miraqlum.com](mailto:support@operator.miraqlum.com). Never post credentials, private site content or sensitive logs in public issues.

The hosted service is required for account linking and MCP task execution. Authorized work exchanges relevant data with MiraQlum and the chosen AI client. Review the [external-service disclosure](connector/miraqlum-operator/readme.txt), [Terms](https://operator.miraqlum.com/terms-of-service/), [Privacy](https://operator.miraqlum.com/privacy-notice/) and [DPA](https://operator.miraqlum.com/data-processing-agreement/).

[English product roadmap](https://operator.miraqlum.com/roadmap/) · [Magyar fejlődési térkép](https://operator.miraqlum.com/fejlodesi-terkep/)

<sub>Independent public Connector · GPL-2.0-or-later · WordPress MCP · MiraQlum Operator</sub>
