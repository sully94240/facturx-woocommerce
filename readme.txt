=== Factur-X pour WooCommerce ===
Contributors: sully94240
Tags: facture électronique, factur-x, woocommerce, facturation, en16931
Requires at least: 6.4
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Factures et avoirs électroniques au format Factur-X (EN 16931) pour la réforme française de la facturation électronique.

== Description ==

À partir du 1er septembre 2027, toutes les entreprises françaises, PME, TPE et micro-entreprises comprises, doivent émettre leurs factures au format électronique. Factur-X pour WooCommerce produit automatiquement, pour chaque commande, une facture Factur-X : un PDF lisible qui embarque le fichier XML structuré exigé par la réforme.

* Facture émise automatiquement quand la commande passe « en cours » ou « terminée ».
* Avoir émis automatiquement à chaque remboursement, avec référence à la facture d'origine.
* Format Factur-X, profil EN 16931, XML validé contre le schéma officiel à chaque génération.
* Numérotation continue et sans trou, y compris si deux commandes arrivent au même instant.
* Reprise de numérotation d'un ancien outil.
* Champs SIREN / SIRET et n° de TVA au paiement, avec contrôle de la clé (paiement classique et en blocs).
* Franchise en base de TVA (mention « TVA non applicable, art. 293 B du CGI »).
* Mentions obligatoires : pénalités de retard, indemnité forfaitaire de 40 €, escompte.
* Facture jointe aux e-mails client et téléchargeable depuis « Mon compte ».
* Compatible HPOS (stockage des commandes haute performance).

Ce plugin est une solution de génération de factures. Il ne transmet pas encore les factures à une Plateforme Agréée (PA).

== Installation ==

1. Installez et activez le plugin.
2. Allez dans WooCommerce > Réglages > Factur-X et renseignez votre SIREN et votre n° de TVA.
3. Vérifiez l'adresse de la boutique dans WooCommerce > Réglages > Général.

== Frequently Asked Questions ==

= Puis-je modifier une facture déjà émise ? =

Non, c'est interdit par la loi. Faites un remboursement dans WooCommerce : un avoir est émis automatiquement.

= Le total de la facture diffère d'un centime de celui de la commande. Pourquoi ? =

WooCommerce arrondit la TVA ligne par ligne, la norme EN 16931 impose de l'arrondir par taux. Une note est ajoutée à la commande quand cela arrive.

== Changelog ==

= 0.1.0 =
* Première version : factures et avoirs Factur-X EN 16931, numérotation continue, champs professionnels au paiement.
