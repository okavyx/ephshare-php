#!/usr/bin/env python3
"""
Full end-to-end test of a FRESH ephShare install. Destructive: it sets the
password, uploads files and trips the lockout. Never point it at a live site.

    python3 tests/local-test.py https://127.0.0.1:8443 /path/to/app

The second argument is the install folder (the one holding public/, src/ and
data/), so the test can read the setup code and plant files as an attacker
who got past the app would.
"""
import io, os, re, sys, zipfile, secrets
import requests, urllib3

urllib3.disable_warnings()
BASE, APP = sys.argv[1].rstrip('/'), sys.argv[2]
from urllib.parse import urlsplit
target = urlsplit(BASE)
if target.scheme != 'https' or target.hostname not in ('127.0.0.1', 'localhost', '::1'):
    sys.exit('Use a disposable local HTTPS installation only')
UP = os.path.join(APP, 'public', 'uploads')
fails = 0


def check(name, ok, detail=''):
    global fails
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else f'  [{detail}]'))
    if not ok:
        fails += 1


def session():
    s = requests.Session()
    s.verify = False
    return s


def token(s, path='/login.php'):
    r = s.get(BASE + path, allow_redirects=False)
    m = re.search(r'name="csrf_token" value="([0-9a-f]+)"', r.text)
    return m.group(1) if m else ''


def act(s, data, files=None):
    data = dict(data, csrf_token=token(s, '/admin.php'))
    return s.post(BASE + '/action.php', data=data, files=files, allow_redirects=False)


def flash(s):
    r = s.get(BASE + '/admin.php')
    m = re.search(r'class="flash-message (\w+)">([^<]*)<', r.text)
    return (m.group(1), m.group(2)) if m else ('', '')


if os.path.exists(os.path.join(APP, 'data', 'admin-password.hash')):
    sys.exit('Refusing an existing installation')
if any(name not in {'.htaccess', '.gitkeep'} for name in os.listdir(UP)):
    sys.exit('Refusing an installation with uploaded files')
a = session()
a.get(BASE + '/login.php', allow_redirects=False).raise_for_status()
PW = secrets.token_urlsafe(24)
code = open(os.path.join(APP, 'data', 'setup-code.txt')).read().strip()

# --- first-run setup ---
r = a.post(BASE + '/login.php', data={'csrf_token': token(a), 'setup_code': 'WRONGCODE', 'password': PW, 'password_confirm': PW})
check('setup refuses a wrong code', 'setup code is not right' in r.text, r.status_code)
r = a.post(BASE + '/login.php', data={'csrf_token': token(a), 'setup_code': code, 'password': 'short', 'password_confirm': 'short'})
check('setup refuses a short password', 'at least 12' in r.text)
r = a.post(BASE + '/login.php', data={'setup_code': code, 'password': PW, 'password_confirm': PW})
check('setup refuses a missing CSRF token', 'session expired' in r.text)
r = a.post(BASE + '/login.php', data={'csrf_token': token(a), 'setup_code': code.lower(), 'password': PW, 'password_confirm': PW}, allow_redirects=False)
check('setup with the right code signs in', r.status_code == 302 and r.headers.get('Location', '').endswith('/admin.php'), r.status_code)
check('setup code is deleted after use', not os.path.exists(os.path.join(APP, 'data', 'setup-code.txt')))
check('dashboard loads when signed in', a.get(BASE + '/admin.php').status_code == 200)

# --- sign-in ---
b = session()
check('dashboard needs sign-in', b.get(BASE + '/admin.php', allow_redirects=False).headers.get('Location', '').endswith('/login.php'))
check('action.php refuses when signed out', b.post(BASE + '/action.php', data={'action': 'create_folder'}, allow_redirects=False).status_code == 403)
check('controller.php refuses when signed out', b.get(BASE + '/controller.php?action=toggle_all_folders', allow_redirects=False).status_code in (302, 403))
check('download.php refuses when signed out', b.get(BASE + '/download.php?type=download_file&file=x', allow_redirects=False).status_code in (302, 403))
r = b.post(BASE + '/login.php', data={'csrf_token': token(b), 'password': 'nope'})
check('wrong password refused', 'Wrong password' in r.text)
r = b.post(BASE + '/login.php', data={'csrf_token': token(b), 'password': PW}, allow_redirects=False)
check('right password signs in', r.status_code == 302 and b.get(BASE + '/admin.php').status_code == 200)
check('session cookie is HttpOnly + Secure', any(c.name == 'ephshare_session' and c.secure and c.has_nonstandard_attr('HttpOnly') for c in b.cookies))

# --- upload rules ---
def upload(name, body=b'<?php echo "PWNED"; ?>'):
    act(a, {'action': 'upload_file', 'target_dir': ''}, files={'uploaded_file': (name, body)})
    return os.path.exists(os.path.join(UP, name))

for bad in ['x.shtml.html', 'shell.php', 'shell.PHP', 'shell.php5', 'shell.phtml', 'shell.phar', 'x.php.txt', 'x.php.jpg', '.user.ini', 'noext']:
    check(f'upload refuses {bad}', not upload(bad))
upload('.htaccess', b'SetHandler application/x-httpd-php')
check('upload cannot replace uploads/.htaccess', open(os.path.join(UP, '.htaccess')).read().startswith('# ephShare'))
check('upload of .htaccess not renamed into place either', not os.path.exists(os.path.join(UP, '_htaccess')))
check('upload accepts note.txt', upload('note.txt', b'hello'))
check('uploaded file is public', requests.get(BASE + '/uploads/note.txt', verify=False).text == 'hello')

act(a, {'action': 'rename_item', 'target_dir': '', 'old_name': 'note.txt', 'new_name': 'note.php'})
check('rename to .php refused', not os.path.exists(os.path.join(UP, 'note.php')))
act(a, {'action': 'rename_item', 'target_dir': '', 'old_name': 'note.txt', 'new_name': 'note.php.txt'})
check('rename to .php.txt refused', not os.path.exists(os.path.join(UP, 'note.php.txt')))
act(a, {'action': 'rename_item', 'target_dir': '', 'old_name': 'note.txt', 'new_name': '.htaccess'})
check('rename to .htaccess refused', open(os.path.join(UP, '.htaccess')).read().startswith('# ephShare'))
act(a, {'action': 'delete_file', 'dir': '', 'file': '.htaccess'})
check('delete of uploads/.htaccess refused', os.path.exists(os.path.join(UP, '.htaccess')))
act(a, {'action': 'create_file', 'target_dir': '', 'base_file_name': 'evil', 'file_extension': 'php', 'file_content': '<?php echo 1;'})
check('create .php refused', not os.path.exists(os.path.join(UP, 'evil.php')))
act(a, {'action': 'upload_file', 'target_dir': '../../src'}, files={'uploaded_file': ('t.txt', b'x')})
act(a, {'action': 'delete_folder', 'dir': '', 'folder': '/', 'recursive': '1'})
check('delete of the uploads folder itself refused', os.path.exists(os.path.join(UP, '.htaccess')))
act(a, {'action': 'rename_item', 'target_dir': '', 'old_name': '/', 'new_name': 'gone'})
check('rename of the uploads folder itself refused', os.path.isdir(UP))
check('upload outside uploads refused', not os.path.exists(os.path.join(APP, 'src', 't.txt')))

buf = io.BytesIO()
with zipfile.ZipFile(buf, 'w') as z:
    z.writestr('ok.txt', 'fine')
    z.writestr('shell.php', '<?php echo 1;')
    z.writestr('a.php.txt', '<?php echo 1;')
    z.writestr('.htaccess', 'SetHandler application/x-httpd-php')
    z.writestr('sub/.user.ini', 'x')
    z.writestr('../escape.txt', 'x')
check('upload accepts bundle.zip', upload('bundle.zip', buf.getvalue()))
act(a, {'action': 'extract_zip', 'dir': '', 'file': 'bundle.zip'})
check('zip: safe file extracted', os.path.exists(os.path.join(UP, 'ok.txt')))
check('zip: shell.php not extracted', not os.path.exists(os.path.join(UP, 'shell.php')))
check('zip: a.php.txt not extracted', not os.path.exists(os.path.join(UP, 'a.php.txt')))
check('zip: .htaccess not overwritten', open(os.path.join(UP, '.htaccess')).read().startswith('# ephShare'))
check('zip: sub/.user.ini not extracted', not os.path.exists(os.path.join(UP, 'sub', '.user.ini')))
check('zip: ../escape.txt not extracted', not os.path.exists(os.path.join(APP, 'public', 'escape.txt')))

# --- the second lock: plant PHP directly, as if the app had been bypassed ---
for planted in ['planted.php', 'planted.php.txt', 'planted.phtml']:
    with open(os.path.join(UP, planted), 'w') as f:
        f.write('<?php echo "PWN" . "ED"; ?>')
    r = requests.get(BASE + '/uploads/' + planted, verify=False)
    check(f'planted {planted} does not run', 'PWNED' not in r.text, f'{r.status_code}')
    os.remove(os.path.join(UP, planted))
r = requests.get(BASE + '/uploads/note.txt', verify=False)
check('uploads are sandboxed (CSP)', 'sandbox' in r.headers.get('Content-Security-Policy', ''))

# --- signing out, password reset ---
a.get(BASE + '/logout.php')
check('logout by plain link does nothing', a.get(BASE + '/admin.php', allow_redirects=False).status_code == 200)
a.post(BASE + '/logout.php', data={'csrf_token': token(a, '/admin.php')})
check('logout ends the session', a.get(BASE + '/admin.php', allow_redirects=False).status_code == 302)
os.remove(os.path.join(APP, 'data', 'admin-password.hash'))
check('deleting the hash ends other sign-ins', b.get(BASE + '/admin.php', allow_redirects=False).status_code == 302)
check('deleting the hash returns to setup', 'Set up ephShare' in session().get(BASE + '/login.php').text)

# --- lockout (last, it locks this address out) ---
c = session()
newcode = open(os.path.join(APP, 'data', 'setup-code.txt')).read().strip()
for i in range(5):
    c.post(BASE + '/login.php', data={'csrf_token': token(c), 'setup_code': 'BAD', 'password': PW, 'password_confirm': PW})
r = c.post(BASE + '/login.php', data={'csrf_token': token(c), 'setup_code': newcode, 'password': PW, 'password_confirm': PW})
check('lockout after 5 wrong tries, even with the right code', 'Too many wrong attempts' in r.text)

print(f'\n{fails} failure(s)')
sys.exit(1 if fails else 0)
