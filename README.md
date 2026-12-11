# Platinium Auto

Projet pédagogique de gestion d’une agence de location de voitures de luxe, développé en PHP et MySQL. Le parc, les tarifs et les photos de démonstration ne correspondent pas à une offre commerciale réelle.

## Fonctionnalités

- Catalogue avec filtres, périodes et fiches de véhicules.
- Location de 24 h minimum, facturation par tranches supplémentaires de 12 h.
- Comptes clients, employés et propriétaire ; accès aux données selon le rôle.
- Réservations, justificatifs privés et vérification par l’agence.
- Contrats PDF et simulation locale du paiement initial.
- Départs, retours, frais de retard et de carburant.
- Nettoyage/révision, entretien et réparation avec remise à disposition contrôlée.
- Annulations avec décision de l’agence et remboursements simulés.
- Règlement séparé des suppléments et récapitulatif final téléchargeable en PDF.
- Gestion du parc, galerie photo et comptes employés pour le propriétaire.
- Tableau de bord, recherche des dossiers et suivi des suppléments.
- Consultation de l’historique des actions par le propriétaire.

## Technologies

PHP 8.4, MySQL 8.4 / InnoDB, PDO, HTML, CSS, Bootstrap, JavaScript et Dompdf installé avec Composer. Environnement de développement : WAMP sous Windows.

## Installation sur l’environnement de développement

1. Placer le projet complet dans `C:\wamp64\www\platinium-auto`.
2. Exécuter `composer install` à la racine du projet pour installer les versions du fichier `composer.lock`.
3. Pour une **base neuve uniquement**, exécuter les scripts existants de création et de données initiales, puis `database/07_pack_integration.sql`. Pour une **base existante**, sauvegarder et exécuter uniquement le script d’intégration.
4. Copier `config/local.example.php` vers `config/local.php` et renseigner les paramètres de sa propre base. Ne pas publier ce fichier.
5. Vérifier les dossiers privés configurés pour les documents clients et les contrats, hors du répertoire public WAMP. Le projet utilise actuellement `C:\wamp64\platinium-auto-prive\documents` et le sous-dossier voisin `contrats`.
6. Vérifier que PHP dispose de PDO MySQL, Fileinfo, GD, DOM et Mbstring, et que les envois de fichiers sont autorisés.
7. Ouvrir `http://localhost/platinium-auto/`. Utiliser les comptes préparés pour la démonstration ; aucun mot de passe n’est publié dans ce document. Le compte propriétaire initial doit déjà avoir été préparé lors de la mise en place de la base.

Le paquet d’intégration est un complément au projet : il ne contient ni les dépendances, ni la configuration privée, ni tous les fichiers de l’application initiale.

## Règles principales

- Retrait et restitution entre 9 h et 18 h ; durée minimale de 24 h.
- 25 h sont facturées comme 24 h + une tranche de 12 h.
- La confirmation intervient après paiement réussi, avec contrôle des conflits de dates.
- Au retour : 10 % du tarif journalier par heure de retard commencée ; carburant manquant au prix appliqué, plus 100 DH si une remise à niveau est nécessaire.
- Annulation : la date de demande détermine la règle, avec remboursement intégral au moins 24 h avant départ, sinon retenue du premier jour avant remise du véhicule. Après remise, le retour anticipé ne réduit pas le montant prévu.

## Paiements de démonstration

Les paiements et remboursements sont des simulations locales. Aucune donnée de carte n’est demandée et aucun argent n’est transféré. Le simulateur exige le mode test et l’accès via localhost. Le paiement initial et celui des suppléments disposent d’historiques séparés. Les suppléments ne prennent pas en charge les paiements partiels ni leurs remboursements.

## Tests et livraison

Consulter `RECETTE-A-FAIRE.txt` pour les parcours à valider et `VALIDATION.txt` pour les contrôles techniques exécutés. Les simulations SQLite ne remplacent pas les essais MySQL, les tests concurrents et les vérifications dans le navigateur.

Avant une mise en ligne : préparer une configuration propre à l’hébergement, les dossiers privés, HTTPS, les comptes de démonstration et les sauvegardes. Le branchement SMTP et le paiement bancaire réel constituent des intégrations séparées. Ne pas publier de documents de clients réels ni de secrets.
