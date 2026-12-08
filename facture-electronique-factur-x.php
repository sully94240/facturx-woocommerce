<?php
/**
 * Plugin Name:          Facture électronique Factur-X
 * Description:          Factures et avoirs électroniques au format Factur-X (EN 16931) pour la réforme française de la facturation électronique.
 * Version:              0.1.0
 * Requires at least:    6.4
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               sully94240
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          facture-electronique-factur-x
 * Domain Path:          /languages
 * WC requires at least: 8.5
 * WC tested up to:      11.3
 *
 * @package FacturXWC
 */

defined( 'ABSPATH' ) || exit;

define( 'FXWC_VERSION', '0.1.0' );
define( 'FXWC_FILE', __FILE__ );
define( 'FXWC_DIR', plugin_dir_path( __FILE__ ) );

if ( ! file_exists( FXWC_DIR . 'vendor/autoload.php' ) ) {
	add_action(
		'admin_notices',
		static function () {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Facture électronique Factur-X : dépendances manquantes. Lancez « composer install --no-dev » dans le dossier du plugin.', 'facture-electronique-factur-x' ) . '</p></div>';
		}
	);
	return;
}
require_once FXWC_DIR . 'vendor/autoload.php';

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

register_activation_hook( __FILE__, array( \FacturXWC\WP\Plugin::class, 'activate' ) );

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		\FacturXWC\WP\Plugin::instance()->boot();
	}
);
