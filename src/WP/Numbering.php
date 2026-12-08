<?php
/**
 * Numérotation continue des factures et des avoirs.
 *
 * @package FacturXWC
 */

namespace FacturXWC\WP;

defined( 'ABSPATH' ) || exit;

/**
 * Compteurs atomiques stockés dans la table des options.
 *
 * La loi impose une numérotation chronologique et continue, sans trou ni
 * doublon. L'incrément utilise LAST_INSERT_ID() de MySQL, qui est atomique
 * même si deux commandes sont facturées au même instant.
 */
class Numbering {

	const SEQUENCES = array( 'invoice', 'credit' );

	/**
	 * Nom de l'option d'un compteur.
	 *
	 * @param string $sequence invoice ou credit.
	 * @return string
	 */
	private static function option( $sequence ) {
		return 'fxwc_counter_' . $sequence;
	}

	/**
	 * Crée les compteurs s'ils n'existent pas (valeur = dernier numéro utilisé).
	 */
	public static function install() {
		foreach ( self::SEQUENCES as $sequence ) {
			add_option( self::option( $sequence ), '0', '', false );
		}
	}

	/**
	 * Prochain numéro, sans le consommer.
	 *
	 * @param string $sequence invoice ou credit.
	 * @return int
	 */
	public static function peek( $sequence ) {
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::option( $sequence ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $value + 1;
	}

	/**
	 * Fixe le prochain numéro (reprise d'un ancien outil). Ne peut qu'augmenter.
	 *
	 * @param string $sequence invoice ou credit.
	 * @param int    $next     Prochain numéro souhaité.
	 * @return bool Faux si la valeur ferait reculer le compteur.
	 */
	public static function set_next( $sequence, $next ) {
		global $wpdb;
		self::install();
		$next = (int) $next;
		if ( $next < self::peek( $sequence ) ) {
			return false;
		}
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %d WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d", $next - 1, self::option( $sequence ), $next - 1 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( self::option( $sequence ), 'options' );
		return true;
	}

	/**
	 * Réserve le numéro suivant de façon atomique.
	 *
	 * @param string $sequence invoice ou credit.
	 * @return int
	 * @throws \RuntimeException Si le compteur ne peut pas être incrémenté.
	 */
	public function next( $sequence ) {
		global $wpdb;
		self::install();
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = LAST_INSERT_ID(CAST(option_value AS UNSIGNED) + 1) WHERE option_name = %s", self::option( $sequence ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( 1 !== (int) $updated ) {
			throw new \RuntimeException( 'Compteur de numérotation introuvable.' );
		}
		$number = (int) $wpdb->get_var( 'SELECT LAST_INSERT_ID()' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_cache_delete( self::option( $sequence ), 'options' );
		if ( $number < 1 ) {
			throw new \RuntimeException( 'Numéro de facture invalide.' );
		}
		return $number;
	}

	/**
	 * Formate un numéro avec son préfixe.
	 *
	 * @param string             $prefix  Préfixe ({Y} = année).
	 * @param int                $number  Numéro.
	 * @param int                $padding Nombre de chiffres.
	 * @param \DateTimeInterface $date    Date d'émission.
	 * @return string
	 */
	public static function format( $prefix, $number, $padding, \DateTimeInterface $date ) {
		$prefix = str_replace( array( '{Y}', '{y}', '{m}' ), array( $date->format( 'Y' ), $date->format( 'y' ), $date->format( 'm' ) ), $prefix );
		return $prefix . str_pad( (string) $number, max( 1, (int) $padding ), '0', STR_PAD_LEFT );
	}
}
