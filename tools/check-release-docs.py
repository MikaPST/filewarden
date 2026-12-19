"""Check current release metadata and local documentation links, including ZIPs."""
import argparse
import posixpath
import re
import zipfile
from pathlib import Path
from urllib.parse import unquote, urlsplit

ROOT = Path(__file__).resolve().parents[1]
GUIDES = ['docs/GOVERNANCE.md', 'docs/LICENSING.md', 'docs/TRADEMARKS.md', 'docs/COPYRIGHT.md', 'README.md', 'README.en.md', 'SECURITY.md', 'CONTRIBUTING.md', 'docs/README.md',
          'docs/setup.md', 'docs/deployment.md', 'docs/backup.md',
          'docs/checklist-stable.md', 'docs/security-review-rc2.md', 'docs/architecture.md', 'docs/permissions.md',
          'docs/security.md', 'docs/roadmap.md', 'docs/testing.md',
          'docs/languages.md', 'docs/specifications/requirements.md']


def verify(read, exists, source_only=False, wordpress_org=False):
    entry = read('filewarden.php')
    version = re.search(r'^ \* Version: (\S+)', entry, re.M)[1]
    assert f"define( 'FILEWARDEN_VERSION', '{version}' );" in entry
    readme = read('readme.txt')
    assert re.search(r'^Stable tag: (\S+)', readme, re.M)[1] == version
    for label in ('Requires at least', 'Requires PHP'):
        assert re.search(r'^ \* ' + label + r': (\S+)', entry, re.M)[1] == re.search(r'^' + label + r': (\S+)', readme, re.M)[1]
    # The English repository README stays online: PCP accepts only its standard
    # root Markdown filenames in an installable WordPress plugin.
    guides = [p for p in GUIDES if source_only or p != 'README.en.md'] + [f'docs/releases/v{version}.md']
    if wordpress_org:
        guides = ['docs/LICENSING.md', 'docs/COPYRIGHT.md', 'docs/TRADEMARKS.md']
        assert not exists('README.md')
        assert re.search(r'^Contributors: mikatchu\r?$', readme, re.M)
        assert re.search(r'^ \* Text Domain: filewarden\r?$', entry, re.M)
        assert not re.search(r'^ \* Domain Path:', entry, re.M)
    for guide in guides:
        contents = read(guide)
        for target in re.findall(r'!?\[[^\]]*\]\(([^)]+)\)', contents):
            target = target.strip().strip('<>')
            url = urlsplit(target)
            if url.scheme or url.netloc or not url.path:
                continue
            resolved = posixpath.normpath(posixpath.join(posixpath.dirname(guide), unquote(url.path)))
            assert not resolved.startswith('../') and not resolved.startswith('/'), (guide, target)
            assert exists(resolved), f'Broken local link: {guide} -> {target}'
    return version, len(guides)


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('--archive', type=Path)
    parser.add_argument('--wordpress-org', action='store_true')
    args = parser.parse_args()
    if args.wordpress_org and not args.archive:
        parser.error('--wordpress-org requires --archive')
    if args.archive:
        with zipfile.ZipFile(args.archive) as package:
            names = set(package.namelist())
            assert all(n.startswith('filewarden/') for n in names)
            assert not any('/site/' in n or '/.tools/' in n or '/docs/history/' in n for n in names)
            version, count = verify(lambda p: package.read('filewarden/' + p).decode('utf-8-sig'), lambda p: 'filewarden/' + p in names, wordpress_org=args.wordpress_org)
    else:
        version, count = verify(lambda p: (ROOT / p).read_text(encoding='utf-8-sig'), lambda p: (ROOT / p).is_file(), source_only=True)
    print(f'{version}: metadata and local links verified in {count} current guides.')
