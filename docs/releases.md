# Release process

## Release 1.3.22

Tag `v1.3.22` identifies the public source imported from the frozen release. Install **miraqlum-operator-1.3.22.zip**, not the automatic Source code archive.

Original ZIP SHA-256:

`ed0d1883f41c6dfcd04918119a365ba7f5b7d12d8e6d8866e837dc31ec81d3f8`

The manifest records the hash of each of the 26 shipped files. The original release ZIP predates this repository; its source provenance is Connector commit `ef7027dae30835934d492dd989d4b0e686b9a3f8`. This is provenance, not a claim that the private development repository or its history is published.

## Maintainer checklist

1. Review only intended public source and disclosures; never publish the service worktree or internal evidence wholesale.
2. Update the plugin version, profile version, readme stable tag, changelog and release manifest together for a code release.
3. Run the relevant native/security checks, Plugin Check, Readme Validator and focused PHP debug checks for changed code. Documentation-only publication does not imply a new runtime test pass.
4. Build from the exact reviewed `connector/miraqlum-operator` tree. `python tools/package.py --verify path/to/plugin.zip` checks archive contents against the manifest. `--build output.zip` can produce a package from the same file set.
5. Commit source and documentation; create the matching version tag. Publish the named installable ZIP, `SHA256SUMS.txt` and `release-manifest.json` on that tag's GitHub Release.
6. Download the published asset without authentication and compare SHA-256 and file manifest. Check the README download and setup journey.
7. Keep a release immutable in practice: do not replace assets or move an existing version tag. Publish a corrected version if code/package contents change.

Rebuilding the same files with another ZIP tool can change archive bytes and compression metadata. Content equivalence is distinct from the original archive checksum; never claim byte-reproducibility without checking it. The initial release asset is the untouched original ZIP.

For an exact checkout of the initial tag on Windows, disable automatic line-ending conversion: `git -c core.autocrlf=false clone --branch v1.3.22 https://github.com/miraqlum/miraqlum-operator.git`. The initial tag predates the repository-level line-ending rule. Current main uses `.gitattributes` to preserve Connector bytes. A manifest failure after a CRLF-converting checkout is not proof that the release asset changed; use a byte-preserving checkout and verify again.

No automated publishing service or new production infrastructure is required. A code rollback must account for WordPress/provider database changes; downloading an old ZIP does not reverse those changes.
