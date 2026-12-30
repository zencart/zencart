#!/usr/bin/env bash
# Fed to a one-off container by run-plugin-kit.sh to install the core checkout's test
# dependencies. It is the only step with the shared Composer cache, and it runs before
# the plugin is copied in, so plugin code can never write to that cache.

set -euo pipefail

cd /var/www/html

composer install --no-progress --no-interaction --no-ansi --no-scripts --no-plugins --ignore-platform-reqs --quiet </dev/null
# Matches the core workflows, which update and patch the vendored test dependencies from PHP 8.4.
if php -r 'exit(PHP_VERSION_ID >= 80400 ? 0 : 1);' </dev/null && [ -f not_for_release/testFramework/copyVendorFiles.sh ]; then
    composer update --no-progress --no-interaction --no-ansi --no-scripts --no-plugins --ignore-platform-reqs --quiet </dev/null
    sh not_for_release/testFramework/copyVendorFiles.sh </dev/null
fi
