<div align="center">

<img src="connector/miraqlum-operator/assets/miraqlum-symbol.png" width="96" alt="MiraQlum logo">

# MiraQlum Operator

### Your AI can work on your WordPress site.

Connect WordPress to ChatGPT or Claude through the **Model Context Protocol (MCP)**.  
Ask for real website work, keep control of permissions, and check the result.

[![Download free WordPress plugin](https://img.shields.io/badge/Download%20free%20plugin-v1.3.29-8055D6?style=for-the-badge&logo=wordpress&logoColor=white)](https://github.com/miraqlum/miraqlum-operator/releases/download/v1.3.29/miraqlum-operator-1.3.29.zip)

[Download ZIP](https://github.com/miraqlum/miraqlum-operator/releases/download/v1.3.29/miraqlum-operator-1.3.29.zip) Â· [Quick start](docs/getting-started.md) Â· [Install in Claude](https://claude.ai/plugins/id/plugin_01W4g4sYRKFDDb9NbdSasqQC) Â· [Official website](https://operator.miraqlum.com/) | [Product Hunt](https://www.producthunt.com/products/miraqlum-operator)

[![GPL-2.0-or-later](https://img.shields.io/badge/Connector-GPL--2.0--or--later-238636)](LICENSE.txt)
[![MCP](https://img.shields.io/badge/Protocol-MCP-8055D6)](https://operator.miraqlum.com/how-it-works/)
[![Free plan](https://img.shields.io/badge/Start-Free-238636)](https://operator.miraqlum.com/plans/)
[![Release](https://img.shields.io/badge/Release-v1.3.29-357CFA)](https://github.com/miraqlum/miraqlum-operator/releases/tag/v1.3.29)
[![mcptry](https://mcptry.com/badge/io.github.miraqlum/miraqlum-operator)](https://mcptry.com/servers/io.github.miraqlum/miraqlum-operator)
[![M8ven Score](https://m8ven.ai/badge/mcp/miraqlum-miraqlum-operator-xehuvu?v=3cc82d2e8a8130221a3d4b29e8dfeab0)](https://m8ven.ai/mcp/miraqlum-miraqlum-operator-xehuvu?s=readme)

[Official MCP Registry â€” public server record](https://registry.modelcontextprotocol.io/v0.1/servers/io.github.miraqlum%2Fmiraqlum-operator/versions/latest) Â· [mcptry â€” independent availability status](https://mcptry.com/servers/io.github.miraqlum/miraqlum-operator)

[Connect ChatGPT as a custom MCP plugin](https://operator.miraqlum.com/how-it-works/) (eligible accounts and workspaces; full write access depends on client permissions).

**Install â†’ Connect â†’ Ask â†’ Verify**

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
| **Software inventory & diagnostics** | Read installed plugin/theme inventories, check update information and inspect site health. |

Capabilities depend on your WordPress installation, native provider interfaces, AI client and local permissions. Plugin and theme installation, activation, deactivation, updates, rollback, switching and deletion are local WordPress administrator actions; remote software administration is not included in 1.3.29.

## Video tutorials: connect WordPress to ChatGPT or Claude

**Start here: [Complete WordPress MCP connection guide](https://youtu.be/nB4gO7w8uGs).** Follow the WordPress setup, then choose ChatGPT or Claude; you do not need both AI clients.

[![Watch the complete WordPress MCP connection guide for ChatGPT and Claude](https://i.ytimg.com/vi/nB4gO7w8uGs/hqdefault.jpg)](https://youtu.be/nB4gO7w8uGs)

| Setup step | English tutorial |
| --- | --- |
| Connect your WordPress website | [How to Connect WordPress to AI (ChatGPT & Claude)](https://youtu.be/46HhCUyQ6H8) |
| Choose ChatGPT | [How to Connect ChatGPT to WordPress](https://youtu.be/mL5uYVkFW6c) |
| Choose Claude | [How to Connect Claude AI to WordPress](https://youtu.be/zZtAJ6u8Vog) |

English narration and captions. ChatGPT custom MCP availability depends on your account and workspace. The Claude tutorial uses the MiraQlum Operator Community connector. These are connection tutorials; native editing capabilities depend on the site's providers and local permissions.

[Written setup and all four videos](https://operator.miraqlum.com/how-it-works/#video-tutorials) · [Magyar útmutató, angol videókkal](https://operator.miraqlum.com/hogyan-mukodik/#video-tutorials)

## Get started

1. **[Download MiraQlum Operator 1.3.29](https://github.com/miraqlum/miraqlum-operator/releases/download/v1.3.29/miraqlum-operator-1.3.29.zip)** â€” the named installable ZIP, not GitHub's automatic Source code archive.
2. In WordPress, open **Plugins â†’ Add New â†’ Upload Plugin**. Install and activate.
3. In **MiraQlum â†’ Connection**, choose the local permissions and link your MiraQlum account using Google.
4. Follow **MiraQlum â†’ Setup Guide**, or [install the Claude Community connector](https://claude.ai/plugins/id/plugin_01W4g4sYRKFDDb9NbdSasqQC). Use a compatible AI client.
5. Try: *â€śUsing MiraQlum, list my WordPress pages. Do not change anything.â€ť*

**Requirements:** WordPress 6.5+, PHP 8.0+, HTTPS, a WordPress administrator and a MiraQlum account. Start with the [Free plan](https://operator.miraqlum.com/plans/); hosted-service and AI-client terms apply separately.

Already using the same public Connector? See [update and migration guidance](docs/getting-started.md#existing-and-legacy-installations).

## What changed in 1.3.29

- **Non-administrative scope:** remote plugin and theme administration has been removed. Read-only software inventories, update checks and diagnostics remain available.
- **Preserved native workflows:** authorized content, media, native design, supported SEO and content-data operations continue to use native WordPress/provider interfaces.
- **Preserved security improvements:** local access revocation and connection-state safeguards from 1.3.28 remain in place.
- **Simpler local permissions:** software-maintenance permission controls are removed because this release does not perform those remote operations.
- **Compatible updates:** ordinary same-channel ZIP replacement preserves the existing connection and applicable local content permissions.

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

WordPress-side authorization is locally granted and revocable. A Connector-specific credential is restricted to the plugin endpoint, not general WordPress authentication. The external service cannot expand its local grant or administer WordPress users, roles or credentials through that credential. A compromised service could misuse the already delegated scope until revoked; trusted installed third-party PHP is not sandboxed. Software administration is performed locally in WordPress; the Connector does not provide a remote software updater.

| Technical documentation | Purpose |
| --- | --- |
| [Architecture & execution model](docs/architecture.md) | Component responsibilities, capability discovery, durable execution and verification |
| [Security architecture](docs/security-architecture.md) | Local authority, trust boundary, data exchange and limitations |
| [Connector source](connector/miraqlum-operator/) | Complete readable GPL-2.0-or-later plugin source |
| [Release manifest](release-manifest.json) Â· [Release process](docs/releases.md) | File-level integrity and version provenance |
| [Distribution & updates](docs/distribution.md) | Independent distribution and future update channel |
| [AI-readable product facts](llms.txt) | Current canonical product and setup links |

The official MCP Registry record describes the same hosted MCP endpoint; its version history is separate from the running service version. Earlier Registry entries and Connector releases remain available as history. Claude is listed in the Community directory, not Anthropic Verified.

## Releases and licensing

[**Release v1.3.29**](https://github.com/miraqlum/miraqlum-operator/releases/tag/v1.3.29) includes the original installable ZIP, SHA-256 checksum and source manifest. The hosted service is separate from the public Connector.

[Changelog](CHANGELOG.md) Â· [GPL-2.0-or-later license](LICENSE.txt) Â· [Notices](connector/miraqlum-operator/NOTICE.txt)

Current installation and compatible updates use manual ZIP upload. No automatic GitHub updater is included. Independent GitHub publication does not imply WordPress.org approval.

## Support and community

[Getting started](docs/getting-started.md) Â· [Help](https://operator.miraqlum.com/help/) Â· [Report a reproducible Connector bug](https://github.com/miraqlum/miraqlum-operator/issues/new/choose) Â· [Contributing](CONTRIBUTING.md) Â· [Private security reporting](SECURITY.md)

For account, billing or site-specific assistance: [support@operator.miraqlum.com](mailto:support@operator.miraqlum.com). Never post credentials, private site content or sensitive logs in public issues.

The hosted service is required for account linking and MCP task execution. Authorized work exchanges relevant data with MiraQlum and the chosen AI client. Review the [external-service disclosure](connector/miraqlum-operator/readme.txt), [Terms](https://operator.miraqlum.com/terms-of-service/), [Privacy](https://operator.miraqlum.com/privacy-notice/) and [DPA](https://operator.miraqlum.com/data-processing-agreement/).

[English product roadmap](https://operator.miraqlum.com/roadmap/) Â· [Magyar fejlĹ‘dĂ©si tĂ©rkĂ©p](https://operator.miraqlum.com/fejlodesi-terkep/)

<sub>Independent public Connector Â· GPL-2.0-or-later Â· WordPress MCP Â· MiraQlum Operator</sub>
