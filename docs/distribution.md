# Distribution and future updates

## Current distribution

GitHub Releases hosts the named public Connector ZIP. The website can link directly to the release asset or release page. Installation and compatible updates are manual WordPress ZIP uploads. The current **1.3.29** public plugin has no GitHub updater or independent Update URI.

The named 1.3.29 asset preserves the exact frozen public ZIP and matches the public source and release manifest. No review-only variant, hidden feature or alternate execution path is introduced. GitHub distribution does not claim WordPress.org approval or Directory availability. Earlier tags and assets remain unchanged as historical release records. They are not promoted as alternatives for bypassing the current non-administrative product scope.

The existing MCP Registry publication remains version **1.3.23**; the Connector download is **1.3.29**. These versions describe separate release records. The repository's `server.json` continues to reflect the published Registry metadata. The existing Registry workflow performs read-only verification and does not publish a new entry. No Registry update is part of this Connector release.

## Smallest future self-distributed update model — proposal, not implemented

Use the existing native WordPress update mechanism, not another installer or background engine. A future independently distributed build can declare its own stable `Update URI` on the MiraQlum domain and supply native update metadata through the matching WordPress update hook. Metadata would identify the plugin basename, version, requirements and named release package. WordPress remains responsible for installation and the administrator's update preferences remain effective.

Keep the package, tag and checksum together. A small public HTTPS metadata document on existing hosting is sufficient; no continuous synchronization service is needed. Do not ship this proposal until the channel identity, native update behavior and transition have been explicitly implemented and tested.

## Future WordPress.org channel

If accepted, directory installations should receive WordPress.org updates. Do not force them onto GitHub or hijack Core's update source. A directory build must not silently gain the self-distribution updater. Keep an explicit channel distinction and accurate release provenance if separate artifacts become necessary.

Do not invent permanent separate plugins now. Keep the normal plugin identity and settings stable; decide the exact transition with a tested migration once both channels exist. Never switch channels implicitly based on remote service policy, a token, or a later activation.

## Repository boundaries

| Location | Role |
|---|---|
| `miraqlum/miraqlum-operator` | Public Connector source, user documentation, release notes and installable assets |
| `miraqlum/miraqlum` | Existing organization/profile introduction pointing users to the product repository |
| Private development/service repositories | Gateway internals, credentials, deployment settings, private fixtures and operational evidence |

Only the public Connector and publication documents belong here. No DEV build, customer data, OAuth credential, internal receipt, proprietary service code or review correspondence is published.

References: [GitHub releases](https://docs.github.com/en/repositories/releasing-projects-on-github/about-releases), [WordPress native update check](https://developer.wordpress.org/reference/functions/wp_update_plugins/), [Update URI header](https://make.wordpress.org/core/2021/06/29/introducing-update-uri-plugin-header-in-wordpress-5-8/).
