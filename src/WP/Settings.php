<?php
/**
 * Onglet de réglages dans WooCommerce.
 *
 * @package FacturXWC
 */

namespace FacturXWC\WP;

defined( 'ABSPATH' ) || exit;

use FacturXWC\Core\Identifiers;
use FacturXWC\Core\Invoice;
use FacturXWC\Core\Party;

/**
 * Réglages stockés dans les options WordPress (préfixe fxwc_).
 */
class Settings {

	/** Page d'achat de l'extension Pro. */
	const PRO_URL = 'https://checkout.freemius.com/plugin/47965/plan/84513/';

	const TAB = 'facturx';

	/**
	 * Valeurs par défaut.
	 *
	 * @return array<string, string>
	 */
	public static function defaults() {
		return array(
			'fxwc_seller_name'       => '',
			'fxwc_seller_siren'      => '',
			'fxwc_seller_vat'        => '',
			'fxwc_seller_email'      => '',
			'fxwc_nature'            => Invoice::NATURE_GOODS,
			'fxwc_vat_franchise'     => 'no',
			'fxwc_franchise_reason'  => 'TVA non applicable, art. 293 B du CGI',
			'fxwc_trigger_status'    => 'processing',
			'fxwc_invoice_prefix'    => 'F-{Y}-',
			'fxwc_credit_prefix'     => 'AV-{Y}-',
			'fxwc_number_padding'    => '5',
			'fxwc_iban'              => '',
			'fxwc_payment_terms'     => 'Paiement à réception de facture.',
			'fxwc_note_pmd'          => 'En cas de retard de paiement, pénalités au taux de 3 fois le taux d\'intérêt légal.',
			'fxwc_note_pmt'          => 'Indemnité forfaitaire pour frais de recouvrement en cas de retard de paiement : 40 €.',
			'fxwc_note_aab'          => 'Pas d\'escompte pour paiement anticipé.',
			'fxwc_attach_to_emails'  => 'yes',
			'fxwc_checkout_fields'   => 'yes',
		);
	}

	/**
	 * Lit un réglage.
	 *
	 * @param string $key Nom de l'option.
	 * @return string
	 */
	public function get( $key ) {
		$defaults = self::defaults();
		$default  = isset( $defaults[ $key ] ) ? $defaults[ $key ] : '';
		return (string) get_option( $key, $default );
	}

	/**
	 * Indique si une case est cochée.
	 *
	 * @param string $key Nom de l'option.
	 * @return bool
	 */
	public function enabled( $key ) {
		return 'yes' === $this->get( $key );
	}

	/**
	 * Construit le vendeur à partir des réglages et de l'adresse de la boutique.
	 *
	 * @return Party
	 */
	public function seller() {
		$seller                = new Party();
		$seller->name          = $this->get( 'fxwc_seller_name' ) ? $this->get( 'fxwc_seller_name' ) : get_bloginfo( 'name' );
		$seller->siren         = Identifiers::siren_from( $this->get( 'fxwc_seller_siren' ) );
		$seller->vat_number    = Identifiers::normalize( $this->get( 'fxwc_seller_vat' ) );
		$seller->legal_info    = trim( $this->get( 'fxwc_seller_legal' ) );
		$seller->email         = $this->get( 'fxwc_seller_email' ) ? $this->get( 'fxwc_seller_email' ) : get_option( 'woocommerce_email_from_address', '' );
		$seller->address_line1 = (string) get_option( 'woocommerce_store_address', '' );
		$seller->address_line2 = (string) get_option( 'woocommerce_store_address_2', '' );
		$seller->city          = (string) get_option( 'woocommerce_store_city', '' );
		$seller->postcode      = (string) get_option( 'woocommerce_store_postcode', '' );
		$country               = explode( ':', (string) get_option( 'woocommerce_default_country', 'FR' ) );
		$seller->country       = $country[0] ? $country[0] : 'FR';
		if ( $this->enabled( 'fxwc_vat_franchise' ) ) {
			$seller->vat_number = '';
		}
		return $seller;
	}

	/**
	 * Liste des problèmes bloquants pour émettre une facture conforme.
	 *
	 * @return string[]
	 */
	public function missing_requirements() {
		$problems = array();
		if ( '' === Identifiers::siren_from( $this->get( 'fxwc_seller_siren' ) ) ) {
			$problems[] = __( 'SIREN du vendeur manquant ou invalide.', 'facture-electronique-factur-x' );
		}
		if ( ! $this->enabled( 'fxwc_vat_franchise' ) && ! Identifiers::is_valid_vat( $this->get( 'fxwc_seller_vat' ) ) ) {
			$problems[] = __( 'Numéro de TVA intracommunautaire du vendeur manquant ou invalide.', 'facture-electronique-factur-x' );
		}
		if ( '' === (string) get_option( 'woocommerce_store_address', '' ) || '' === (string) get_option( 'woocommerce_store_postcode', '' ) ) {
			$problems[] = __( 'Adresse de la boutique incomplète (WooCommerce > Réglages > Général).', 'facture-electronique-factur-x' );
		}
		return $problems;
	}

	/**
	 * Branche l'onglet de réglages.
	 */
	public function register() {
		add_filter( 'woocommerce_settings_tabs_array', array( $this, 'add_tab' ), 50 );
		add_action( 'woocommerce_settings_tabs_' . self::TAB, array( $this, 'output' ) );
		add_action( 'woocommerce_update_options_' . self::TAB, array( $this, 'save' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	/**
	 * Ajoute l'onglet.
	 *
	 * @param array $tabs Onglets.
	 * @return array
	 */
	public function add_tab( $tabs ) {
		$tabs[ self::TAB ] = __( 'Factur-X', 'facture-electronique-factur-x' );
		return $tabs;
	}

	/**
	 * Affiche les réglages.
	 */
	public function output() {
		woocommerce_admin_fields( $this->fields() );
	}

	/**
	 * Enregistre les réglages après validation.
	 */
	public function save() {
		$fields = array_filter(
			$this->fields(),
			static function ( $field ) {
				return ! isset( $field['id'] ) || 0 !== strpos( $field['id'], 'fxwc_next_' );
			}
		);
		$previous_siren = $this->get( 'fxwc_seller_siren' );
		$previous_vat   = $this->get( 'fxwc_seller_vat' );
		woocommerce_update_options( $fields );

		$siren = Identifiers::siren_from( $this->get( 'fxwc_seller_siren' ) );
		if ( '' !== $this->get( 'fxwc_seller_siren' ) && '' === $siren ) {
			// Une saisie invalide ne remplace pas l'identifiant déjà enregistré.
			update_option( 'fxwc_seller_siren', $previous_siren );
			\WC_Admin_Settings::add_error( __( 'Le SIREN saisi est invalide (9 chiffres, clé de contrôle).', 'facture-electronique-factur-x' ) );
		} elseif ( '' !== $siren ) {
			update_option( 'fxwc_seller_siren', $siren );
		}

		$vat = Identifiers::normalize( $this->get( 'fxwc_seller_vat' ) );
		if ( '' !== $vat && ! Identifiers::is_valid_vat( $vat ) ) {
			update_option( 'fxwc_seller_vat', $previous_vat );
			\WC_Admin_Settings::add_error( __( 'Le numéro de TVA intracommunautaire saisi est invalide.', 'facture-electronique-factur-x' ) );
		} else {
			update_option( 'fxwc_seller_vat', $vat );
		}

		foreach ( array( 'invoice', 'credit' ) as $sequence ) {
			$field = 'fxwc_next_' . $sequence;
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce vérifié par WooCommerce.
			if ( isset( $_POST[ $field ] ) && '' !== $_POST[ $field ] ) {
				$requested = absint( wp_unslash( $_POST[ $field ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
				if ( ! Numbering::set_next( $sequence, $requested ) ) {
					\WC_Admin_Settings::add_error( __( 'Le prochain numéro ne peut pas revenir en arrière : la numérotation doit rester continue.', 'facture-electronique-factur-x' ) );
				}
			}
		}
	}

	/**
	 * Avertit l'administrateur si la configuration est incomplète.
	 */
	public function notice() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$problems = $this->missing_requirements();
		if ( empty( $problems ) ) {
			return;
		}
		$url = admin_url( 'admin.php?page=wc-settings&tab=' . self::TAB );
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Facture électronique Factur-X', 'facture-electronique-factur-x' ) . '</strong> : ';
		echo esc_html( implode( ' ', $problems ) );
		echo ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Compléter les réglages', 'facture-electronique-factur-x' ) . '</a></p></div>';
	}

	/**
	 * Définition des champs.
	 *
	 * @return array
	 */
	private function fields() {
		$d = self::defaults();
		$fields = array(
			array(
				'title' => __( 'Vendeur', 'facture-electronique-factur-x' ),
				'type'  => 'title',
				'desc'  => __( 'L\'adresse est celle de la boutique (WooCommerce > Réglages > Général).', 'facture-electronique-factur-x' ),
				'id'    => 'fxwc_seller_section',
			),
			array(
				'title'       => __( 'Raison sociale', 'facture-electronique-factur-x' ),
				'id'          => 'fxwc_seller_name',
				'type'        => 'text',
				'placeholder' => get_bloginfo( 'name' ),
			),
			array(
				'title'       => __( 'Forme juridique, capital, RCS', 'facture-electronique-factur-x' ),
				'id'          => 'fxwc_seller_legal',
				'type'        => 'text',
				'placeholder' => 'SARL au capital de 10 000 € - RCS Paris 732 829 320',
				'desc'        => __( 'Obligatoire pour une société. Pour une micro-entreprise : « EI » suivi de votre nom.', 'facture-electronique-factur-x' ),
				'css'         => 'min-width:400px',
			),
			array(
				'title' => __( 'SIREN', 'facture-electronique-factur-x' ),
				'id'    => 'fxwc_seller_siren',
				'type'  => 'text',
				'desc'  => __( '9 chiffres. Un SIRET est accepté et converti.', 'facture-electronique-factur-x' ),
			),
			array(
				'title' => __( 'N° de TVA intracommunautaire', 'facture-electronique-factur-x' ),
				'id'    => 'fxwc_seller_vat',
				'type'  => 'text',
			),
			array(
				'title'   => __( 'Franchise en base de TVA', 'facture-electronique-factur-x' ),
				'id'      => 'fxwc_vat_franchise',
				'type'    => 'checkbox',
				'default' => $d['fxwc_vat_franchise'],
				'desc'    => __( 'Je ne facture pas la TVA (micro-entreprise en franchise).', 'facture-electronique-factur-x' ),
			),
			array(
				'title'   => __( 'Mention de franchise', 'facture-electronique-factur-x' ),
				'id'      => 'fxwc_franchise_reason',
				'type'    => 'text',
				'default' => $d['fxwc_franchise_reason'],
			),
			array(
				'title'   => __( 'E-mail de facturation', 'facture-electronique-factur-x' ),
				'id'      => 'fxwc_seller_email',
				'type'    => 'email',
				'default' => '',
			),
			array(
				'title'   => __( 'Nature des opérations', 'facture-electronique-factur-x' ),
				'id'      => 'fxwc_nature',
				'type'    => 'select',
				'default' => $d['fxwc_nature'],
				'options' => array(
					Invoice::NATURE_GOODS    => __( 'Livraisons de biens', 'facture-electronique-factur-x' ),
					Invoice::NATURE_SERVICES => __( 'Prestations de services', 'facture-electronique-factur-x' ),
					Invoice::NATURE_MIXED    => __( 'Mixte', 'facture-electronique-factur-x' ),
				),
			),
			array(
				'title' => __( 'IBAN', 'facture-electronique-factur-x' ),
				'id'    => 'fxwc_iban',
				'type'  => 'text',
				'desc'  => __( 'Affiché pour les commandes payées par virement.', 'facture-electronique-factur-x' ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'fxwc_seller_section',
			),
			array(
				'title' => __( 'Factures', 'facture-electronique-factur-x' ),
				'type'  => 'title',
				'id'    => 'fxwc_invoice_section',
			),
			array(
				'title'   => __( 'Émettre la facture quand la commande passe à', 'facture-electronique-factur-x' ),
				'id'      => 'fxwc_trigger_status',
				'type'    => 'select',
				'default' => $d['fxwc_trigger_status'],
				'options' => array(
					'processing' => __( 'En cours', 'facture-electronique-factur-x' ),
					'completed'  => __( 'Terminée', 'facture-electronique-factur-x' ),
				),
			),
			array(
				'title'   => __( 'Préfixe des factures', 'facture-electronique-factur-x' ),
				'id'      => 'fxwc_invoice_prefix',
				'type'    => 'text',
				'default' => $d['fxwc_invoice_prefix'],
				'desc'    => __( '{Y} est remplacé par l\'année.', 'facture-electronique-factur-x' ),
			),
			array(
				'title'   => __( 'Préfixe des avoirs', 'facture-electronique-factur-x' ),
				'id'      => 'fxwc_credit_prefix',
				'type'    => 'text',
				'default' => $d['fxwc_credit_prefix'],
			),
			array(
				'title'             => __( 'Prochain numéro de facture', 'facture-electronique-factur-x' ),
				'id'                => 'fxwc_next_invoice',
				'type'              => 'number',
				'value'             => (string) Numbering::peek( 'invoice' ),
				'desc'              => __( 'Pour reprendre la numérotation d\'un ancien outil. Ne peut qu\'augmenter.', 'facture-electronique-factur-x' ),
				'custom_attributes' => array( 'min' => '1' ),
			),
			array(
				'title'             => __( 'Prochain numéro d\'avoir', 'facture-electronique-factur-x' ),
				'id'                => 'fxwc_next_credit',
				'type'              => 'number',
				'value'             => (string) Numbering::peek( 'credit' ),
				'custom_attributes' => array( 'min' => '1' ),
			),
			array(
				'title'   => __( 'Joindre aux e-mails', 'facture-electronique-factur-x' ),
				'id'      => 'fxwc_attach_to_emails',
				'type'    => 'checkbox',
				'default' => $d['fxwc_attach_to_emails'],
				'desc'    => __( 'Joindre la facture aux e-mails « commande en cours », « commande terminée » et « remboursement ».', 'facture-electronique-factur-x' ),
			),
			array(
				'title'   => __( 'Champs professionnels au paiement', 'facture-electronique-factur-x' ),
				'id'      => 'fxwc_checkout_fields',
				'type'    => 'checkbox',
				'default' => $d['fxwc_checkout_fields'],
				'desc'    => __( 'Ajouter les champs SIREN et n° de TVA (facultatifs) au formulaire de commande.', 'facture-electronique-factur-x' ),
			),
			array(
				'title'   => __( 'Conditions de paiement', 'facture-electronique-factur-x' ),
				'id'      => 'fxwc_payment_terms',
				'type'    => 'text',
				'default' => $d['fxwc_payment_terms'],
			),
			array(
				'title'   => __( 'Mention pénalités de retard', 'facture-electronique-factur-x' ),
				'id'      => 'fxwc_note_pmd',
				'type'    => 'textarea',
				'default' => $d['fxwc_note_pmd'],
			),
			array(
				'title'   => __( 'Mention indemnité forfaitaire', 'facture-electronique-factur-x' ),
				'id'      => 'fxwc_note_pmt',
				'type'    => 'textarea',
				'default' => $d['fxwc_note_pmt'],
			),
			array(
				'title'   => __( 'Mention escompte', 'facture-electronique-factur-x' ),
				'id'      => 'fxwc_note_aab',
				'type'    => 'textarea',
				'default' => $d['fxwc_note_aab'],
			),
			array(
				'type' => 'sectionend',
				'id'   => 'fxwc_invoice_section',
			),
		);
		// Champs assez larges pour lire les mentions sans faire défiler.
		foreach ( $fields as $k => $field ) {
			if ( isset( $field['type'] ) && in_array( $field['type'], array( 'text', 'email', 'textarea' ), true ) && ! isset( $field['css'] ) && 0 !== strpos( $field['id'], 'fxwc_next_' ) ) {
				$fields[ $k ]['css'] = 'textarea' === $field['type'] ? 'width:100%;max-width:560px;height:4.5em' : 'width:100%;max-width:560px';
			}
		}
		if ( ! class_exists( 'FacturXWCPro\\License' ) ) {
			$fields[] = array(
				'title' => __( 'Version Pro', 'facture-electronique-factur-x' ),
				'type'  => 'title',
				/* translators: %s: lien vers la page d'achat */
				'desc'  => sprintf( __( 'Export du mois pour votre comptable (PDF + journal des ventes), envoi automatique le 1er du mois, logo et couleur sur les factures, factures des anciennes commandes. 14 jours d\'essai gratuit. %s', 'facture-electronique-factur-x' ), '<a href="' . esc_url( self::PRO_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'Voir la version Pro', 'facture-electronique-factur-x' ) . '</a>' ),
				'id'    => 'fxwc_pro_section',
			);
			$fields[] = array(
				'type' => 'sectionend',
				'id'   => 'fxwc_pro_section',
			);
		}
		/**
		 * Filtre les champs de l'onglet Factur-X (utilisé par les extensions).
		 *
		 * @param array $fields Champs au format WooCommerce.
		 */
		return apply_filters( 'fxwc_settings_fields', $fields );
	}
}
