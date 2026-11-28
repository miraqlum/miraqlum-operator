"""Verify or package the exact Connector file set. Python standard library only."""
import argparse
import hashlib
import json
from pathlib import Path
import zipfile

ROOT = Path(__file__).resolve().parents[1]
manifest = json.loads((ROOT / 'release-manifest.json').read_text(encoding='utf-8-sig'))
expected = {item['path']: item['sha256'] for item in manifest['files']}
parser = argparse.ArgumentParser(description=__doc__)
mode = parser.add_mutually_exclusive_group(required=True)
mode.add_argument('--verify', type=Path, help='Compare an existing ZIP with the manifest')
mode.add_argument('--build', type=Path, help='Build a ZIP from the verified source file set')
args = parser.parse_args()

for name, digest in expected.items():
    data = (ROOT / 'connector' / name).read_bytes()
    if hashlib.sha256(data).hexdigest() != digest:
        raise SystemExit('Source mismatch: ' + name)

archive = args.verify or args.build
if args.build:
    archive.parent.mkdir(parents=True, exist_ok=True)
    with zipfile.ZipFile(archive, 'w', zipfile.ZIP_DEFLATED) as output:
        for name in sorted(expected):
            output.writestr(name, (ROOT / 'connector' / name).read_bytes())

with zipfile.ZipFile(archive) as package:
    names = [item.filename for item in package.infolist() if not item.is_dir()]
    if len(names) != len(set(names)) or set(names) != set(expected):
        raise SystemExit('Unexpected, duplicate or missing archive files')
    for name, digest in expected.items():
        if hashlib.sha256(package.read(name)).hexdigest() != digest:
            raise SystemExit('Archive mismatch: ' + name)

print('PASS: source and ZIP match all', len(expected), 'manifest files')
print('SHA256', hashlib.sha256(archive.read_bytes()).hexdigest())
