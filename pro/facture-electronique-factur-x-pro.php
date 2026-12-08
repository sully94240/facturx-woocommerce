<?php
/**
 * Plugin Name:          Facture électronique Factur-X - Pro
 * Description:          Export mensuel pour le comptable, logo et couleur sur les factures, émission des factures des anciennes commandes.
 * Version:              0.1.0
 * Requires at least:    6.4
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce, facture-electronique-factur-x
 * Author:               sully94240
 * License:              GPL-2.0-or-later
 * Text Domain:          facture-electronique-factur-x-pro
 * WC requires at least: 8.5
 * WC tested up to:      11.3
 *
 * @package FacturXWCPro
 */

defined( 'ABSPATH' ) || exit;

define( 'FXWCP_FILE', __FILE__ );

spl_autoload_register(
	static function ( $class ) {
		if ( 0 === strpos( $class, 'FacturXWCPro\\' ) ) {
			$file = __DIR__ . '/src/' . str_replace( '\\', '/', substr( $class, 13 ) ) . '.php';
			if ( is_readable( $file ) ) {
				require $file;
			}
		}
	}
);

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

// Freemius doit être chargé tôt pour gérer l'activation de la licence.
FacturXWCPro\License::fs();

register_activation_hook( __FILE__, array( 'FacturXWCPro\\Monthly', 'schedule' ) );
register_deactivation_hook( __FILE__, array( 'FacturXWCPro\\Monthly', 'unschedule' ) );

add_action(
	'plugins_loaded',
	static function () {
		if ( ! class_exists( 'FacturXWC\\WP\\Plugin' ) ) {
			return;
		}
		if ( ! FacturXWCPro\License::active() ) {
			return;
		}
		( new FacturXWCPro\Branding() )->register();
		( new FacturXWCPro\Export() )->register();
		( new FacturXWCPro\Monthly() )->register();
		( new FacturXWCPro\Backfill() )->register();
	},
	20
);
