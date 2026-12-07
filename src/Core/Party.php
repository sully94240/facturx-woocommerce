<?php
/**
 * Partie d'une facture (vendeur ou acheteur).
 *
 * @package FacturXWC
 */

namespace FacturXWC\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Données d'identification d'un vendeur ou d'un acheteur.
 */
class Party {

	/** @var string Raison sociale ou nom complet (BT-27 / BT-44). */
	public $name = '';

	/** @var string SIREN à 9 chiffres (BT-30 / BT-47), vide pour un particulier. */
	public $siren = '';

	/** @var string Numéro de TVA intracommunautaire (BT-31 / BT-48). */
	public $vat_number = '';

	/** @var string Adresse électronique de facturation (BT-34 / BT-49). */
	public $electronic_address = '';

	/** @var string Schéma de l'adresse électronique (0225 = SIREN, EM = e-mail). */
	public $electronic_address_scheme = '0225';

	/** @var string */
	public $address_line1 = '';

	/** @var string */
	public $address_line2 = '';

	/** @var string */
	public $postcode = '';

	/** @var string */
	public $city = '';

	/** @var string Code pays ISO 3166-1 alpha-2. */
	public $country = 'FR';

	/** @var string */
	public $email = '';

	/** @var string */
	public $phone = '';

	/** @var string Mentions légales : forme juridique, capital, RCS (BT-33). */
	public $legal_info = '';

	/**
	 * Indique si la partie est une entreprise identifiée (B2B).
	 *
	 * @return bool
	 */
	public function is_business() {
		return '' !== $this->siren || '' !== $this->vat_number;
	}
}
