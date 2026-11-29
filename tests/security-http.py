"""Bounded offensive regression campaign against explicit disposable loopback fixtures."""
import http.cookiejar
import json
import os
import re
import urllib.error
import urllib.parse
import urllib.request
from pathlib import Path

assert os.environ.get('FILEWARDEN_TESTING') == '1'
base = os.environ['FILEWARDEN_URL']
assert urllib.parse.urlsplit(base).hostname == '127.0.0.1'
fixture_path = Path(os.environ['FILEWARDEN_SECURITY_FIXTURE']).resolve()
assert '/.tools/v19-dev/' in fixture_path.as_posix() or fixture_path.parent.as_posix() == '/tmp/.tools/filewarden-alpha'
fixtures = json.loads(fixture_path.read_text(encoding='utf-8'))
checks = []


def request(client, path, data=None, headers=None, method=None):
    try:
        with client.open(urllib.request.Request(base + path, data=data, headers=headers or {}, method=method), timeout=30) as response:
            return response.status, response.headers, response.read(), response.url
    except urllib.error.HTTPError as error:
        return error.code, error.headers, error.read(), error.url


def check(value, name):
    assert value, name
    checks.append(name)


def login(user):
    client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    request(client, '/wp-login.php')
    request(client, '/wp-login.php', urllib.parse.urlencode({'log': user, 'pwd': 'disposable-test-password', 'testcookie': '1'}).encode())
    nonce = request(client, '/wp-admin/admin-ajax.php?action=rest-nonce')[2].decode().strip()
    assert re.fullmatch('[a-zA-Z0-9]{10}', nonce), 'Synthetic login/REST nonce failed'
    return client, nonce


anon = urllib.request.build_opener()
limited, limited_nonce = login('fw_security_limited')
subscriber, subscriber_nonce = login('fw_security_subscriber')
admin, admin_nonce = login('fw_admin')
hidden = fixtures['private']
public = fixtures['public']
private_api = '/?rest_route=/filewarden/v1/documents/' + hidden['uuid']

for label, client, nonce in [('anonymous', anon, None), ('subscriber', subscriber, subscriber_nonce), ('limited-manager', limited, limited_nonce)]:
    auth = {'X-WP-Nonce': nonce} if nonce else {}
    paths = [private_api,
             '/?rest_route=/filewarden/v1/documents&folder_id=' + str(fixtures['private_folder']),
             '/wp-admin/admin-post.php?action=filewarden_folder&folder_id=' + str(fixtures['private_folder'])]
    for path in paths:
        status, _, body, _ = request(client, path, headers=auth)
        check(status in (401, 403, 404), label + ': protected metadata/folder denied')
        check(hidden['name'].encode() not in body and hidden['sha256'].encode() not in body, label + ': no private metadata disclosure')
    for method in ('GET', 'HEAD'):
        for suffix in ('&download=1', '&preview=1', ''):
            route = '/wp-admin/admin-post.php?action=filewarden_content&document=' + hidden['uuid'] + suffix
            status, headers, body, _ = request(client, route, headers={'Range': 'bytes=0-15'}, method=method)
            check(status == 404 and hidden['name'].encode() not in body, label + ': private content/Range denied')
            check('no-store' in headers.get('Cache-Control', ''), label + ': denied response is not public-cacheable')
    status, _, body, _ = request(client, '/?rest_route=/filewarden/v1/folders', headers=auth)
    check(status == 200 and isinstance(json.loads(body), list), label + ': root folder listing executed')
    check(not any(item['id'] == fixtures['private_folder'] for item in json.loads(body)), label + ': private root folder filtered')

for label, client, nonce in [('subscriber', subscriber, subscriber_nonce), ('limited-manager', limited, limited_nonce)]:
    payload = {'operation': 'rename', 'kind': 'document', 'id': hidden['uuid'], 'name': 'stolen.txt'}
    status, _, body, _ = request(client, '/?rest_route=/filewarden/v1/library-action', json.dumps(payload).encode(), {'Content-Type': 'application/json', 'X-WP-Nonce': nonce})
    check(status in (400, 401, 403, 404), label + ': valid nonce is not edit authorization')
    check(hidden['name'].encode() not in body, label + ': mutation refusal does not disclose name')
    for action in ('filewarden_backup', 'filewarden_diagnostic', 'filewarden_wp_tables'):
        status, _, _, _ = request(client, '/wp-admin/admin-ajax.php', urllib.parse.urlencode({'action': action, 'operation': 'backup', '_ajax_nonce': nonce}).encode())
        check(status in (400, 401, 403), label + ': management AJAX rejects wrong action nonce')

for bad_nonce in (None, 'invalid', limited_nonce):
    headers = {'Content-Type': 'application/json'}
    if bad_nonce:
        headers['X-WP-Nonce'] = bad_nonce
    data = json.dumps({'operation': 'rename', 'kind': 'document', 'id': public['uuid'], 'name': 'csrf.txt'}).encode()
    status, _, _, _ = request(admin, '/?rest_route=/filewarden/v1/library-action', data, headers)
    check(status in (400, 401, 403), 'admin mutation rejects absent/forged/cross-user nonce')

for value in ('-1', '1 OR 1=1', "1' UNION SELECT 1--", '2147483648', '1e3', '0x01', '../private', '%00', '1;SELECT SLEEP(1)'):
    path = '/?rest_route=/filewarden/v1/documents&' + urllib.parse.urlencode({'folder_id': value})
    status, _, body, _ = request(anon, path)
    check(status in (400, 404), 'malformed identifier rejected: ' + value)
    check(b'Fatal error' not in body and b'Stack trace' not in body and b'WordPress database error' not in body, 'malformed identifier has no technical disclosure')
for query in ('folder_id[]=1', 'folder_id[x]=1', 'offset[]=0'):
    status, _, body, _ = request(anon, '/?rest_route=/filewarden/v1/documents&' + query)
    check(status == 400 and b'Stack trace' not in body, 'structured identifier rejected')

status, _, body, _ = request(limited, '/wp-admin/admin.php?' + urllib.parse.urlencode({'page': 'filewarden', 'scope': 'all', 'search': hidden['name']}))
check(status == 200 and hidden['uuid'].encode() not in body, 'authorized global search does not expose hidden document')
status, _, body, _ = request(admin, private_api, headers={'X-WP-Nonce': admin_nonce})
check(status == 200 and json.loads(body)['name'] == hidden['name'], 'forged operations did not mutate private document')
status, _, body, _ = request(admin, '/?rest_route=/filewarden/v1/documents/' + public['uuid'], headers={'X-WP-Nonce': admin_nonce})
check(status == 200 and json.loads(body)['name'] == public['name'], 'CSRF attempts did not rename public document')

output = fixture_path.with_name('security-http-result.json')
output.write_text(json.dumps({'base': base, 'checks': checks, 'assertions': len(checks), 'result': 'passed'}, indent=2) + '\n', encoding='utf-8')
print('Offensive HTTP regressions passed: ' + str(len(checks)) + ' assertions; private names, content and mutations remained protected.')
