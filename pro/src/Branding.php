<?php
/**
 * Logo, couleur et pied de page des factures.
 *
 * @package FacturXWCPro
 */

namespace FacturXWCPro;

defined( 'ABSPATH' ) || exit;

/**
 * Ajoute les réglages de présentation et les applique au PDF.
 */
class Branding {

	/**
	 * Branche les hooks.
	 */
	public function register() {
		add_filter( 'fxwc_settings_fields', array( $this, 'fields' ) );
		add_filter( 'fxwc_pdf_style', array( $this, 'style' ) );
	}

	/**
	 * Réglages ajoutés à l'onglet Factur-X.
	 *
	 * @param array $fields Champs.
	 * @return array
	 */
	public function fields( $fields ) {
		$fields[] = array(
			'title' => __( 'Présentation des factures', 'facture-electronique-factur-x-pro' ),
			'type'  => 'title',
			'id'    => 'fxwcp_branding_section',
		);
		$fields[] = array(
			'title'       => __( 'Logo', 'facture-electronique-factur-x-pro' ),
			'id'          => 'fxwcp_logo_url',
			'type'        => 'text',
			'placeholder' => 'https://…/wp-content/uploads/logo.png',
			'desc'        => __( 'Adresse d\'une image PNG ou JPEG de votre médiathèque. Elle est imprimée sur 16 mm de haut.', 'facture-electronique-factur-x-pro' ),
			'css'         => 'width:100%;max-width:560px',
		);
		$fields[] = array(
			'title'   => __( 'Couleur', 'facture-electronique-factur-x-pro' ),
			'id'      => 'fxwcp_color',
			'type'    => 'color',
			'default' => '',
			'desc'    => __( 'Titre et en-tête du tableau. Laissez vide pour du noir et gris.', 'facture-electronique-factur-x-pro' ),
		);
		$fields[] = array(
			'title' => __( 'Texte en bas de facture', 'facture-electronique-factur-x-pro' ),
			'id'    => 'fxwcp_footer',
			'type'  => 'text',
			'desc'  => __( 'Par exemple : « Merci de votre commande ! » ou vos horaires.', 'facture-electronique-factur-x-pro' ),
			'css'   => 'width:100%;max-width:560px',
		);
		$fields[] = array(
			'type' => 'sectionend',
			'id'   => 'fxwcp_branding_section',
		);
		return $fields;
	}

	/**
	 * Style transmis au générateur.
	 *
	 * @param array $style Style.
	 * @return array
	 */
	public function style( $style ) {
		$style['logo']   = self::local_path( (string) get_option( 'fxwcp_logo_url', '' ) );
		$style['color']  = (string) get_option( 'fxwcp_color', '' );
		$style['footer'] = (string) get_option( 'fxwcp_footer', '' );
		return $style;
	}

	/**
	 * Chemin sur le disque d'une image de la médiathèque.
	 *
	 * @param string $url Adresse.
	 * @return string Chemin, ou chaîne vide si l'image n'est pas sur ce site.
	 */
	public static function local_path( $url ) {
		if ( '' === $url ) {
			return '';
		}
		$uploads = wp_get_upload_dir();
		$base    = set_url_scheme( $uploads['baseurl'] );
		$url     = set_url_scheme( $url );
		if ( 0 !== strpos( $url, $base . '/' ) ) {
			return '';
		}
		$relative = rawurldecode( substr( $url, strlen( $base ) + 1 ) );
		$path     = realpath( $uploads['basedir'] . '/' . $relative );
		$root     = realpath( $uploads['basedir'] );
		return ( $path && $root && 0 === strpos( $path, $root . DIRECTORY_SEPARATOR ) ) ? $path : '';
	}
}
