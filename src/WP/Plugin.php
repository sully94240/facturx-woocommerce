<?php
/**
 * Amorçage du plugin.
 *
 * @package FacturXWC
 */

namespace FacturXWC\WP;

defined( 'ABSPATH' ) || exit;

/**
 * Relie les composants aux hooks WordPress et WooCommerce.
 */
class Plugin {

	/** @var Plugin|null */
	private static $instance;

	/** @var Settings */
	public $settings;

	/** @var Invoicer */
	public $invoicer;

	/**
	 * Instance unique.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Active le plugin : compteurs et dossier de stockage.
	 */
	public static function activate() {
		Numbering::install();
		Storage::base_dir();
	}

	/**
	 * Branche les hooks.
	 */
	public function boot() {
		$this->settings = new Settings();
		$this->invoicer = new Invoicer( $this->settings, new Numbering(), new Storage(), new OrderMapper( $this->settings ) );

		$this->settings->register();
		$this->invoicer->register();
		( new Checkout( $this->settings ) )->register();
		( new Admin( $this->invoicer ) )->register();
		( new Downloads( $this->invoicer ) )->register();
		( new Emails( $this->settings, $this->invoicer ) )->register();

		load_plugin_textdomain( 'facture-electronique-factur-x', false, dirname( plugin_basename( FXWC_FILE ) ) . '/languages' );
	}
}
