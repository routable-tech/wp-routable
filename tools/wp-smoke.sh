#!/bin/sh
# Installs the built zip on a real WordPress with WooCommerce (SQLite, no server or Docker) and checks it there:
# it activates, its gateway is registered, it loads its own prefixed SDK even with another plugin's unprefixed copy
# of the SDK already loaded, nothing it runs logs a PHP error, and deleting it runs uninstall.php cleanly.
#
#   tools/wp-smoke.sh wp-routable.zip
#
# WP_VERSION and WC_VERSION pick the versions (default: the latest of each). wp-cli is its official phar at
# WP_CLI_VERSION, checked against its published SHA-512: not the one Composer installs here, which would load this
# checkout's own classes in place of the zip's. Needs PHP with pdo_sqlite, curl, unzip and shasum. Everything it
# downloads goes in a temporary folder, removed at the end.
set -eu

zip="${1:-}"
[ -n "$zip" ] && [ -f "$zip" ] || { echo "usage: tools/wp-smoke.sh <zip>" >&2; exit 2; }
zip="$(cd "$(dirname "$zip")" && pwd)/$(basename "$zip")"
wp_cli_version="${WP_CLI_VERSION:-3.0.1}"

work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT

release="https://github.com/wp-cli/wp-cli/releases/download/v$wp_cli_version/wp-cli-$wp_cli_version.phar"
wp_cli="$work/wp-cli.phar"
curl -fsSL -o "$wp_cli" "$release"
want="$(curl -fsSL "$release.sha512" | cut -c1-128)"
got="$(shasum -a 512 "$wp_cli" | cut -c1-128)"
[ "$want" = "$got" ] || { echo "wp-smoke: wp-cli $wp_cli_version doesn't match its published SHA-512" >&2; exit 2; }
chmod +x "$wp_cli"
site="$work/site"
wp() { php "$wp_cli" --path="$site" --quiet "$@"; }

echo "WordPress ${WP_VERSION:-latest}"
wp core download --version="${WP_VERSION:-latest}" --skip-content
mkdir -p "$site/wp-content/plugins" "$site/wp-content/mu-plugins" "$site/wp-content/themes"

# SQLite instead of MySQL: WordPress's own database drop-in.
curl -fsSL -o "$work/sqlite.zip" https://downloads.wordpress.org/plugin/sqlite-database-integration.latest-stable.zip
unzip -q "$work/sqlite.zip" -d "$site/wp-content/plugins"
sqlite="$site/wp-content/plugins/sqlite-database-integration"
sed -e "s#{SQLITE_IMPLEMENTATION_FOLDER_PATH}#$sqlite#" -e "s#{SQLITE_PLUGIN}#sqlite-database-integration/load.php#" \
	"$sqlite/db.copy" >"$site/wp-content/db.php"

wp config create --dbname=wordpress --dbuser=wordpress --dbpass=wordpress --skip-check --extra-php <<PHP
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', '$work/debug.log' );
define( 'WP_DEBUG_DISPLAY', false );
PHP
wp core install --url=http://localhost --title=Smoke --admin_user=admin --admin_password="$(openssl rand -hex 16)" \
	--admin_email=admin@example.com --skip-email

echo "WooCommerce ${WC_VERSION:-latest}"
# Its setup wizard's redirect, on the first load after activating it, would end the next wp-cli command quietly.
cat >"$site/wp-content/mu-plugins/no-setup-wizard.php" <<'PHP'
<?php
add_filter( 'woocommerce_prevent_automatic_wizard_redirect', '__return_true' );
PHP
if [ -n "${WC_VERSION:-}" ]; then wp plugin install woocommerce --version="$WC_VERSION" --activate; else wp plugin install woocommerce --activate; fi

# Another plugin's copy of the SDK under its own, unprefixed names, loaded before every plugin.
cat >"$site/wp-content/mu-plugins/other-sdk.php" <<'PHP'
<?php
namespace Routable;

final class RoutableClient {
	public const VERSION = 'another plugin';
}
PHP

php "$wp_cli" --path="$site" plugin install "$zip" --activate
if ! wp plugin is-active wp-routable; then
	echo "FAIL the plugin didn't activate" >&2
	php "$wp_cli" --path="$site" plugin list >&2
	[ ! -f "$work/debug.log" ] || cat "$work/debug.log" >&2
	exit 1
fi
echo "ok   it activates"

cat >"$work/check.php" <<'PHP'
<?php
$sdk_file = (string) ( new ReflectionClass( \Routable\Woo\Vendor\Routable\RoutableClient::class ) )->getFileName();
echo "its SDK: {$sdk_file}\n";
$checks = array(
	'the gateway is registered'          => isset( WC()->payment_gateways()->payment_gateways()[ \Routable\Woo\Plugin::GATEWAY_ID ] ),
	'its SDK is the prefixed copy'       => str_contains( $sdk_file, '/plugins/wp-routable/vendor-prefixed/routable/routable-php/src/' ),
	'its SDK has a version'              => 1 === preg_match( '/^\d+\.\d+\.\d+$/', \Routable\Woo\Vendor\Routable\RoutableClient::VERSION ),
	'the other copy is left as it was'   => 'another plugin' === \Routable\RoutableClient::VERSION,
	'its version is the header\'s'       => get_plugin_data( WP_PLUGIN_DIR . '/wp-routable/wp-routable.php', false, false )['Version'] === \Routable\Woo\Plugin::VERSION,
);
$failed = array_keys( array_filter( $checks, static fn ( bool $ok ): bool => ! $ok ) );
foreach ( $checks as $name => $ok ) {
	echo ( $ok ? 'ok   ' : 'FAIL ' ) . $name . "\n";
}
exit( array() === $failed ? 0 : 1 );
PHP
php "$wp_cli" --path="$site" eval-file "$work/check.php"

wp plugin deactivate wp-routable
wp plugin uninstall wp-routable
[ ! -e "$site/wp-content/plugins/wp-routable" ] || { echo "FAIL deleting the plugin left its folder" >&2; exit 1; }
echo "ok   deleting it runs uninstall.php"

if [ -f "$work/debug.log" ] && grep -n "wp-routable" "$work/debug.log" >&2; then
	echo "FAIL the plugin logged PHP errors (above)" >&2
	exit 1
fi
echo "ok   no PHP errors from the plugin"
