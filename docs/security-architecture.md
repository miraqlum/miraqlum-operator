# Security and privacy

This describes public Connector **1.3.40** and its connection to the separately operated MiraQlum service.

The Connector is a site-side boundary for the hosted MiraQlum service. A WordPress administrator chooses the local delegation. Signed requests are checked against the current site, channel, actor, grant generation, operation and target; native WordPress permissions still apply.

The Connector-only credential is not a WordPress Application Password and does not authenticate to wp-admin, Core REST or XML-RPC. The delegated channel cannot change WordPress users, roles, credentials or its own local grant. Remote plugin/theme administration is not part of 1.3.40. Software inventory and update checks are read-only; software changes are performed locally in WordPress.

Write tasks require bounded acceptance. Qualified native reads may use the existing direct-read path with current local authorization, native permissions and accounting. Results are checked through native readback and durable receipts. Unknown outcomes must be reported and verified before retry; a network error alone does not establish whether a write occurred. A test-draft request requires both connection-management permission and the post type's native creation capability, including when invoked internally.

Local access is revoked independently of remote cleanup. The Connection screen distinguishes confirmed cleanup from unresolved or locally closed states; follow its recovery guidance before removing the plugin. Local revocation blocks subsequent authorized requests; it does not interrupt WordPress/PHP work already in progress.

This is not a sandbox for trusted installed PHP. A compromised service could misuse the scope already delegated until revoked. The non-administrative scope removes remote software changes from this release. It does not make the entire connected site or trusted third-party PHP a sandbox.

Service-portal content may contain fixed first-party frontend scripts with bundled Subresource Integrity hashes. The Connector preserves existing embeds only within the same target, field and pre-existing occurrence count; a supplied marker or exact tag alone does not authorize another script occurrence. Existing local design preservation does not grant permission to add arbitrary scripts or stylesheets. Normal content remains subject to native WordPress filtering; the Connector does not install a global pre-KSES masking override. See the shipped [service disclosure](../connector/miraqlum-operator/readme.txt) for the asset URLs and browser-request timing.

Native editor operations can invalidate derived caches as part of saving. Compatibility handling is limited to the supported effects; it does not grant a general settings writer or permission to delete unrelated options. An operation's name or discovery result alone does not establish that its effects are authorized. Dynamic Core read qualification preserves the existing content and non-sensitive settings scopes; it does not silently grant user/role access or sensitive setting reads. Unknown provider callbacks do not become trusted merely by declaring a read-only annotation.

Installing/activating alone does not connect the site. After authorized connection, site/connection identifiers, endpoint information and a Connector-only credential are exchanged with the service over HTTPS. Requested tasks exchange relevant data with MiraQlum and the chosen AI provider. Task data may contain personal information. See the full [external-service disclosure](../connector/miraqlum-operator/readme.txt) and [Privacy Notice](https://operator.miraqlum.com/privacy-notice/).

[Private vulnerability reporting](../SECURITY.md) · [Terms](https://operator.miraqlum.com/terms-of-service/) · [DPA](https://operator.miraqlum.com/data-processing-agreement/)
