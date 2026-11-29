# MiraQlum Operator — architecture and MCP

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

One MiraQlum MCP connection exposes a stable control surface; site-specific capability discovery determines the currently supported actions. Discovery alone does not authorize a write. The service cannot increase the local grant. An accepted job can continue independently of the originating AI chat; unaccepted planning still requires client coordination. Unknown results must be reconciled before retrying.

The Connector is distributed under GPL-2.0-or-later. The separate hosted service is required and is not part of the public source release. No arbitrary PHP, SQL, shell or unrestricted REST executor is offered through this connection.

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
