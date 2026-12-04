#!/usr/bin/env bash
#
# Download WordPress and the WordPress PHPUnit test library, and create the test database.
#
# Usage:
#   bin/install-wp-tests.sh [wp-version]
#
#   wp-version  A WordPress release such as 7.1.5, a branch such as 6.5 (its newest release),
#               "latest" (default) or "trunk".
#
# Settings come from environment variables (the defaults match the local setup in tests/README.md):
#   WP_TESTS_DB_NAME     wordpress_test
#   WP_TESTS_DB_USER     wp_tests
#   WP_TESTS_DB_PASS     wp_tests
#   WP_TESTS_DB_HOST     127.0.0.1
#   WP_TESTS_INSTALL_DIR <repo>/.wp-tests
#
# The test database is emptied every time the tests run. Never point it at a database you care about.

set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
WP_VERSION="${1:-latest}"
INSTALL_DIR="${WP_TESTS_INSTALL_DIR:-$ROOT/.wp-tests}"
DB_NAME="${WP_TESTS_DB_NAME:-wordpress_test}"
DB_USER="${WP_TESTS_DB_USER:-wp_tests}"
DB_PASS="${WP_TESTS_DB_PASS:-wp_tests}"
DB_HOST="${WP_TESTS_DB_HOST:-127.0.0.1}"

CORE_DIR="$INSTALL_DIR/wordpress"
TESTS_DIR="$INSTALL_DIR/wordpress-tests-lib"
VERSION_FILE="$INSTALL_DIR/version"

download() {
	curl --fail --silent --show-error --location --retry 3 "$1" --output "$2"
}

# Resolve "latest" to a version number so the core download and the test library match.
if [ "$WP_VERSION" = "latest" ]; then
	WP_VERSION="$(curl --fail --silent --show-error --retry 3 https://api.wordpress.org/core/version-check/1.7/ |
		php -r '$d = json_decode( stream_get_contents( STDIN ), true ); echo $d["offers"][0]["version"];')"
	if [ -z "$WP_VERSION" ]; then
		echo "Could not look up the latest WordPress version." >&2
		exit 1
	fi
fi

# Resolve a branch such as "6.5" to its newest release (e.g. 6.5.15). wordpress-develop has no "6.5"
# tag, so without this the test library would come from the tip of the 6.5 branch while core is 6.5.0.
if [[ "$WP_VERSION" =~ ^[0-9]+\.[0-9]+$ ]]; then
	BRANCH="$WP_VERSION"
	WP_VERSION="$(git ls-remote --tags --refs https://github.com/WordPress/wordpress-develop.git "refs/tags/$BRANCH.*" |
		sed 's|.*refs/tags/||' | grep -E "^${BRANCH//./\\.}\.[0-9]+$" | sort -t. -k3,3n | tail -n 1 || true)"
	if [ -z "$WP_VERSION" ]; then
		echo "Could not find a WordPress $BRANCH release." >&2
		exit 1
	fi
	# wordpress.org names a branch's first release "X.Y", but wordpress-develop tags it "X.Y.0".
	if [ "$WP_VERSION" = "$BRANCH.0" ]; then
		TESTS_REF="$WP_VERSION"
		WP_VERSION="$BRANCH"
	fi
	echo "WordPress $BRANCH resolves to $WP_VERSION."
fi

if [ -f "$VERSION_FILE" ] && [ "$(cat "$VERSION_FILE")" = "$WP_VERSION" ] && [ "$WP_VERSION" != "trunk" ] &&
	[ -f "$CORE_DIR/wp-settings.php" ] && [ -f "$TESTS_DIR/includes/bootstrap.php" ]; then
	echo "WordPress $WP_VERSION and its test library are already in $INSTALL_DIR."
else
	echo "Installing WordPress $WP_VERSION and its test library into $INSTALL_DIR ..."
	rm -rf "$CORE_DIR" "$TESTS_DIR" "$VERSION_FILE"
	mkdir -p "$INSTALL_DIR"
	TMP="$(mktemp -d)"
	trap 'rm -rf "$TMP"' EXIT

	# WordPress itself.
	if [ "$WP_VERSION" = "trunk" ]; then
		download https://wordpress.org/nightly-builds/wordpress-latest.zip "$TMP/wordpress.zip"
		unzip -q "$TMP/wordpress.zip" -d "$TMP"
	else
		download "https://wordpress.org/wordpress-$WP_VERSION.tar.gz" "$TMP/wordpress.tar.gz"
		tar -xzf "$TMP/wordpress.tar.gz" -C "$TMP"
	fi
	mv "$TMP/wordpress" "$CORE_DIR"

	# The test library (tests/phpunit/includes and data) from the matching wordpress-develop tag.
	# A sparse, blob-less clone fetches only those folders.
	REF="${TESTS_REF:-$WP_VERSION}"
	if [ "$WP_VERSION" = "trunk" ]; then
		REF="trunk"
	fi
	git -c advice.detachedHead=false clone --quiet --depth 1 --branch "$REF" --filter=blob:none --sparse \
		https://github.com/WordPress/wordpress-develop.git "$TMP/develop"
	git -C "$TMP/develop" sparse-checkout set tests/phpunit/includes tests/phpunit/data
	mkdir -p "$TESTS_DIR"
	mv "$TMP/develop/tests/phpunit/includes" "$TESTS_DIR/includes"
	mv "$TMP/develop/tests/phpunit/data" "$TESTS_DIR/data"

	echo "$WP_VERSION" > "$VERSION_FILE"
fi

# Create the test database if it doesn't exist. PHP's mysqli is used rather than a mysql
# client, because the tests need it anyway.
php -r '
	mysqli_report( MYSQLI_REPORT_OFF );
	list( , $host, $user, $pass, $name ) = $argv;
	$port = null;
	if ( preg_match( "/^(.+):(\d+)$/", $host, $m ) ) {
		$host = $m[1];
		$port = (int) $m[2];
	}
	$db = @new mysqli( $host, $user, $pass, "", $port );
	if ( $db->connect_errno ) {
		fwrite( STDERR, "Could not connect to the database server as $user@$host: {$db->connect_error}\n" );
		exit( 1 );
	}
	if ( ! $db->query( "CREATE DATABASE IF NOT EXISTS `" . $db->real_escape_string( $name ) . "`" ) ) {
		fwrite( STDERR, "Could not create the database $name: {$db->error}\n" );
		exit( 1 );
	}
	echo "Test database $name is ready.\n";
' -- "$DB_HOST" "$DB_USER" "$DB_PASS" "$DB_NAME"
