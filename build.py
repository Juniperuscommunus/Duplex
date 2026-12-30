"""Build the standalone plugin. No private device files or firmware are collected."""
from pathlib import Path
import argparse, concurrent.futures, gzip, hashlib, io, os, re, shutil, subprocess, sys, tarfile, tempfile, zipfile
import xml.etree.ElementTree as ET

ROOT = Path(__file__).resolve().parent
PLUGIN = ROOT / 'plugin'

def run(args, **kw):
    result = subprocess.run([str(x) for x in args], capture_output=True, **kw)
    if result.returncode:
        raise RuntimeError(result.stdout.decode('utf-8', 'replace') + result.stderr.decode('utf-8', 'replace'))
    return result.stdout.decode('utf-8', 'replace')

def verify(php):
    files = list(PLUGIN.rglob('*.php'))
    with concurrent.futures.ThreadPoolExecutor(max_workers=8) as pool:
        list(pool.map(lambda p: run([php, '-n', '-l', p]), files))
    temporary = tempfile.TemporaryDirectory(prefix='duplex-tests-') if os.name == 'nt' else None
    test_plugin = Path(temporary.name) / 'plugin' if temporary else PLUGIN
    if temporary:
        shutil.copytree(PLUGIN, test_plugin)
    for test in sorted((ROOT / 'tests').glob('test_*.php')):
        env = os.environ.copy()
        env['DUPLEX_LINT_PHP'] = str(Path(php).resolve()) if Path(php).is_file() else (shutil.which(php) or php)
        test_php = [php, '-n', '-d', 'extension=' + str(Path(php).parent / 'ext' / 'php_mbstring.dll'), '-d', 'auto_prepend_file=' + str(ROOT / 'tests' / 'host_sdk.php')] if os.name == 'nt' else [php]
        print(run(test_php + [test, test_plugin], env=env), end='')
        if test.name == 'test_lifecycle.php' and os.name != 'nt':
            for point in ['prepared', 'retired', 'installed']:
                print(run(test_php + [test, PLUGIN, point], env=env), end='')
    if temporary:
        temporary.cleanup()
    manifest = ET.parse(PLUGIN / 'dune_plugin.xml').getroot()
    assert manifest.findtext('name') == 'duplex'
    assert manifest.findtext('./entry_points/entry_point/parent_media_url') == 'setup://applications'
    assert manifest.findtext('./entry_points/entry_point/icon_url') == 'plugin_file://icons/cover-transparent.png'
    assert manifest.findtext('./entry_points/entry_point/badge_icon_url') == 'plugin_file://icons/plugin.png'
    assert manifest.findtext('./entry_points/entry_point/override_default_badge') == 'yes'
    assert manifest.find('./params/movie_suppliers') is None
    for p in PLUGIN.rglob('*'):
        if not p.is_file():
            continue
        assert p.name not in {'kinopoisk.json', 'tmdb.json', 'sources.json', 'access.json', 'state.json', 'native-index.json'}
        if p.suffix in {'.php', '.json', '.xml', '.sh'}:
            text = p.read_text(encoding='utf-8-sig')
            # One published, shared read-only metadata configuration is public.
            public_metadata = 'https://aiometadata.kompotik.com/stremio/e3778c33-0d0e-4d2e-a4db-a817b2d506f4/meta/movie/'
            scanned = text.replace(public_metadata, 'PUBLIC_METADATA_CONFIG') if p.name == 'a2_source.php' else text
            assert not re.search(r'[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}', scanned, re.I), f'Credential-like literal: {p}'
            assert 'protected-api.com' not in text and 'aiometadata.elfhosted.com' not in text
    print(f'PHP syntax: {len(files)} files; manifest and public-package checks passed')
    for p in [ROOT / 'README.md', ROOT / 'NOTICE.md', ROOT / 'LICENSE', *PLUGIN.rglob('*')]:
        if p.is_file() and (p.suffix in {'.php', '.json', '.xml', '.sh', '.md', '.txt'} or p.name == 'LICENSE'):
            text = p.read_text(encoding='utf-8-sig')
            assert not re.search(r'(?i)[a-z]:[\\/](?:Users|Documents and Settings)[\\/]|/Users/|/home/[^/\s]+/', text), f'Personal workstation path in {p.name}'

def native(go):
    src = ROOT / 'native/a2_image'
    env = os.environ.copy()
    env.update(GO111MODULE='off', CGO_ENABLED='0')
    print(run([go, 'test', '-v', 'main.go', 'main_test.go'], cwd=src, env=env), end='')
    for arch in ['arm', 'arm64']:
        target = env.copy()
        target.update(GOOS='linux', GOARCH=arch, GOARM='7')
        run([go, 'build', '-trimpath', '-ldflags=-s -w', '-o', PLUGIN / f'bin/a2_image_{arch}', 'main.go'], cwd=src, env=target)

def build():
    for arch in ['arm', 'arm64']:
        binary = PLUGIN / f'bin/a2_image_{arch}'
        if not binary.is_file() or binary.read_bytes()[:4] != b'\x7fELF':
            raise RuntimeError('Build the Linux ARM image helpers first: --go go')
    version = ET.parse(PLUGIN / 'dune_plugin.xml').getroot().findtext('version')
    out = ROOT / 'dist'
    out.mkdir(exist_ok=True)
    dest = out / f'dune_plugin_duplex_{version}.zip'
    with zipfile.ZipFile(dest, 'w', compression=zipfile.ZIP_DEFLATED, compresslevel=9) as z:
        for p in sorted(PLUGIN.rglob('*')):
            if not p.is_file():
                continue
            name = p.relative_to(PLUGIN).as_posix()
            executable = name.startswith('www/cgi-bin/') or name.startswith('bin/a2_image_')
            info = zipfile.ZipInfo(name, (2026, 12, 25, 12, 0, 0))
            info.create_system = 3
            info.external_attr = (0o100755 if executable else 0o100644) << 16
            info.compress_type = zipfile.ZIP_DEFLATED
            z.writestr(info, p.read_bytes())
    digest = hashlib.sha256(dest.read_bytes()).hexdigest()
    archive = out / f'dune_plugin_duplex_{version}.tar.gz'
    with archive.open('wb') as stream, gzip.GzipFile(filename='', fileobj=stream, mode='wb', mtime=0) as gz, tarfile.open(fileobj=gz, mode='w') as tf:
        for p in sorted(PLUGIN.rglob('*')):
            if not p.is_file():
                continue
            name = p.relative_to(PLUGIN).as_posix()
            data = p.read_bytes()
            info = tarfile.TarInfo(name)
            info.mode = 0o755 if name.startswith(('www/cgi-bin/', 'bin/a2_image_')) else 0o644
            info.size = len(data)
            info.mtime = 1798200000
            tf.addfile(info, io.BytesIO(data))
    tar_hash = hashlib.sha256(archive.read_bytes()).hexdigest()
    (out / 'SHA256SUMS.txt').write_text(f'{digest}  {dest.name}\n{tar_hash}  {archive.name}\n', encoding='ascii')
    manifest = ET.parse(PLUGIN / 'dune_plugin.xml').getroot()
    feed = ET.Element('dune_plugin_update_info')
    for k, v in [('schema', '2'), ('name', 'duplex'), ('next_check_update_timeout', '21600')]:
        ET.SubElement(feed, k).text = v
    desc = ET.SubElement(feed, 'plugin_version_descriptor')
    for k, v in [('version_index', manifest.findtext('version_index')), ('version', version), ('beta', 'no'), ('critical', 'no'), ('url', f'https://raw.githubusercontent.com/Juniperuscommunus/Duplex/main/packages/{archive.name}'), ('md5', hashlib.md5(archive.read_bytes()).hexdigest()), ('size', str(archive.stat().st_size)), ('caption', f'DuPlex {version}')]:
        ET.SubElement(desc, k).text = v
    ET.ElementTree(feed).write(out / 'update_info.xml', encoding='utf-8', xml_declaration=True)
    print(f'Built {dest.name}: {dest.stat().st_size} bytes, sha256 {digest}')
    return dest

if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--php', default='php')
    parser.add_argument('--go')
    parser.add_argument('--test', action='store_true')
    args = parser.parse_args()
    if args.go:
        native(args.go)
    if args.test:
        verify(args.php)
    build()
