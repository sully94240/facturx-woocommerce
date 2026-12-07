<?php
/**
 * Génération du XML CII (UN/CEFACT D16B) au profil Factur-X EN 16931.
 *
 * @package FacturXWC
 */

namespace FacturXWC\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Transforme une Invoice en XML Cross Industry Invoice.
 */
class CiiXmlBuilder {

	const NS_RSM = 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100';
	const NS_RAM = 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100';
	const NS_UDT = 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100';
	const NS_QDT = 'urn:un:unece:uncefact:data:standard:QualifiedDataType:100';

	const GUIDELINE_EN16931 = 'urn:cen.eu:en16931:2017';

	/** @var \DOMDocument */
	private $doc;

	/** @var bool La facture contient de la TVA non standard qui exige un identifiant fiscal du vendeur. */
	private $needs_tax_registration = false;

	/**
	 * Construit le XML.
	 *
	 * @param Invoice $invoice Facture.
	 * @return string XML UTF-8.
	 */
	public function build( Invoice $invoice ) {
		$this->doc               = new \DOMDocument( '1.0', 'UTF-8' );
		$this->doc->formatOutput = true;

		$this->needs_tax_registration = false;
		foreach ( $invoice->lines as $line ) {
			if ( 'S' !== $line->vat_category ) {
				$this->needs_tax_registration = true;
			}
		}

		$root = $this->doc->createElementNS( self::NS_RSM, 'rsm:CrossIndustryInvoice' );
		$root->setAttributeNS( 'http://www.w3.org/2000/xmlns/', 'xmlns:qdt', self::NS_QDT );
		$root->setAttributeNS( 'http://www.w3.org/2000/xmlns/', 'xmlns:ram', self::NS_RAM );
		$root->setAttributeNS( 'http://www.w3.org/2000/xmlns/', 'xmlns:udt', self::NS_UDT );
		$this->doc->appendChild( $root );

		$this->context( $root, $invoice );
		$this->document( $root, $invoice );
		$transaction = $this->rsm( $root, 'SupplyChainTradeTransaction' );
		foreach ( $invoice->lines as $line ) {
			$this->line( $transaction, $line );
		}
		$this->agreement( $transaction, $invoice );
		$this->delivery( $transaction, $invoice );
		$this->settlement( $transaction, $invoice );

		return $this->doc->saveXML();
	}

	/**
	 * Contexte : cadre de facturation et profil.
	 *
	 * @param \DOMElement $root    Racine.
	 * @param Invoice     $invoice Facture.
	 */
	private function context( \DOMElement $root, Invoice $invoice ) {
		$context = $this->rsm( $root, 'ExchangedDocumentContext' );
		$process = $this->ram( $context, 'BusinessProcessSpecifiedDocumentContextParameter' );
		$this->ram( $process, 'ID', $invoice->business_process_code() );
		$guideline = $this->ram( $context, 'GuidelineSpecifiedDocumentContextParameter' );
		$this->ram( $guideline, 'ID', self::GUIDELINE_EN16931 );
	}

	/**
	 * En-tête du document.
	 *
	 * @param \DOMElement $root    Racine.
	 * @param Invoice     $invoice Facture.
	 */
	private function document( \DOMElement $root, Invoice $invoice ) {
		$document = $this->rsm( $root, 'ExchangedDocument' );
		$this->ram( $document, 'ID', $invoice->number );
		$this->ram( $document, 'TypeCode', $invoice->type_code );
		$this->date( $document, 'IssueDateTime', $invoice->issue_date );
		foreach ( $invoice->notes as $note ) {
			$included = $this->ram( $document, 'IncludedNote' );
			$this->ram( $included, 'Content', $note['content'] );
			if ( ! empty( $note['subject'] ) ) {
				$this->ram( $included, 'SubjectCode', $note['subject'] );
			}
		}
	}

	/**
	 * Ligne de facture (BG-25).
	 *
	 * @param \DOMElement $transaction Transaction.
	 * @param InvoiceLine $line        Ligne.
	 */
	private function line( \DOMElement $transaction, InvoiceLine $line ) {
		$item = $this->ram( $transaction, 'IncludedSupplyChainTradeLineItem' );

		$doc = $this->ram( $item, 'AssociatedDocumentLineDocument' );
		$this->ram( $doc, 'LineID', $line->id );

		$product = $this->ram( $item, 'SpecifiedTradeProduct' );
		if ( '' !== $line->seller_ref ) {
			$this->ram( $product, 'SellerAssignedID', $line->seller_ref );
		}
		$this->ram( $product, 'Name', $line->name );

		$agreement = $this->ram( $item, 'SpecifiedLineTradeAgreement' );
		$price     = $this->ram( $agreement, 'NetPriceProductTradePrice' );
		$this->ram( $price, 'ChargeAmount', $this->amount( $line->net_unit_price(), 6 ) );

		$delivery = $this->ram( $item, 'SpecifiedLineTradeDelivery' );
		$quantity = $this->ram( $delivery, 'BilledQuantity', $this->amount( $line->quantity, 4 ) );
		$quantity->setAttribute( 'unitCode', $line->unit_code );

		$settlement = $this->ram( $item, 'SpecifiedLineTradeSettlement' );
		$tax        = $this->ram( $settlement, 'ApplicableTradeTax' );
		$this->ram( $tax, 'TypeCode', 'VAT' );
		$this->ram( $tax, 'CategoryCode', $line->vat_category );
		if ( 'O' !== $line->vat_category ) {
			$this->ram( $tax, 'RateApplicablePercent', $this->amount( $line->vat_rate ) );
		}
		$summation = $this->ram( $settlement, 'SpecifiedTradeSettlementLineMonetarySummation' );
		$this->ram( $summation, 'LineTotalAmount', $this->amount( $line->net_amount ) );
	}

	/**
	 * Accord commercial : vendeur et acheteur (BG-4, BG-7).
	 *
	 * @param \DOMElement $transaction Transaction.
	 * @param Invoice     $invoice     Facture.
	 */
	private function agreement( \DOMElement $transaction, Invoice $invoice ) {
		$agreement = $this->ram( $transaction, 'ApplicableHeaderTradeAgreement' );
		if ( '' !== $invoice->buyer_reference ) {
			$this->ram( $agreement, 'BuyerReference', $invoice->buyer_reference );
		}
		$this->party( $agreement, 'SellerTradeParty', $invoice->seller, true );
		$this->party( $agreement, 'BuyerTradeParty', $invoice->buyer, false );
		if ( '' !== $invoice->buyer_order_ref ) {
			$order = $this->ram( $agreement, 'BuyerOrderReferencedDocument' );
			$this->ram( $order, 'IssuerAssignedID', $invoice->buyer_order_ref );
		}
	}

	/**
	 * Une partie (vendeur ou acheteur).
	 *
	 * @param \DOMElement $parent    Parent.
	 * @param string      $tag       Nom de l'élément.
	 * @param Party       $party     Partie.
	 * @param bool        $is_seller Vendeur.
	 */
	private function party( \DOMElement $parent, $tag, Party $party, $is_seller ) {
		$node = $this->ram( $parent, $tag );
		$this->ram( $node, 'Name', $party->name );
		if ( $is_seller && '' !== $party->legal_info ) {
			$this->ram( $node, 'Description', $party->legal_info );
		}

		if ( '' !== $party->siren ) {
			$legal = $this->ram( $node, 'SpecifiedLegalOrganization' );
			$id    = $this->ram( $legal, 'ID', $party->siren );
			$id->setAttribute( 'schemeID', '0002' );
		}

		$address = $this->ram( $node, 'PostalTradeAddress' );
		if ( '' !== $party->postcode ) {
			$this->ram( $address, 'PostcodeCode', $party->postcode );
		}
		if ( '' !== $party->address_line1 ) {
			$this->ram( $address, 'LineOne', $party->address_line1 );
		}
		if ( '' !== $party->address_line2 ) {
			$this->ram( $address, 'LineTwo', $party->address_line2 );
		}
		if ( '' !== $party->city ) {
			$this->ram( $address, 'CityName', $party->city );
		}
		$this->ram( $address, 'CountryID', $party->country ? $party->country : 'FR' );

		$electronic = $party->electronic_address;
		$scheme     = $party->electronic_address_scheme;
		if ( '' === $electronic && '' !== $party->siren ) {
			$electronic = $party->siren;
			$scheme     = '0225';
		}
		if ( '' === $electronic && ! $is_seller && '' !== $party->email ) {
			$electronic = $party->email;
			$scheme     = 'EM';
		}
		if ( '' !== $electronic ) {
			$uri = $this->ram( $node, 'URIUniversalCommunication' );
			$id  = $this->ram( $uri, 'URIID', $electronic );
			$id->setAttribute( 'schemeID', $scheme );
		}

		if ( '' !== $party->vat_number ) {
			$registration = $this->ram( $node, 'SpecifiedTaxRegistration' );
			$id           = $this->ram( $registration, 'ID', $party->vat_number );
			$id->setAttribute( 'schemeID', 'VA' );
		} elseif ( $is_seller && $this->needs_tax_registration && '' !== $party->siren ) {
			// Vendeur sans numéro de TVA (franchise en base) : la norme exige un
			// identifiant fiscal (BR-E-02). Le SIREN est déclaré en tant que BT-32.
			$registration = $this->ram( $node, 'SpecifiedTaxRegistration' );
			$id           = $this->ram( $registration, 'ID', $party->siren );
			$id->setAttribute( 'schemeID', 'FC' );
		}
	}

	/**
	 * Indique si une ligne relève de la catégorie de TVA donnée.
	 *
	 * @param Invoice $invoice  Facture.
	 * @param string  $category Catégorie (S, K, E...).
	 * @return bool
	 */
	private function has_category( Invoice $invoice, $category ) {
		foreach ( $invoice->lines as $line ) {
			if ( $category === $line->vat_category ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Livraison (BG-13).
	 *
	 * @param \DOMElement $transaction Transaction.
	 * @param Invoice     $invoice     Facture.
	 */
	private function delivery( \DOMElement $transaction, Invoice $invoice ) {
		$delivery = $this->ram( $transaction, 'ApplicableHeaderTradeDelivery' );
		$party    = $invoice->ship_to;
		// Livraison intracommunautaire : le pays de livraison est obligatoire (BR-IC-12).
		if ( ! $party && $this->has_category( $invoice, 'K' ) ) {
			$party = $invoice->buyer;
		}
		if ( $party ) {
			$ship_to = $this->ram( $delivery, 'ShipToTradeParty' );
			if ( '' !== $party->name ) {
				$this->ram( $ship_to, 'Name', $party->name );
			}
			$address = $this->ram( $ship_to, 'PostalTradeAddress' );
			if ( '' !== $party->postcode ) {
				$this->ram( $address, 'PostcodeCode', $party->postcode );
			}
			if ( '' !== $party->address_line1 ) {
				$this->ram( $address, 'LineOne', $party->address_line1 );
			}
			if ( '' !== $party->address_line2 ) {
				$this->ram( $address, 'LineTwo', $party->address_line2 );
			}
			if ( '' !== $party->city ) {
				$this->ram( $address, 'CityName', $party->city );
			}
			$this->ram( $address, 'CountryID', $party->country ? $party->country : 'FR' );
		}
		if ( $invoice->delivery_date ) {
			$event = $this->ram( $delivery, 'ActualDeliverySupplyChainEvent' );
			$this->date( $event, 'OccurrenceDateTime', $invoice->delivery_date );
		}
	}

	/**
	 * Règlement : moyens de paiement, TVA et totaux (BG-16, BG-23, BG-22).
	 *
	 * @param \DOMElement $transaction Transaction.
	 * @param Invoice     $invoice     Facture.
	 */
	private function settlement( \DOMElement $transaction, Invoice $invoice ) {
		$settlement = $this->ram( $transaction, 'ApplicableHeaderTradeSettlement' );
		$this->ram( $settlement, 'PaymentReference', $invoice->number );
		$this->ram( $settlement, 'InvoiceCurrencyCode', $invoice->currency );

		$means = $this->ram( $settlement, 'SpecifiedTradeSettlementPaymentMeans' );
		$this->ram( $means, 'TypeCode', $invoice->payment_means_code );
		if ( '' !== $invoice->payment_means_label ) {
			$this->ram( $means, 'Information', $invoice->payment_means_label );
		}
		if ( '' !== $invoice->iban && in_array( $invoice->payment_means_code, array( '30', '58' ), true ) ) {
			$account = $this->ram( $means, 'PayeePartyCreditorFinancialAccount' );
			$this->ram( $account, 'IBANID', str_replace( ' ', '', $invoice->iban ) );
		}

		foreach ( $invoice->vat_breakdown() as $group ) {
			$tax = $this->ram( $settlement, 'ApplicableTradeTax' );
			$this->ram( $tax, 'CalculatedAmount', $this->amount( $group['tax'] ) );
			$this->ram( $tax, 'TypeCode', 'VAT' );
			$reason = $this->exemption_reason( $invoice, $group['category'] );
			if ( '' !== $reason ) {
				$this->ram( $tax, 'ExemptionReason', $reason );
			}
			$this->ram( $tax, 'BasisAmount', $this->amount( $group['basis'] ) );
			$this->ram( $tax, 'CategoryCode', $group['category'] );
			if ( 'E' === $group['category'] && '' !== $invoice->vat_exemption_code ) {
				$this->ram( $tax, 'ExemptionReasonCode', $invoice->vat_exemption_code );
			}
			if ( 'O' !== $group['category'] ) {
				$this->ram( $tax, 'RateApplicablePercent', $this->amount( $group['rate'] ) );
			}
		}

		if ( '' !== $invoice->payment_terms || $invoice->due_date ) {
			$terms = $this->ram( $settlement, 'SpecifiedTradePaymentTerms' );
			if ( '' !== $invoice->payment_terms ) {
				$this->ram( $terms, 'Description', $invoice->payment_terms );
			}
			if ( $invoice->due_date ) {
				$this->date( $terms, 'DueDateDateTime', $invoice->due_date );
			}
		}

		$summation = $this->ram( $settlement, 'SpecifiedTradeSettlementHeaderMonetarySummation' );
		$this->ram( $summation, 'LineTotalAmount', $this->amount( $invoice->line_total() ) );
		$this->ram( $summation, 'TaxBasisTotalAmount', $this->amount( $invoice->line_total() ) );
		$tax_total = $this->ram( $summation, 'TaxTotalAmount', $this->amount( $invoice->tax_total() ) );
		$tax_total->setAttribute( 'currencyID', $invoice->currency );
		$this->ram( $summation, 'GrandTotalAmount', $this->amount( $invoice->grand_total() ) );
		$this->ram( $summation, 'TotalPrepaidAmount', $this->amount( $invoice->prepaid_amount() ) );
		$this->ram( $summation, 'DuePayableAmount', $this->amount( $invoice->due_amount() ) );

		if ( '' !== $invoice->preceding_invoice_number ) {
			$reference = $this->ram( $settlement, 'InvoiceReferencedDocument' );
			$this->ram( $reference, 'IssuerAssignedID', $invoice->preceding_invoice_number );
			if ( $invoice->preceding_invoice_date ) {
				$formatted = $this->ram( $reference, 'FormattedIssueDateTime' );
				$string    = $this->doc->createElementNS( self::NS_QDT, 'qdt:DateTimeString', $invoice->preceding_invoice_date->format( 'Ymd' ) );
				$string->setAttribute( 'format', '102' );
				$formatted->appendChild( $string );
			}
		}
	}

	/**
	 * Motif d'exonération requis pour les catégories E, AE, K, G et O.
	 *
	 * @param Invoice $invoice  Facture.
	 * @param string  $category Catégorie.
	 * @return string
	 */
	private function exemption_reason( Invoice $invoice, $category ) {
		switch ( $category ) {
			case 'E':
				return '' !== $invoice->vat_exemption_reason ? $invoice->vat_exemption_reason : 'Exonération de TVA';
			case 'AE':
				return 'Autoliquidation';
			case 'K':
				return 'Livraison intracommunautaire exonérée, article 262 ter I du CGI';
			case 'G':
				return 'Exportation hors UE exonérée, article 262 I du CGI';
			case 'O':
				return 'Hors champ d\'application de la TVA';
			default:
				return '';
		}
	}

	/**
	 * Ajoute un élément rsm.
	 *
	 * @param \DOMElement $parent Parent.
	 * @param string      $name   Nom local.
	 * @return \DOMElement
	 */
	private function rsm( \DOMElement $parent, $name ) {
		$element = $this->doc->createElementNS( self::NS_RSM, 'rsm:' . $name );
		$parent->appendChild( $element );
		return $element;
	}

	/**
	 * Ajoute un élément ram, avec un texte éventuel.
	 *
	 * @param \DOMElement $parent Parent.
	 * @param string      $name   Nom local.
	 * @param string|null $value  Texte.
	 * @return \DOMElement
	 */
	private function ram( \DOMElement $parent, $name, $value = null ) {
		$element = $this->doc->createElementNS( self::NS_RAM, 'ram:' . $name );
		if ( null !== $value ) {
			$element->appendChild( $this->doc->createTextNode( (string) $value ) );
		}
		$parent->appendChild( $element );
		return $element;
	}

	/**
	 * Ajoute une date au format 102 (AAAAMMJJ).
	 *
	 * @param \DOMElement        $parent Parent.
	 * @param string             $name   Nom local.
	 * @param \DateTimeInterface $date   Date.
	 */
	private function date( \DOMElement $parent, $name, $date ) {
		$wrapper = $this->ram( $parent, $name );
		$string  = $this->doc->createElementNS( self::NS_UDT, 'udt:DateTimeString', $date->format( 'Ymd' ) );
		$string->setAttribute( 'format', '102' );
		$wrapper->appendChild( $string );
	}

	/**
	 * Formate un montant décimal sans séparateur de milliers.
	 *
	 * @param float $value    Valeur.
	 * @param int   $decimals Décimales maximum.
	 * @return string
	 */
	private function amount( $value, $decimals = 2 ) {
		$formatted = number_format( (float) $value, $decimals, '.', '' );
		if ( $decimals > 2 ) {
			$formatted = rtrim( rtrim( $formatted, '0' ), '.' );
			if ( false === strpos( $formatted, '.' ) ) {
				$formatted .= '.00';
			} elseif ( strlen( substr( strrchr( $formatted, '.' ), 1 ) ) < 2 ) {
				$formatted .= '0';
			}
		}
		if ( '-0.00' === $formatted ) {
			$formatted = '0.00';
		}
		return $formatted;
	}
}
