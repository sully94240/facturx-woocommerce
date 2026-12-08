<?php
/**
 * Licence Freemius.
 *
 * @package FacturXWCPro
 */

namespace FacturXWCPro;

defined( 'ABSPATH' ) || exit;

/**
 * Initialise le SDK Freemius : activation de la licence, mises à jour,
 * compte client. Les fonctions Pro ne tournent qu'avec une licence valide.
 */
class License {

	const PRODUCT_ID = '47965';

	/** Clé publique du produit (Freemius > Settings > Keys). */
	const PUBLIC_KEY = 'pk_411b2314d5208e96c59ab9702a180';

	/** @var \Freemius|null */
	private static $fs;

	/**
	 * Instance Freemius.
	 *
	 * @return \Freemius|null
	 */
	public static function fs() {
		if ( null === self::$fs && 0 === strpos( self::PUBLIC_KEY, 'pk_' ) ) {
			require_once dirname( __DIR__ ) . '/vendor/freemius/start.php';
			self::$fs = fs_dynamic_init(
				array(
					'id'                  => self::PRODUCT_ID,
					'slug'                => 'factur-x-pour-woocommerce-pro',
					'type'                => 'plugin',
					'public_key'          => self::PUBLIC_KEY,
					'is_premium'          => true,
					'is_premium_only'     => true,
					'has_addons'          => false,
					'has_paid_plans'      => true,
					'is_org_compliant'    => false,
					'menu'                => array(
						'slug'    => 'fxwcp-export',
						'parent'  => array( 'slug' => 'woocommerce' ),
						'support' => false,
					),
				)
			);
		}
		return self::$fs;
	}

	/**
	 * Les fonctions Pro sont-elles débloquées ?
	 *
	 * Hors WordPress (tests), tout est actif.
	 *
	 * @return bool
	 */
	public static function active() {
		$fs = self::fs();
		return null === $fs || $fs->can_use_premium_code();
	}
}
