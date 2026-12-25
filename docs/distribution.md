# Distribution and updates

You can install MiraQlum Operator from the WordPress Plugin Directory. In WordPress, open **Plugins → Add New**, search for **MiraQlum Operator**, then install and activate it. WordPress handles Directory updates through its native plugin tools. GitHub Releases supplies the original named ZIP for manual installation. [WordPress Plugin Directory](https://wordpress.org/plugins/miraqlum-operator/) · [GitHub release](https://github.com/miraqlum/miraqlum-operator/releases/tag/v1.3.42)

The optional free MiraQlum Operator Extra add-on has its own GitHub releases and WordPress update channel. For supported maintenance or website code tasks, install the named Extra ZIP on the already connected site, then choose its permissions under **MiraQlum → Extra**. [Extra repository](https://github.com/miraqlum/miraqlum-operator-extra) · [Download the Extra ZIP](https://github.com/miraqlum/miraqlum-operator-extra/releases/latest/download/miraqlum-operator-extra.zip)

## Publish a release

1. Publish a stable GitHub Release from its matching version tag, such as `v1.3.42`. Attach the named plugin ZIP, `SHA256SUMS.txt` and `release-manifest.json`. These files identify the exact package and its contents. [Release preparation](releases.md)
2. Publishing the latest stable release starts **Publish to WordPress.org**. The workflow compares the package checksum, manifest and every plugin file with the tagged source. It also checks the plugin version, public channel and readme stable tag before uploading. For the first transfer of an existing release or a retry, open the workflow in Actions, choose **Run workflow** on the default branch and enter the same latest stable tag. [Publication workflow](../.github/workflows/wordpress-org.yml)
3. The workflow publishes the plugin files to SVN `trunk/` and `tags/<version>/`. Directory artwork from `.wordpress-org/` goes to SVN `assets/`, outside the installed plugin. The workflow verifies the exported files at the resulting revision. A retry checks any existing tag and stops on a mismatch. When the deployed files and artwork already match, there is nothing to commit. [Public SVN repository](https://plugins.svn.wordpress.org/miraqlum-operator/)
4. If WordPress.org requests Release Confirmation, a plugin committer follows the emailed link and confirms that version in Release Management. Check the Directory listing after processing, download its ZIP and compare the extracted file paths and hashes with the release manifest. WordPress.org creates its own ZIP, so its archive hash may differ from the original GitHub asset. [WordPress.org release confirmation](https://developer.wordpress.org/plugins/wordpress-org/release-confirmation-emails/) · [Plugin Directory](https://wordpress.org/plugins/miraqlum-operator/)

## SourceForge mirror

SourceForge imports the published GitHub release. After the import, check the version folder and default download target, then compare the downloaded named ZIP with the GitHub SHA-256. If a mirror blocks a download, only its displayed checksum can be verified. [SourceForge files](https://sourceforge.net/projects/miraqlum-operator/files/)

## MCP Registry

The existing MCP Registry publication remains version **1.3.23**; the Connector download is **1.3.42**. These versions describe separate release records. The repository's `server.json` continues to reflect the published Registry metadata. The existing Registry workflow performs read-only verification and does not publish a new entry. No Registry update is part of this Connector release.

## Repository boundaries

| Location | Role |
|---|---|
| `miraqlum/miraqlum-operator` | Public Connector source, user documentation, release notes and installable assets |
| `miraqlum/miraqlum` | Existing organization/profile introduction pointing users to the product repository |
| Private development/service repositories | Gateway internals, credentials, deployment settings, private fixtures and operational evidence |

Only the public Connector and publication documents belong here. No DEV build, customer data, OAuth credential, internal receipt, proprietary service code or review correspondence is published.
