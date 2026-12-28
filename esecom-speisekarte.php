<?php
/**
 * Plugin Name:       [ESeCom] Speisekarte – Restaurant Menu with Print-Ready PDF
 * Plugin URI:        https://github.com/esecom/wp-speisekarte
 * Description:       Restaurant menu for WordPress: edit dishes on your phone, show the menu on your website and get a print-ready PDF (any final size, with bleed and crop marks) automatically.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            ES eCommerce
 * Author URI:        https://es-ecommerce.de
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       esecom-speisekarte
 * Domain Path:       /languages
 *
 * Copyright (C) 2026 ES eCommerce – https://es-ecommerce.de
 * Contact / support: support@esecom.de
 *
 * @package ESEcom\Speisekarte
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'ESECOM_SPEISEKARTE_VERSION', '1.0.0' );
define( 'ESECOM_SPEISEKARTE_FILE', __FILE__ );
define( 'ESECOM_SPEISEKARTE_DIR', plugin_dir_path( __FILE__ ) );
define( 'ESECOM_SPEISEKARTE_URL', plugin_dir_url( __FILE__ ) );

/**
 * Version for an asset URL: plugin version plus the file's modification time,
 * so browsers load changed CSS/JS even without a new plugin version.
 *
 * @param string $file Path relative to the plugin folder, e.g. "assets/css/speisekarte.css".
 */
function esecom_speisekarte_asset_version( string $file ): string {
	$mtime = file_exists( ESECOM_SPEISEKARTE_DIR . $file ) ? filemtime( ESECOM_SPEISEKARTE_DIR . $file ) : false;

	return ESECOM_SPEISEKARTE_VERSION . ( $mtime ? '.' . $mtime : '' );
}

/** Capability to edit the menu (administrators, editors and the "Menu editor" role). */
define( 'ESECOM_SPEISEKARTE_CAP', 'esecom_speisekarte_pflegen' );

// mPDF and its dependencies, moved into the namespace ESEcom\Speisekarte\Vendor (see composer.json, Strauss).
if ( file_exists( ESECOM_SPEISEKARTE_DIR . 'vendor-prefixed/autoload.php' ) ) {
	require_once ESECOM_SPEISEKARTE_DIR . 'vendor-prefixed/autoload.php';
}

require_once ESECOM_SPEISEKARTE_DIR . 'includes/class-settings.php';
require_once ESECOM_SPEISEKARTE_DIR . 'includes/class-conflict-exception.php';
require_once ESECOM_SPEISEKARTE_DIR . 'includes/class-repository.php';
require_once ESECOM_SPEISEKARTE_DIR . 'includes/class-pdf.php';
require_once ESECOM_SPEISEKARTE_DIR . 'includes/class-rest.php';
require_once ESECOM_SPEISEKARTE_DIR . 'includes/class-roles.php';
require_once ESECOM_SPEISEKARTE_DIR . 'admin/class-admin.php';
require_once ESECOM_SPEISEKARTE_DIR . 'public/class-frontend.php';

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once ESECOM_SPEISEKARTE_DIR . 'includes/class-cli.php';
	WP_CLI::add_command( 'speisekarte', 'ESEcom\\Speisekarte\\Cli' );
}

register_activation_hook( __FILE__, array( 'ESEcom\\Speisekarte\\Roles', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'ESEcom\\Speisekarte\\Roles', 'deactivate' ) );

// Bundled translations (German) as long as translate.wordpress.org has none for this plugin.
add_action(
	'init',
	static function () {
		load_plugin_textdomain( 'esecom-speisekarte', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	},
	0
);

add_action(
	'plugins_loaded',
	static function () {
		ESEcom\Speisekarte\Rest::init();
		ESEcom\Speisekarte\Pdf::init();
		ESEcom\Speisekarte\Roles::init();
		ESEcom\Speisekarte\Admin::init();
		ESEcom\Speisekarte\Frontend::init();
	}
);
