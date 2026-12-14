# Contributing

Open an issue to discuss larger changes. Use a branch from `dev` and target `dev` with your pull request. Include a regression test and describe what failed before the fix. Use only synthetic examples. Report security concerns [privately](SECURITY.md).

## Local checks

Run `python3 tests/package.py` on a fresh checkout to validate the distribution and `python3 tests/package.py ephshare.zip` to build an installable archive. It refuses to overwrite a file. Run `bash tests/check.sh` with PHP 8.2 or newer to include PHP syntax checks.

For end-to-end checks, follow [SETUP.md](SETUP.md) through step 4 on a disposable local HTTPS server with a fresh data directory. Stop before setting a password. Install Python requests in a virtual environment. Run `python3 tests/local-test.py https://127.0.0.1:8443 /path/to/disposable/install`. This changes the password, uploads files and tests lockout. Discard the test instance afterwards. Do not use a working installation.
