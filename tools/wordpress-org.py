"""Publish the public GitHub release contents to the MiraQlum WordPress.org repository."""

import hashlib
import json
import os
from pathlib import Path, PurePosixPath
import re
import shutil
import subprocess
import sys
import tempfile
import zipfile


SLUG = "miraqlum-operator"
SOURCE = f"connector/{SLUG}"
SVN_URL = f"https://plugins.svn.wordpress.org/{SLUG}"
PUBLIC_REPO = f"https://github.com/miraqlum/{SLUG}"
VERSION = r"(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)\.(?:0|[1-9]\d*)"
IMAGE = re.compile(r"(?:icon-(?:128x128|256x256)|banner-(?:772x250|1544x500)|screenshot-[1-9]\d*)\.(?:png|jpg)")


def require(condition, message):
    if not condition:
        raise ValueError(message)


def version_of(tag):
    require(re.fullmatch("v" + VERSION, tag, re.ASCII), "Expected a stable vMAJOR.MINOR.PATCH tag")
    return tag[1:]


def digest(data):
    return hashlib.sha256(data).hexdigest()


def files(root):
    result = {}
    for folder, dirs, names in os.walk(root):
        dirs[:] = [d for d in dirs if d != ".svn"]
        for name in dirs + names:
            require(not (Path(folder) / name).is_symlink(), "Unexpected symbolic link")
        for name in names:
            path = Path(folder) / name
            result[path.relative_to(root).as_posix()] = path
    return result


def hashes(root):
    return {name: digest(path.read_bytes()) for name, path in files(root).items()}


def git(*args):
    return subprocess.check_output(["git", *args])


def verify(tag, release, output):
    version = version_of(tag)
    artifact = f"{SLUG}-{version}.zip"
    tagged = f"refs/tags/{tag}"
    manifest_bytes = (release / "release-manifest.json").read_bytes()
    require(manifest_bytes == git("show", f"{tagged}:release-manifest.json"), "Release manifest differs from Git tag")
    m = json.loads(manifest_bytes)
    expected = dict(version=version, tag=tag, source_ref=tag, artifact=artifact,
                    source_repository=PUBLIC_REPO, source_directory=SOURCE)
    require(all(m.get(k) == v for k, v in expected.items()), "Unexpected release manifest identity")
    package = release / artifact
    require(package.stat().st_size == m["artifact_bytes"], "ZIP byte count mismatch")
    checksum = digest(package.read_bytes())
    require(checksum == m["artifact_sha256"], "ZIP SHA-256 mismatch")
    sums = (release / "SHA256SUMS.txt").read_text(encoding="utf-8").splitlines()
    require(sums == [f"{checksum}  {artifact}"], "Checksum asset differs from the release")

    tree = {}
    for record in git("ls-tree", "-r", "-z", f"{tagged}:{SOURCE}").split(b"\0"):
        if record:
            obj, path = record.decode().split("\t", 1)
            mode, kind, oid = obj.split()
            require(kind == "blob" and mode in {"100644", "100755"}, "Unexpected Git entry type")
            tree[f"{SLUG}/{path}"] = oid
    manifest = {f["path"]: f for f in m["files"]}
    require(len(manifest) == len(m["files"]) and manifest.keys() == tree.keys(), "Git/manifest inventory mismatch")
    output.mkdir()
    with zipfile.ZipFile(package) as archive:
        names = archive.namelist()
        require(len(names) == len(set(names)) and set(names) == tree.keys(), "ZIP inventory mismatch")
        for name in names:
            parts = name.split("/")
            require(parts[0] == SLUG and len(parts) > 1 and
                    all(re.fullmatch(r"[a-zA-Z0-9_.-]+", p) and p.lower() not in {".", "..", ".svn", ".git"}
                        for p in parts), "Invalid release path")
            data = archive.read(name)
            record = manifest[name]
            require(len(data) == record["bytes"] and digest(data) == record["sha256"], f"Manifest mismatch for {name}")
            blob = git("cat-file", "blob", tree[name])
            require(blob == data, f"Tagged source mismatch for {name}")
            path = output.joinpath(*parts[1:])
            path.parent.mkdir(parents=True, exist_ok=True)
            path.write_bytes(data)
    main = (output / f"{SLUG}.php").read_text(encoding="utf-8")
    readme = (output / "readme.txt").read_text(encoding="utf-8")
    profile = (output / "channel-profile.php").read_text(encoding="utf-8")
    require(re.search(r"(?mi)^[ \t/*#]*Version:[ \t]*" + re.escape(version) + r"[ \t]*$", main), "Plugin header mismatch")
    require(re.search(r"(?mi)^Stable tag:[ \t]*" + re.escape(version) + r"[ \t]*$", readme), "Stable tag mismatch")
    require(re.search(r"'channel'\s*=>\s*'prod'", profile), "Expected the public channel")
    print(f"Verified {artifact}: {checksum}, {len(manifest)} files")


def svn(*args, password=None):
    command = ["svn", *map(str, args), "--non-interactive", "--no-auth-cache"]
    if password is not None:
        command.extend(["--username", "miraqlum", "--password-from-stdin"])
    return subprocess.check_output(command, input=(password + "\n").encode() if password is not None else None)


def mirror_trunk(source, trunk):
    desired = files(source)
    # Remove obsolete versioned paths, including a file replaced by a directory or vice versa.
    parents = {parent.as_posix() for name in desired for parent in PurePosixPath(name).parents}
    for folder, dirs, names in os.walk(trunk):
        dirs[:] = [d for d in dirs if d != ".svn"]
        for name in (dirs + names):
            path = Path(folder) / name
            relative = path.relative_to(trunk).as_posix()
            require(not path.is_symlink(), "Unexpected symlink in trunk")
            if (path.is_dir() and relative not in parents) or (path.is_file() and relative not in desired):
                svn("delete", path)
                if name in dirs:
                    dirs.remove(name)
    for name, src in desired.items():
        dest = trunk / name
        dest.parent.mkdir(parents=True, exist_ok=True)
        if not dest.exists() or src.read_bytes() != dest.read_bytes():
            shutil.copyfile(src, dest)
    svn("add", "--force", "--no-ignore", "--no-auto-props", trunk)


def export_matches(url, revision, path, expected):
    svn("export", "--ignore-externals", "-q", f"{url}@{revision}", path)
    require(hashes(path) == expected, f"SVN tree mismatch for {url}")


def publish(tag, source, images, *, url=SVN_URL, password=None):
    version = version_of(tag)
    expected = hashes(source)
    require("readme.txt" in expected and f"{SLUG}.php" in expected, "Missing verified plugin files")
    assets = files(images)
    require(assets and all(IMAGE.fullmatch(name) for name in assets), "Expected Directory PNG/JPG images in .wordpress-org")
    with tempfile.TemporaryDirectory() as temp:
        work = Path(temp)
        wc = work / "wc"
        revision = svn("info", "--show-item", "revision", url).decode().strip()
        svn("checkout", "--ignore-externals", "--depth", "immediates", "-q", f"{url}@{revision}", wc)
        for folder in ("trunk", "tags", "assets"):
            path = wc / folder
            if path.exists():
                depth = "immediates" if folder == "tags" else "infinity"
                svn("update", "--ignore-externals", "--set-depth", depth, "-r", revision, path)
            else:
                svn("mkdir", path)
        target = wc / "tags" / version
        trunk = wc / "trunk"
        earlier = [p.name for p in target.parent.iterdir() if re.fullmatch(r"\d+(?:\.\d+)*", p.name)]
        if (trunk / "readme.txt").exists():
            header = re.search(r"(?mi)^Stable tag:[ \t]*(\d+(?:\.\d+)*)[ \t]*$", (trunk / "readme.txt").read_text(encoding="utf-8"))
            if header:
                earlier.append(header[1])
        numeric = lambda v: tuple(int(n) for n in v.split("."))
        require(all(numeric(v) <= numeric(version) for v in earlier), "A newer SVN version already exists")
        if target.exists():
            export_matches(f"{url}/tags/{version}", revision, work / "existing-tag", expected)
            require(hashes(trunk) == expected, "Existing tag matches but trunk has drifted")
        else:
            mirror_trunk(source, trunk)
            svn("copy", trunk, target)

        for name, src in assets.items():
            path = wc / "assets" / name
            require(not path.is_symlink(), "Unexpected symlink in Directory assets")
            if not path.exists() or path.read_bytes() != src.read_bytes():
                shutil.copyfile(src, path)
            svn("add", "--force", "--no-auto-props", path)
            svn("propset", "svn:mime-type", "image/png" if name.endswith(".png") else "image/jpeg", path)
        if svn("status", "-q", wc).strip():
            result = svn("commit", wc, "-m", f"Publish MiraQlum Operator {version} from its verified GitHub release.",
                         password=password)
            print(result.decode(errors="replace").strip())
            # Use this transaction's revision even if another repository commit lands immediately afterwards.
            match = re.search(rb"Committed revision (\d+)\.", result)
            require(match, "Could not read committed revision; check SVN before retrying")
            revision = match[1].decode()
        else:
            print("The verified release is already present; no commit needed.")
        for branch in ("trunk", f"tags/{version}"):
            export_matches(f"{url}/{branch}", revision, work / branch.replace("/", "-"), expected)
        exported = work / "directory-assets"
        svn("export", "--ignore-externals", "-q", f"{url}/assets@{revision}", exported)
        require(all((exported / n).read_bytes() == p.read_bytes() for n, p in assets.items()), "Directory image mismatch")
        print(f"Verified SVN r{revision}: trunk, tags/{version}, and {len(assets)} Directory images.")
        print("Directory processing and any enabled WordPress.org Release Confirmation follow the SVN commit.")


if __name__ == "__main__":
    operation, tag, src, dest = sys.argv[1:]
    if operation == "verify":
        verify(tag, Path(src), Path(dest))
    elif operation == "publish":
        password = os.environ.pop("SVN_PASSWORD", "")
        require(password, "Missing SVN_PASSWORD in the wordpress-org environment")
        publish(tag, Path(src), Path(dest), password=password)
    else:
        raise SystemExit("Expected verify or publish")
