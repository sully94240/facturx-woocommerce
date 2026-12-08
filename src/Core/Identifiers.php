<?php
/**
 * Validation des identifiants d'entreprise français.
 *
 * @package FacturXWC
 */

namespace FacturXWC\Core;

defined( 'ABSPATH' ) || exit;

/**
 * SIREN, SIRET et numéro de TVA intracommunautaire.
 */
class Identifiers {

	/**
	 * Supprime espaces, points et tirets.
	 *
	 * @param string $value Saisie.
	 * @return string
	 */
	public static function normalize( $value ) {
		return strtoupper( preg_replace( '/[\s.\-]/', '', (string) $value ) );
	}

	/**
	 * Vérifie un SIREN (9 chiffres, clé de Luhn).
	 *
	 * @param string $siren SIREN.
	 * @return bool
	 */
	public static function is_valid_siren( $siren ) {
		$siren = self::normalize( $siren );
		return 1 === preg_match( '/^\d{9}$/', $siren ) && self::luhn( $siren );
	}

	/**
	 * Vérifie un SIRET (14 chiffres, clé de Luhn ; exception La Poste).
	 *
	 * @param string $siret SIRET.
	 * @return bool
	 */
	public static function is_valid_siret( $siret ) {
		$siret = self::normalize( $siret );
		if ( 1 !== preg_match( '/^\d{14}$/', $siret ) ) {
			return false;
		}
		if ( 0 === strpos( $siret, '356000000' ) ) {
			// Les établissements de La Poste utilisent une somme des chiffres multiple de 5.
			return 0 === array_sum( str_split( $siret ) ) % 5;
		}
		return self::luhn( $siret );
	}

	/**
	 * Extrait le SIREN d'un SIREN ou d'un SIRET.
	 *
	 * @param string $value SIREN ou SIRET.
	 * @return string SIREN, ou chaîne vide si invalide.
	 */
	public static function siren_from( $value ) {
		$value = self::normalize( $value );
		if ( self::is_valid_siren( $value ) ) {
			return $value;
		}
		if ( self::is_valid_siret( $value ) ) {
			return substr( $value, 0, 9 );
		}
		return '';
	}

	/**
	 * Vérifie le format d'un numéro de TVA intracommunautaire.
	 *
	 * Pour la France, la clé est contrôlée par rapport au SIREN. Pour les autres
	 * pays, seul le format général est vérifié (contrôle VIES non effectué).
	 *
	 * @param string $vat Numéro de TVA.
	 * @return bool
	 */
	public static function is_valid_vat( $vat ) {
		$vat = self::normalize( $vat );
		if ( 0 === strpos( $vat, 'FR' ) ) {
			if ( 1 !== preg_match( '/^FR(\d{2})(\d{9})$/', $vat, $matches ) ) {
				return false;
			}
			if ( ! self::is_valid_siren( $matches[2] ) ) {
				return false;
			}
			return (int) $matches[1] === self::french_vat_key( $matches[2] );
		}
		return 1 === preg_match( '/^(AT|BE|BG|CY|CZ|DE|DK|EE|EL|ES|FI|HR|HU|IE|IT|LT|LU|LV|MT|NL|PL|PT|RO|SE|SI|SK|XI)[0-9A-Z+*]{2,12}$/', $vat );
	}

	/**
	 * Calcule la clé de TVA française pour un SIREN.
	 *
	 * @param string $siren SIREN.
	 * @return int
	 */
	public static function french_vat_key( $siren ) {
		return ( 12 + 3 * ( (int) $siren % 97 ) ) % 97;
	}

	/**
	 * Construit le numéro de TVA français d'un SIREN.
	 *
	 * @param string $siren SIREN.
	 * @return string
	 */
	public static function french_vat_from_siren( $siren ) {
		return sprintf( 'FR%02d%s', self::french_vat_key( $siren ), $siren );
	}

	/**
	 * Algorithme de Luhn.
	 *
	 * @param string $digits Chiffres.
	 * @return bool
	 */
	private static function luhn( $digits ) {
		$sum    = 0;
		$length = strlen( $digits );
		for ( $i = 0; $i < $length; $i++ ) {
			$digit = (int) $digits[ $length - 1 - $i ];
			if ( 1 === $i % 2 ) {
				$digit *= 2;
				if ( $digit > 9 ) {
					$digit -= 9;
				}
			}
			$sum += $digit;
		}
		return 0 === $sum % 10;
	}
}
