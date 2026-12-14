# ![ephShare](docs/images/banner.png)

A small, single-user file share for ordinary PHP web hosting (cPanel and the like).

You sign in to a dashboard and manage a folder of files: upload, create, edit, rename, move,
duplicate, delete, zip and unzip, and search. Everything in that folder is public to anyone who has
the link, which is the point: it is a quick way to put a page, an image or a document on the web and
send someone the URL. Optionally, one HTML page can be shown as the site's home page; otherwise the
home page is a plain "Service Unavailable" page, so the site gives nothing away to passers-by.

There is no database. The files on disk are the whole state.

**Setting it up:** see [SETUP.md](SETUP.md).

## File manager

![The ephShare dashboard with search, folder controls and a list of sample files](docs/images/files.png)

The dashboard requires sign-in. Anyone with a file link can open that file. The example above uses a disposable installation with sample files.

## What's in the folder

| Folder | What it is | Reachable from the web? |
|---|---|---|
| `public/` | The website. Point the domain's document root here. | Yes |
| `public/uploads/` | Your shared files. Anyone with a link can open them. | Yes |
| `src/` | The app's code. | No |
| `data/` | Your password (hashed), sign-in sessions and settings. | No |
| `tests/` | Checks you can run against your site (see below). | Not uploaded |

## How it keeps itself safe

- **One password.** Set on first visit, using a one-time setup code that the app writes into
  `data/setup-code.txt`. Only someone who can open your hosting account's files can read it, so a
  stranger who finds a fresh install cannot claim it first.
- **Lockout.** Five wrong attempts from one address locks that address out for 15 minutes; 50 wrong
  attempts from anywhere in an hour locks sign-in for the rest of that hour.
- **Sign-in lasts** 12 hours, or 2 hours idle, whichever comes first.
- **Nothing you upload can run as code.** The app only accepts the file types listed in
  `src/config.php` and refuses anything PHP-like anywhere in a name (`x.php.txt` included), in
  uploads, renames and zip extraction. `public/uploads/.htaccess` is a second, independent lock that
  stops the web server running anything in that folder.
- **Uploaded pages are sandboxed.** HTML and SVG files in `uploads/` open with their own throwaway
  origin, so a script in an uploaded page cannot act as you on the dashboard. The cost: pages in
  `uploads/` cannot use cookies or browser storage.
- **Every change needs a security token** (CSRF protection), and the code and data sit outside the
  web root.

## Checking your site

`tests/probe.sh` is a read-only check you can run any time from a Mac or Linux terminal. It never
signs in or changes anything:

    bash tests/probe.sh https://share.example.com

`tests/local-test.py` is a full test for a fresh, throwaway install only: it sets the password,
uploads files and trips the lockout. Never run it against a site you use.

## Licence

MIT. See [LICENSE](LICENSE).

This standalone edition is for **public files**. Anyone who knows or guesses a file URL can open it. Signing in protects the dashboard. Use a dedicated HTTPS hostname. Never put confidential material in uploads.

The bundled PrismJS 1.30.0 script and stylesheet are distributed under the [Prism MIT licence](PRISM-LICENSE.txt). See [contributing](CONTRIBUTING.md) and [security reporting](SECURITY.md).
