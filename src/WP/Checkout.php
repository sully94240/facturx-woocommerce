<?php
/**
 * Champs professionnels du formulaire de commande.
 *
 * @package FacturXWC
 */

namespace FacturXWC\WP;

defined( 'ABSPATH' ) || exit;

use FacturXWC\Core\Identifiers;

/**
 * Ajoute SIREN et n° de TVA, au paiement classique comme au paiement en blocs.
 */
class Checkout {

	const BLOCK_SIREN = 'facture-electronique-factur-x/siren';
	const BLOCK_VAT   = 'facture-electronique-factur-x/vat-number';

	/** @var Settings */
	private $settings;

	/**
	 * Constructeur.
	 *
	 * @param Settings $settings Réglages.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Branche les hooks.
	 */
	public function register() {
		if ( ! $this->settings->enabled( 'fxwc_checkout_fields' ) ) {
			return;
		}
		add_filter( 'woocommerce_billing_fields', array( $this, 'classic_fields' ) );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'classic_validate' ), 10, 2 );
		add_action( 'woocommerce_init', array( $this, 'block_fields' ) );
		add_action( 'woocommerce_validate_additional_field', array( $this, 'block_validate' ), 10, 3 );
	}

	/**
	 * Champs du paiement classique (enregistrés en _billing_siren et _billing_vat_number).
	 *
	 * @param array $fields Champs de facturation.
	 * @return array
	 */
	public function classic_fields( $fields ) {
		$fields['billing_siren']      = array(
			'label'    => __( 'SIREN ou SIRET (professionnels)', 'facture-electronique-factur-x' ),
			'required' => false,
			'class'    => array( 'form-row-first' ),
			'priority' => 31,
		);
		$fields['billing_vat_number'] = array(
			'label'    => __( 'N° de TVA intracommunautaire', 'facture-electronique-factur-x' ),
			'required' => false,
			'class'    => array( 'form-row-last' ),
			'priority' => 32,
		);
		return $fields;
	}

	/**
	 * Valide les champs du paiement classique.
	 *
	 * @param array     $data   Données postées.
	 * @param \WP_Error $errors Erreurs.
	 */
	public function classic_validate( $data, $errors ) {
		$siren = isset( $data['billing_siren'] ) ? (string) $data['billing_siren'] : '';
		$vat   = isset( $data['billing_vat_number'] ) ? (string) $data['billing_vat_number'] : '';
		foreach ( $this->errors( $siren, $vat ) as $code => $message ) {
			$errors->add( $code, $message );
		}
	}

	/**
	 * Déclare les champs du paiement en blocs (WooCommerce 8.9+).
	 */
	public function block_fields() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}
		woocommerce_register_additional_checkout_field(
			array(
				'id'       => self::BLOCK_SIREN,
				'label'    => __( 'SIREN ou SIRET (professionnels)', 'facture-electronique-factur-x' ),
				'location' => 'order',
				'type'     => 'text',
				'required' => false,
			)
		);
		woocommerce_register_additional_checkout_field(
			array(
				'id'       => self::BLOCK_VAT,
				'label'    => __( 'N° de TVA intracommunautaire', 'facture-electronique-factur-x' ),
				'location' => 'order',
				'type'     => 'text',
				'required' => false,
			)
		);
	}

	/**
	 * Valide un champ du paiement en blocs.
	 *
	 * @param \WP_Error $errors Erreurs.
	 * @param string    $key    Identifiant du champ.
	 * @param mixed     $value  Valeur.
	 */
	public function block_validate( $errors, $key, $value ) {
		if ( self::BLOCK_SIREN === $key ) {
			$messages = $this->errors( (string) $value, '' );
		} elseif ( self::BLOCK_VAT === $key ) {
			$messages = $this->errors( '', (string) $value );
		} else {
			return;
		}
		foreach ( $messages as $code => $message ) {
			$errors->add( $code, $message );
		}
	}

	/**
	 * Messages d'erreur pour une saisie.
	 *
	 * @param string $siren SIREN ou SIRET.
	 * @param string $vat   N° de TVA.
	 * @return array<string, string>
	 */
	private function errors( $siren, $vat ) {
		$errors = array();
		if ( '' !== trim( $siren ) && '' === Identifiers::siren_from( $siren ) ) {
			$errors['fxwc_invalid_siren'] = __( 'Le SIREN ou SIRET saisi est invalide.', 'facture-electronique-factur-x' );
		}
		if ( '' !== trim( $vat ) && ! Identifiers::is_valid_vat( $vat ) ) {
			$errors['fxwc_invalid_vat'] = __( 'Le numéro de TVA intracommunautaire saisi est invalide.', 'facture-electronique-factur-x' );
		}
		return $errors;
	}
}
