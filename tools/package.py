"""Verify the original release ZIP or rebuild its exact manifest-bound bytes.

Python standard library only. Use the named GitHub Release ZIP to install.
"""
import argparse
import hashlib
import io
import json
from pathlib import Path, PurePosixPath
import zipfile

ROOT = Path(__file__).resolve().parents[1]
manifest = json.loads((ROOT / 'release-manifest.json').read_text(encoding='utf-8-sig'))
expected = {item['path']: item for item in manifest['files']}
if len(expected) != len(manifest['files']):
    raise SystemExit('Duplicate manifest file')
for name in expected:
    p = PurePosixPath(name)
    if p.is_absolute() or '..' in p.parts or '\\' in name or p.parts[0] != 'miraqlum-operator':
        raise SystemExit('Invalid manifest path: ' + name)

parser = argparse.ArgumentParser(description=__doc__)
mode = parser.add_mutually_exclusive_group(required=True)
mode.add_argument('--verify', type=Path, help='Verify original ZIP checksum and all source/archive files')
mode.add_argument('--build', type=Path, help='Rebuild only if the result matches the original release checksum')
args = parser.parse_args()
digest = lambda body: hashlib.sha256(body).hexdigest()

actual = {p.relative_to(ROOT / 'connector').as_posix()
          for p in (ROOT / 'connector/miraqlum-operator').rglob('*') if p.is_file()}
if actual != set(expected):
    raise SystemExit('Unexpected or missing Connector source file')
source = {}
for name, item in expected.items():
    file = ROOT / 'connector' / name
    if file.is_symlink():
        raise SystemExit('Do not package symlinks: ' + name)
    body = file.read_bytes()
    if len(body) != item['bytes'] or digest(body) != item['sha256']:
        raise SystemExit('Source mismatch: ' + name)
    source[name] = body

if args.build:
    profile = manifest['zip_metadata']
    stream = io.BytesIO()
    with zipfile.ZipFile(stream, 'w', compression=profile['compress_type'],
                         compresslevel=profile['compression_level']) as output:
        for name in sorted(source):
            info = zipfile.ZipInfo(name, tuple(profile['date_time']))
            for key in ('compress_type', 'create_system', 'create_version', 'extract_version',
                        'external_attr', 'internal_attr', 'flag_bits'):
                setattr(info, key, profile[key])
            info.extra = b''
            info.comment = b''
            output.writestr(info, source[name], compresslevel=profile['compression_level'])
    blob = stream.getvalue()
    if len(blob) != manifest['artifact_bytes'] or digest(blob) != manifest['artifact_sha256']:
        raise SystemExit('This ZIP compressor did not reproduce the original checksum. '
                         'No output was written; use the original named release ZIP.')
    if args.build.resolve().is_relative_to((ROOT / 'connector').resolve()):
        raise SystemExit('Build outside the Connector source directory')
    if args.build.exists() and args.build.read_bytes() != blob:
        raise SystemExit('Refusing to overwrite a different existing file')
    args.build.parent.mkdir(parents=True, exist_ok=True)
    if not args.build.exists():
        args.build.write_bytes(blob)
    archive = args.build
else:
    archive = args.verify
    blob = archive.read_bytes()

if len(blob) != manifest['artifact_bytes'] or digest(blob) != manifest['artifact_sha256']:
    raise SystemExit('Original release ZIP checksum or byte length mismatch')
with zipfile.ZipFile(io.BytesIO(blob)) as package:
    names = [item.filename for item in package.infolist() if not item.is_dir()]
    if len(names) != len(set(names)) or set(names) != set(expected):
        raise SystemExit('Unexpected, duplicate or missing archive files')
    for name, item in expected.items():
        body = package.read(name)
        if len(body) != item['bytes'] or digest(body) != item['sha256']:
            raise SystemExit('Archive mismatch: ' + name)

print('PASS: original ZIP checksum and all', len(expected), 'source/archive files match')
print('SHA256', digest(blob))
