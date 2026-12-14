#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
python3 tests/package.py
bash -n tests/probe.sh
php -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);'
find public src -name '*.php' -print0 | xargs -0 -n1 php -l
