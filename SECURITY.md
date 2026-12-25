# Security policy

Please report suspected vulnerabilities privately to **support@operator.miraqlum.com** with subject **Security report — MiraQlum Operator**. Do not open a public issue containing exploit details, credentials or private site data.

Include the affected Connector version, a minimal reproduction, impact and sanitized evidence. Do not test against someone else's website or access data you are not authorized to see. We will assess the report and coordinate any required fix/disclosure; this policy does not promise a bounty or a fixed response time.

Use the [latest stable release](https://github.com/miraqlum/miraqlum-operator/releases/latest) for supported deployments. Historical tags remain available for comparison, not as a promise that every older version receives fixes. The hosted service and optional providers have separate release cycles.

To revoke a site's delegated access, use **MiraQlum > Connection** in that site's WordPress admin. If Disconnect reports server-side cleanup as pending, keep the plugin installed while its retry completes or contact support. A pending cleanup message is not a confirmed server-side revocation.

The public [security architecture](docs/security-architecture.md) explains the local permission boundary and its limits. Source availability and release checks are not a security certification or a guarantee that third-party software is safe.
