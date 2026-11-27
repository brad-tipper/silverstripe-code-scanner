#!/usr/bin/env bash
# Builds a throwaway Silverstripe project with this module installed.
#
# Usage: create-test-project.sh <cms-major: 5|6> <target-dir> <module-dir>
#
# Environment:
#   DB_DRIVER         sqlite (default) or mysql
#   DB_SERVER         MySQL host (default 127.0.0.1)
#   DB_PASSWORD       MySQL root password (default root)
#   WITH_QUEUEDJOBS   1 (default) or 0
set -euo pipefail

CMS="$1"
TARGET="$2"
MODULE="$(cd "$3" && pwd)"
DB_DRIVER="${DB_DRIVER:-sqlite}"

case "$CMS" in
    5) PHPUNIT='^9.6' ;;
    6) PHPUNIT='^11.3' ;;
    *) echo "Unsupported CMS major: $CMS" >&2; exit 1 ;;
esac

REQUIRE="\"silverstripe/framework\": \"^$CMS\", \"silverstripe/siteconfig\": \"^$CMS\""
REQUIRE="$REQUIRE, \"bradtipper/silverstripe-code-scanner\": \"*@dev\""
if [ "$DB_DRIVER" = "sqlite" ]; then
    REQUIRE="$REQUIRE, \"silverstripe/sqlite3\": \"*\""
fi
if [ "${WITH_QUEUEDJOBS:-1}" = "1" ]; then
    REQUIRE="$REQUIRE, \"symbiote/silverstripe-queuedjobs\": \"^$CMS\""
fi

mkdir -p "$TARGET/public" "$TARGET/app/_config" "$TARGET/db"
cd "$TARGET"

# Old releases with advisories must stay installable so old PHP versions can be tested
cat > composer.json <<JSON
{
    "name": "test/app",
    "type": "project",
    "require": { $REQUIRE },
    "require-dev": { "phpunit/phpunit": "$PHPUNIT" },
    "repositories": [{ "type": "path", "url": "$MODULE", "options": { "symlink": true } }],
    "config": { "allow-plugins": true, "audit": { "block-insecure": false } },
    "minimum-stability": "dev",
    "prefer-stable": true
}
JSON

cat > public/index.php <<'PHP'
<?php

use SilverStripe\Control\HTTPApplication;
use SilverStripe\Control\HTTPRequestBuilder;
use SilverStripe\Core\CoreKernel;

require dirname(__DIR__) . '/vendor/autoload.php';

$request = HTTPRequestBuilder::createFromEnvironment();
$app = new HTTPApplication(new CoreKernel(BASE_PATH));
$app->handle($request)->output();
PHP

{
    echo 'SS_ENVIRONMENT_TYPE="dev"'
    echo 'SS_BASE_URL="http://127.0.0.1:8000/"'
    echo 'SS_DATABASE_NAME="ss_test"'
    if [ "$DB_DRIVER" = "mysql" ]; then
        echo 'SS_DATABASE_CLASS="MySQLDatabase"'
        echo "SS_DATABASE_SERVER=\"${DB_SERVER:-127.0.0.1}\""
        echo 'SS_DATABASE_USERNAME="root"'
        echo "SS_DATABASE_PASSWORD=\"${DB_PASSWORD:-root}\""
    else
        echo 'SS_DATABASE_CLASS="SQLite3Database"'
        echo "SS_SQLITE_DATABASE_PATH=\"$(pwd)/db\""
    fi
} > .env

composer install --no-interaction --no-progress
