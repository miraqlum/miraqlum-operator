# MiraQlum Operator — architecture and MCP

Public Connector: **1.3.27**. Hosted Gateway: **0.15.33**, with a separate release cycle.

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

A prepared task binds the requested operation and target before acceptance. Accepted work runs through the shared durable job lifecycle and native WordPress checks. It can continue independently of the originating chat; unaccepted planning still requires client coordination. Results distinguish verified completion from failed or unresolved work. An unknown outcome must be read back before retrying because the native operation may already have taken effect.

The Connector is distributed under GPL-2.0-or-later. The separate hosted service is required and is not part of the public source release. No arbitrary PHP, SQL, shell or unrestricted REST executor is offered through this connection.

## Native editing and local control

Supported content and design operations use WordPress and installed providers' native data, permissions and validation. Elementor remains natively editable; it requires compatible native capabilities and enabled Elementor MCP access. The Connector does not provide a general custom-code insertion endpoint. Existing locally stored design and service embeds are preserved only within their actual target and field during supported edits.

An administrator delegates content/design/SEO and, optionally, maintenance of eligible installed software. Maintenance exclusions and Connector protection remain in force. New plugins and themes are installed locally by the owner. Bulk Allow selection changes the local plugin choices, including rows hidden by search; exclusions, themes and permission modes are unaffected. Saving remains an explicit local action.

Disconnect revokes local access immediately. If server-side cleanup cannot be confirmed, the plugin shows a pending state and retains retry information rather than reporting completion. Keep it installed until cleanup is confirmed; reconnect retries that cleanup first.

## Integration and evaluation

- MCP endpoint: `https://mcp.miraqlum-operator.com/mcp`.
- [Setup and requirements](getting-started.md)
- [Local authority and threat boundary](security-architecture.md)
- [Public Connector source](../connector/miraqlum-operator/)
- [Release integrity](releases.md)
- [Supported workflows](../README.md#what-you-can-do)
- [Public product evolution](https://operator.miraqlum.com/roadmap/)
- [Service disclosures](../connector/miraqlum-operator/readme.txt)

Specific verified workflows demonstrate adaptive correction and reuse of technical solutions without increasing privileges. They do not establish universal compatibility, a sandbox for installed third-party PHP, or autonomous modification of the Connector source.

For account-specific usage, use the authorized live service; public documentation cannot determine a user's available balance or site permissions.
