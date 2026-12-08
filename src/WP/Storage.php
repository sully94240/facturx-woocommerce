<?php
/**
 * Stockage des fichiers de factures.
 *
 * @package FacturXWC
 */

namespace FacturXWC\WP;

defined( 'ABSPATH' ) || exit;

/**
 * Range les PDF dans un dossier protégé de wp-content/uploads.
 *
 * Les fichiers ne sont jamais servis directement : le téléchargement passe
 * par Downloads, qui vérifie les droits.
 */
class Storage {

	/**
	 * Dossier racine des factures, créé et protégé au besoin.
	 *
	 * @return string Chemin absolu avec / final.
	 */
	public static function base_dir() {
		$secret = get_option( 'fxwc_storage_secret' );
		if ( ! $secret ) {
			$secret = wp_generate_password( 16, false );
			add_option( 'fxwc_storage_secret', $secret, '', false );
		}
		$uploads = wp_upload_dir( null, false );
		$dir     = trailingslashit( $uploads['basedir'] ) . 'facturx-' . $secret . '/';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! file_exists( $dir . '.htaccess' ) ) {
			file_put_contents( $dir . '.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		if ( ! file_exists( $dir . 'index.php' ) ) {
			file_put_contents( $dir . 'index.php', "<?php\n// Silence.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return $dir;
	}

	/**
	 * Enregistre un fichier et renvoie son chemin relatif.
	 *
	 * @param string             $filename Nom du fichier.
	 * @param string             $content  Contenu.
	 * @param \DateTimeInterface $date     Date (rangement par année).
	 * @param bool               $replace  Remplacer un fichier d'une tentative précédente non finalisée.
	 * @return string
	 * @throws \RuntimeException En cas d'échec d'écriture.
	 */
	public function save( $filename, $content, \DateTimeInterface $date, $replace = false ) {
		$relative = $date->format( 'Y' ) . '/' . sanitize_file_name( $filename );
		$path     = self::base_dir() . $relative;
		wp_mkdir_p( dirname( $path ) );
		if ( file_exists( $path ) && ! $replace ) {
			throw new \RuntimeException( esc_html( 'Le fichier existe déjà, une facture émise ne peut pas être écrasée : ' . $relative ) );
		}
		if ( false === file_put_contents( $path, $content ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			throw new \RuntimeException( esc_html( 'Impossible d\'écrire la facture : ' . $relative ) );
		}
		return $relative;
	}

	/**
	 * Chemin absolu d'un fichier stocké.
	 *
	 * @param string $relative Chemin relatif.
	 * @return string Chemin absolu, ou chaîne vide si absent.
	 */
	public function path( $relative ) {
		if ( '' === (string) $relative || false !== strpos( $relative, '..' ) ) {
			return '';
		}
		$path = self::base_dir() . $relative;
		return is_readable( $path ) ? $path : '';
	}
}
