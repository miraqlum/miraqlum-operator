# MiraQlum Operator — architecture and MCP

Public Connector: **1.3.40**. Hosted service observed on 16 December 2026: **0.15.60**. Its release cycle is separate from the Connector.

## Components and responsibilities

| Component | Responsibility |
| --- | --- |
| AI client | Captures user intent and coordinates supported MCP requests. |
| Hosted MiraQlum service | Account and site isolation, capability discovery, planning, task acceptance, durable execution, verification and usage. |
| WordPress Connector | Authenticates scoped requests and enforces locally delegated authority and native permissions. |
| WordPress and installed providers | Own the actual content, settings, editor data and supported native operations. |

```mermaid
flowchart TD
  A["User intent / AI client"] --> B["Discover supported site capabilities"]
  B --> C["Prepare bounded task"]
  C --> D["Accept authorized work"]
  D --> E["Durable execution"]
  E --> F["WordPress-local authority"]
  F --> G["Native operation"]
  G --> H["Authoritative readback"]
  H --> I["Report verified or unresolved outcome"]
```

One MiraQlum MCP connection exposes nine stable tools; discovery identifies the native capabilities currently available on the connected site. Installed plugins, native schemas and local permissions determine what can actually run. Discovery and learned technical knowledge do not authorize a write or increase the local grant.

For a qualified bounded native read, the current client schema may expose a direct read through the existing execution and accounting mechanism; no separate write authorization is created. Writes use preparation and acceptance. A prepared task binds the requested operation and target before acceptance. Accepted work runs through the shared durable job lifecycle and native WordPress checks. It can continue independently of the originating chat; unaccepted planning still requires client coordination. Results distinguish verified completion from failed or unresolved work. An unknown outcome must be read back before retrying because the native operation may already have taken effect.

The Connector is distributed under GPL-2.0-or-later. The separate hosted service is required and is not part of the public source release. No arbitrary PHP, SQL, shell or unrestricted REST executor is offered through this connection.

## Native editing and local control

Supported content and design operations use WordPress and installed providers' native data, permissions and validation. Elementor remains natively editable; it requires compatible native capabilities and enabled Elementor MCP access. The Connector does not provide a general custom-code insertion endpoint. Existing locally stored design and service embeds are preserved only within their actual target and field during supported edits.

An administrator delegates supported non-administrative content, design, SEO and content-data operations. Software inventory and update information remain read-only. Remote plugin/theme installation, activation, deactivation, update, rollback, switching and deletion are not part of this release. Manage software locally in WordPress. Discovery or learned knowledge cannot enable a removed writer.

Local access is revoked independently of remote cleanup. The Connection screen distinguishes confirmed cleanup from unresolved or locally closed states; follow its recovery guidance before removing the plugin.

## Integration and evaluation

- MCP endpoint: `https://mcp.miraqlum-operator.com/mcp`.
- [Setup and requirements](getting-started.md)
- [Local authority and threat boundary](security-architecture.md)
- [Public Connector source](../connector/miraqlum-operator/)
- [Release integrity](releases.md)
- [Supported workflows](../README.md#what-you-can-do)
- [Public product evolution](https://operator.miraqlum.com/roadmap/)
- [Service disclosures](../connector/miraqlum-operator/readme.txt)

Supported native Core reads are qualified from actual callback provenance, native schemas, local content scopes and non-sensitive settings rules. A read-only descriptor alone does not qualify arbitrary installed PHP. Other providers still need an applicable local effect, target and verification contract; discovery is not authorization.

Specific verified workflows demonstrate adaptive correction, learning and reuse of compatible verified technical solutions without increasing privileges. Reuse can avoid a new internal model call for a supported known workflow; it does not mean every task is self-learning or that every provider is supported. They do not establish universal compatibility, a sandbox for installed third-party PHP, or autonomous modification of the Connector source.

For account-specific usage, use the authorized live service; public documentation cannot determine a user's available balance or site permissions.
