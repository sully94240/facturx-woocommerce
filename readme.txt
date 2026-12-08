=== Facture électronique Factur-X ===
Contributors: sully94240
Tags: facture électronique, factur-x, facturation, avoir, tva
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Une facture Factur-X (PDF + XML EN 16931) pour chaque commande WooCommerce, et un avoir pour chaque remboursement.

== Description ==

Au 1er septembre 2027, les PME, TPE et micro-entreprises françaises devront émettre leurs factures entre professionnels au format électronique. Un PDF classique ne suffira plus : il faut un fichier structuré que le logiciel du client sait lire.

Factur-X est le format le plus simple pour une boutique : c'est un PDF normal, lisible par n'importe qui, avec le XML de la facture glissé à l'intérieur. Ce plugin le produit à chaque commande, sans rien changer à votre façon de vendre.

**Ce qu'il fait**

* La facture part toute seule quand la commande passe « en cours » ou « terminée » (au choix).
* Un remboursement dans WooCommerce produit un avoir qui cite la facture d'origine.
* Les numéros se suivent sans trou, même si deux commandes tombent à la même seconde. Vous pouvez reprendre la suite de votre ancien outil.
* Vos clients professionnels saisissent leur SIREN et leur n° de TVA au paiement. Les numéros faux sont refusés.
* Micro-entreprise en franchise, client dans un autre pays de l'UE, client hors UE : la TVA et les mentions suivent.
* La facture est jointe à l'e-mail de commande et reste téléchargeable dans « Mon compte ».
* Chaque XML est contrôlé avec le schéma officiel avant d'être enregistré. S'il y a un problème, la commande n'est pas bloquée : une note vous dit quoi corriger.

**Ce qu'il ne fait pas (encore)**

* Il n'envoie pas les factures à une plateforme agréée. À partir de septembre 2027, il faudra les y déposer vous-même ou attendre la version qui le fera.
* Il ne gère pas l'e-reporting des ventes aux particuliers.
* Il ne modifie pas une facture déjà émise. La loi l'interdit : on fait un avoir.

Testé avec WooCommerce 11.3, en stockage classique et HPOS. Les factures produites passent les règles de contrôle officielles EN 16931.

== Installation ==

1. Installez et activez le plugin.
2. Dans WooCommerce > Réglages > Factur-X, renseignez votre SIREN, votre n° de TVA et votre forme juridique.
3. Vérifiez l'adresse de la boutique dans WooCommerce > Réglages > Général : c'est elle qui figure sur les factures.

Passez une commande de test : la facture apparaît dans l'encadré « Factur-X » de la commande.

== Frequently Asked Questions ==

= J'ai fait une erreur sur une facture. Je peux la corriger ? =

Non, une facture émise ne se modifie pas. Faites un remboursement (total ou partiel) dans WooCommerce : l'avoir est émis automatiquement, puis vous pouvez refaire une commande correcte.

= Mes anciennes commandes ont-elles une facture ? =

Non, seulement celles qui changent de statut après l'activation. Pour une commande payée sans facture, ouvrez-la et cliquez sur « Émettre la facture ».

= Le total de la facture diffère d'un centime de la commande =

La norme impose d'arrondir la TVA par taux, WooCommerce l'arrondit ligne par ligne. Le plugin reprend la TVA de WooCommerce quand la norme le permet, ce qui règle presque tous les cas. Sinon, une note sur la commande indique l'écart.

= Où sont stockés les fichiers ? =

Dans un dossier de wp-content/uploads au nom imprévisible et fermé aux visiteurs. Gardez-les 10 ans, comme toute facture. Désinstaller le plugin ne les supprime pas.

= Je suis en micro-entreprise =

Cochez « Franchise en base de TVA ». La mention « TVA non applicable, art. 293 B du CGI » est ajoutée et le XML est adapté.

== Screenshots ==

1. Une facture : PDF lisible, XML Factur-X intégré.
2. Les réglages, dans l'onglet Factur-X de WooCommerce.
3. L'encadré de la commande avec la facture et l'avoir.

== Changelog ==

= 0.1.0 =
* Première version.
