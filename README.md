# Facture électronique Factur-X (plugin WooCommerce)

Plugin WordPress qui émet des factures et avoirs électroniques **Factur-X (profil EN 16931)** pour les boutiques WooCommerce françaises, en vue de l'obligation d'émission du 1er septembre 2027 pour les PME, TPE et micro-entreprises.

## Ce que fait la version 0.1

- Facture émise au passage de la commande au statut choisi (« en cours » ou « terminée »).
- Avoir (type 381) émis à chaque remboursement, avec référence à la facture d'origine (BT-25). Un remboursement saisi en montant seul est réparti au prorata des taux de TVA.
- PDF/A-3 avec XML CII embarqué, validé contre le XSD officiel à chaque génération.
- Numérotation continue et atomique (MySQL `LAST_INSERT_ID`), avec reprise d'un numéro réservé si une génération échoue : jamais de trou.
- Champs SIREN/SIRET et n° de TVA au paiement (classique et blocs), clé de Luhn et clé de TVA française contrôlées.
- Catégories de TVA : S (taux normal), E (franchise en base, VATEX-FR-FRANCHISE), K (intracommunautaire), G (export), Z.
- Cadre de facturation BT-23 : B1/S1/M1, ou B2/S2/M2 pour une commande déjà payée.
- Notes PMD, PMT et AAB (pénalités, indemnité de 40 €, escompte).
- Encadré dans l'écran de commande, téléchargement sécurisé (gestionnaire ou client propriétaire), pièce jointe aux e-mails.
- Compatible HPOS.

## Extension Pro (dossier `pro/`)

Plugin séparé, vendu à part, qui s'appuie sur le plugin gratuit (`Requires Plugins`) :

- **Export comptable** : WooCommerce > Export comptable, un ZIP par mois avec les PDF Factur-X et un journal des ventes CSV (ventilation par taux, avoirs en négatif, format Excel français).
- **Envoi mensuel au comptable** : le 1er du mois, l'archive du mois précédent part par e-mail (copie à l'administrateur).
- **Présentation** : logo, couleur et texte en bas des factures (filtre `fxwc_pdf_style` du plugin gratuit).
- **Rattrapage** : action groupée « Émettre les factures Factur-X » dans la liste des commandes, dans l'ordre chronologique.

`bin/build-pro-zip.sh` produit l'archive. La gestion des licences (Freemius) reste à brancher.

## Structure

```
facture-electronique-factur-x.php   amorçage du plugin
src/Core/                 modèle de facture, XML CII, PDF, identifiants (sans WordPress, testé)
src/WP/                   réglages, paiement, numérotation, émission, téléchargements, e-mails
tests/                    tests PHPUnit du cœur
bin/fetch-validator.sh    télécharge le validateur officiel EN 16931 (schematron + Saxon)
bin/build-zip.sh          construit l'archive installable dans build/
```

## Développement

```bash
composer install
bin/fetch-validator.sh     # nécessite Java, pour les tests des règles métier EN 16931
vendor/bin/phpunit
PHP_SCOPER=chemin/vers/php-scoper bin/build-zip.sh   # archive à installer dans WordPress
```

Les tests valident cinq factures types (B2B à deux taux, micro-entreprise en franchise, avoir, TVA arrondie ligne par ligne, livraison intracommunautaire) contre le XSD **et** le schematron officiel EN 16931 (aucune erreur).

## Limites connues et points à vérifier

- **Testé sur WordPress 7.1 + WooCommerce 11.3 (et avant sur 6.9 + 10.3)** (stockage des commandes classique et HPOS) : commandes B2B et B2C, virement en attente puis émission manuelle, avoirs par article et par montant, client allemand (autoliquidation), client américain (export), micro-entreprise. Les 8 factures produites passent le schematron EN 16931 sans erreur. Pas encore testé : le paiement en blocs dans un vrai navigateur, ni un site en production.
- **Pas de transmission à une Plateforme Agréée** ni d'e-reporting B2C pour l'instant : c'est la future version payante.
- Règles françaises BR-FR non vérifiées automatiquement (seules les règles EN 16931 le sont). À confirmer avec la spécification XP Z12-012 :
  - codes BT-23 B2/S2/M2 pour une commande payée en ligne ;
  - SIREN déclaré en BT-32 (schéma FC) pour un vendeur en franchise sans n° de TVA ;
  - présence des notes PMD/PMT/AAB sur les factures aux particuliers.
- Taxes composées (plusieurs taux sur une même ligne) : seul le premier taux est retenu.
- L'archive (`bin/build-zip.sh`) préfixe les bibliothèques avec php-scoper (`FacturXWC\Vendor\…`) : testé avec un autre FPDF, FPDI et PdfParser déjà chargés par un autre plugin.
