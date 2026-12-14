# Setting up ephShare on cPanel

About 15 minutes. You need a cPanel hosting account with PHP 8.2 or newer.
The steps use `share.example.com` as the address; use your own.

Build the upload archive from a fresh checkout with `python3 tests/package.py ephshare.zip`.
The GitHub source download contains an extra directory. Extract it locally before running the command.
Use a dedicated hostname on Apache or LiteSpeed with .htaccess support and response headers enabled.

## 1. Make the subdomain

1. cPanel, **Domains**, **Create A New Domain**.
2. Domain: `share.example.com`.
3. **Untick** "Share document root".
4. Document root: `share.example.com/public` (note the `/public` on the end; this matters, it keeps
   the app's code and your password file off the web).
5. Submit.

If your DNS is somewhere else (Cloudflare, for example), add a record for `share` pointing at your
hosting server, the same as your main domain. With Cloudflare, use SSL mode **Full (strict)**, not
Flexible, or the site will loop.

## 2. Set PHP

1. cPanel, **MultiPHP Manager**: tick `share.example.com` and set the newest PHP offered
   (8.3 or later). New domains often default to an old version.
2. If your host has **Select PHP Version** (CloudLinux), make sure the `zip` and `fileinfo`
   extensions are ticked for that version.

## 3. Upload the app

1. cPanel, **File Manager**. Open the folder `share.example.com` (the one that holds `public`).
2. Upload `ephshare.zip` there and **Extract** it.
3. You should now have `share.example.com/public`, `share.example.com/src` and
   `share.example.com/data` side by side. Delete the zip.
4. In File Manager's **Settings**, tick "Show Hidden Files" and check that
   `public/.htaccess`, `public/.user.ini` and `public/uploads/.htaccess` are there. If they are
   missing, the zip was extracted without them: extract again.

## 4. Turn on HTTPS

cPanel, **SSL/TLS Status**, tick the new domain and **Run AutoSSL**. Wait until it shows a
certificate (can take a few minutes). Until then the site won't load, because it insists on HTTPS.

## 5. Set your password

1. Go to `https://share.example.com/login.php`. It asks for a setup code.
2. In File Manager, open `share.example.com/data/setup-code.txt` and copy the code.
3. Paste it, choose a password of at least 12 characters, and you are in.

The setup code is deleted once used. Bookmark `https://share.example.com/admin.php`; that is the
dashboard. Nothing on the home page links to it.

## 6. Raise the upload limit

PHP's default is only 2 MB a file. In cPanel, **MultiPHP INI Editor**, Basic Mode, pick
`share.example.com` and set:

- `upload_max_filesize`: `64M`
- `post_max_size`: `70M`
- `display_errors`: off

Apply. (The app ships a `public/.user.ini` with the same values, but LiteSpeed servers, which many
cPanel hosts use, ignore that file. The editor works everywhere.)

## Everyday notes

- **Anything in the dashboard is public** to anyone with its link. Don't put private documents in it.
- **Forgot your password?** Delete `data/admin-password.hash` in File Manager. The sign-in page goes
  back to setup, with a new code in `data/setup-code.txt`. Everyone signed in is signed out.
- **Locked out after wrong guesses?** Wait 15 minutes, or delete `data/login-attempts.json`.
- **Upload size.** See step 6 above.
- **Updating to a new version.** Replace `src/` and everything in `public/` **except**
  `public/uploads/`. Never overwrite `data/` or `public/uploads/`: that is your password and your
  files.
- **Backups.** Your content is `public/uploads/`. cPanel's backup covers it.
- **Keep PHP current.** Check MultiPHP Manager now and then and move to newer PHP versions as your
  host offers them.
