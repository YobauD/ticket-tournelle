# Ticket'Tournelle

Portail de déclaration et de suivi d'incidents du Lycée des Métiers La Tournelle.
Projet d'Atelier de Professionnalisation, BTS SIO SLAM 2ᵉ année.

PHP 8.2 (MVC sans framework), MySQL 8.0 via PDO, HTML/CSS/JavaScript sans bibliothèque.
Aucune dépendance externe : pas de Composer, pas de CDN.

## Arborescence

```
ticket-tournelle/
├── public/                 Seul dossier servi par Apache
│   ├── index.php           Contrôleur frontal (point d'entrée unique)
│   ├── .htaccess           Réécriture d'URL
│   └── assets/             css/app.css, js/app.js, img/logo.svg
├── app/
│   ├── bootstrap.php       Autoload, configuration, erreurs, en-têtes de sécurité, session
│   ├── helpers.php         e(), t(), url(), label(), csrf_field()...
│   ├── Core/               Config, Database, Router, Controller, View, Pagination,
│   │                       Session, Auth, Csrf, Lang, Mailer
│   ├── Controllers/        Auth, Account, Lang, Ticket, Technician, Admin, Help,
│   │                       Reference (catégories, lieux, fonctions), Audit, Stats
│   ├── Models/             User, Ticket, Comment, History, Attachment, Stats,
│   │                       Category, Location, JobTitle, PasswordRequest, EmailToken,
│   │                       Priority, Status, Log
│   ├── Services/           Notifier (e-mails bilingues), FaqBot (assistant d'aide),
│   │                       AccountPolicy (qui peut gérer quel compte),
│   │                       LoginThrottle (limites des tentatives de connexion),
│   │                       DataRetention (durées de conservation RGPD)
│   │                       Totp et QrCode (double authentification des administrateurs)
│   ├── Views/              layouts/, partials/, auth/, tickets/, technician/,
│   │                       admin/, stats/, help/, privacy/, emails/, errors/
│   └── Lang/               fr.php, en.php, help_fr.php, help_en.php (contenu de l'aide)
├── .htaccess               Redirige vers public/ quand le projet est dans un sous-dossier (MAMP)
├── config/                 config.php, config.local.php (MAMP), config.local.example.php, routes.php
├── database/               database.sql, mamp_setup.sql (compte MySQL + données de démonstration),
│                           migration_lieux.sql (lieux sans bâtiment, pour une base existante),
│                           migration_fonctions.sql (fonctions des personnels, pour une base existante),
│                           migration_demandes_mdp.sql (demandes « mot de passe oublié », pour une base existante),
│                           migration_identifiants.sql (connexion par identifiant, pour une base existante),
│                           migration_adresse_email.sql (adresse choisie par la personne, pour une base existante),
│                           migration_securite.sql (renforcement de la connexion, pour une base existante),
│                           migration_superadmin.sql (ajout du rôle à une base existante),
│                           migration_rgpd.sql (date de désactivation des comptes, pour une base existante),
│                           migration_role_direction.sql (rôle Direction, pour une base existante),
│                           migration_statut_annule.sql (statut « Annulé », pour une base existante),
│                           migration_a2f.sql (double authentification des administrateurs, pour une base existante),
│                           migration_appareils_confiance.sql (« Faire confiance à cet ordinateur », pour une base existante),
│                           migration_alias_lieux.sql (fusions de lieux mémorisées, pour une base existante),
│                           reset_demo_passwords.sql (remet Provisoire-2026A aux comptes de démonstration)
├── scripts/                seed.php, auto_close.php, auto_assign.php, overdue_reminder.php, purge.php (RGPD),
│                           backup.sh, test_assistant.php,
│                           superadmin.php (création et secours du superadministrateur)
└── storage/                uploads/ (pièces jointes), logs/ — hors racine web
```

## Installation sous MAMP (poste de développement)

Testé dans une configuration équivalente : Apache avec le projet dans un sous-dossier
de `htdocs`, PHP 8.3, MySQL 8.0.

1. Copier le dossier `ticket-tournelle` dans `htdocs` de MAMP
   (macOS : `/Applications/MAMP/htdocs`, Windows : `C:\MAMP\htdocs`).
2. Dans MAMP, choisir PHP 8.1 ou plus récent, puis démarrer les serveurs.
3. Dans phpMyAdmin, onglet **Importer** : `database/database.sql`, puis `database/mamp_setup.sql`.
4. Le `config/config.local.php` fourni est réglé pour **MAMP sous Windows** (MySQL sur le port 3306).
   **Sur macOS**, y mettre `'port' => 8889` et `'full_url' => 'http://localhost:8888'`.
5. Ouvrir `http://localhost:8888/ticket-tournelle/` (Windows : `http://localhost/ticket-tournelle/`).

Comptes de démonstration (mot de passe provisoire `Provisoire-2026A`, à changer à la
première connexion) : voir le tableau de l'étape 5 ci-dessous.

Mot de passe d'un compte de démonstration oublié ? Importer `database/reset_demo_passwords.sql` :
les sept comptes reprennent `Provisoire-2026A` (à changer à la connexion suivante), sont
débloqués et réactivés. Réimporter `mamp_setup.sql` ne suffit pas : il ne modifie pas un compte
qui existe déjà.

Le fichier `.htaccess` à la racine du projet renvoie toutes les adresses vers `public/` :
le code, la configuration et les pièces jointes restent inaccessibles depuis le navigateur.
`database/mamp_setup.sql`, `database/reset_demo_passwords.sql` et le `config/config.local.php`
fourni sont réservés au poste de développement.

## Installation sur Ubuntu Server 22.04

### 1. Paquets

```bash
sudo apt update
sudo apt install apache2 mysql-server php8.2 libapache2-mod-php8.2 php8.2-mysql php8.2-mbstring
sudo a2enmod rewrite
```

Ubuntu 22.04 fournit PHP 8.1 par défaut, suffisant pour l'application ; PHP 8.2 s'installe
depuis le dépôt `ppa:ondrej/php` si le cahier des charges l'exige.

### 2. Base de données

```bash
sudo mysql < database/database.sql
sudo mysql
```

```sql
-- Compte applicatif au moindre privilège : ni DROP, ni ALTER, ni accès aux autres bases
CREATE USER 'tt_app'@'localhost' IDENTIFIED BY 'UnMotDePasseFort';
GRANT SELECT, INSERT, UPDATE, DELETE ON ticket_tournelle.* TO 'tt_app'@'localhost';
```

### 3. Code et configuration

```bash
sudo cp -r ticket-tournelle /var/www/
cd /var/www/ticket-tournelle
sudo cp config/config.local.example.php config/config.local.php   # remplace la configuration MAMP
sudo nano config/config.local.php            # mot de passe MySQL, URL du site, debug => false
sudo chown -R root:www-data .
sudo chmod -R o-rwx .
sudo chmod -R g+w storage                    # Apache n'écrit que dans storage/
```

### 4. Apache

`/etc/apache2/sites-available/ticket-tournelle.conf` :

```apache
<VirtualHost *:80>
    ServerName tickets.latournelle.local
    DocumentRoot /var/www/ticket-tournelle/public

    <Directory /var/www/ticket-tournelle/public>
        AllowOverride All
        Require all granted
    </Directory>
</VirtualHost>
```

```bash
sudo a2ensite ticket-tournelle && sudo a2dissite 000-default && sudo systemctl reload apache2
```

Dans `/etc/php/8.2/apache2/php.ini`, pour accepter les pièces jointes de 5 Mo :
`upload_max_filesize = 5M` et `post_max_size = 6M`.

### 5. Comptes de démonstration

```bash
sudo -u www-data php scripts/seed.php
```

Le script crée quelques lieux et les comptes de démonstration, puis affiche leur mot de passe provisoire.
Les comptes n'ont pas d'adresse e-mail : à la première connexion, chacun choisit son mot de passe
et son adresse.

| Identifiant | Rôle | Fonction |
|---|---|---|
| `superadmin` | Superadministrateur | Direction |
| `admin` | Administrateur | Référent numérique |
| `tech1` | Technicien N1 | Référent numérique |
| `tech2` | Technicien N2 | Référent numérique |
| `prof` | Utilisateur (français) | Professeur |
| `teacher` | Utilisateur (anglais) | Professeur |
| `direction` | Direction | Direction |

### 6. Tâches planifiées

```
# /etc/cron.d/ticket-tournelle
*/15 * * * * www-data php /var/www/ticket-tournelle/scripts/auto_assign.php >> /var/www/ticket-tournelle/storage/logs/cron.log 2>&1
*/15 * * * * www-data php /var/www/ticket-tournelle/scripts/overdue_reminder.php >> /var/www/ticket-tournelle/storage/logs/cron.log 2>&1
0 6 * * * www-data php /var/www/ticket-tournelle/scripts/auto_close.php >> /var/www/ticket-tournelle/storage/logs/cron.log 2>&1
0 3 * * * www-data php /var/www/ticket-tournelle/scripts/purge.php >> /var/www/ticket-tournelle/storage/logs/cron.log 2>&1
0 2 * * * root /var/www/ticket-tournelle/scripts/backup.sh >> /var/log/ticket-tournelle-backup.log 2>&1
```

## Développement en local

```bash
cp config/config.local.example.php config/config.local.php
php -S localhost:8000 -t public
```

Avec `'mail' => ['driver' => 'log']`, les e-mails ne partent pas : ils sont écrits dans
`storage/logs/mail.log`.

## Rôles et droits

| Action | Utilisateur | Direction | Technicien | Administrateur | Superadministrateur |
|---|:-:|:-:|:-:|:-:|:-:|
| Déclarer un incident, suivre ses tickets | oui | oui | oui | oui | oui |
| Confirmer ou contester la résolution de son ticket | oui | oui | oui | oui | oui |
| Tableau de bord statistique | non | **oui** | non | oui | oui |
| Voir tous les tickets, file d'attente | non | non | oui | oui | oui |
| Prendre en charge, changer le statut, escalader | non | non | selon son niveau, sauf ses propres tickets | oui, sauf ses propres tickets | oui, sauf ses propres tickets |
| Gérer les comptes des enseignants, personnels, direction et techniciens | non | non | non | oui | oui |
| Créer, modifier, désactiver un administrateur ; réinitialiser son mot de passe | non | non | non | **non** | oui |
| Gérer un compte superadministrateur | non | non | non | non | non : sur le serveur |
| Gérer les catégories, les lieux (validation, fusion) et les fonctions | non | non | non | oui | oui |
| Consulter le journal d'audit | non | non | non | oui | oui |

Le rôle **Direction** sert au pilotage : il donne les statistiques en lecture, sans aucun droit
d'administration, sans la file d'attente et sans accès aux tickets des autres.

Un technicien de niveau N ne traite que les tickets de niveau de support inférieur ou égal à N.

**Personne ne traite un ticket qu'il a lui-même déclaré** (`Ticket::canHandle()`) : un
technicien ou un administrateur qui déclare un incident le suit comme tout déclarant, et un
autre membre du support le prend en charge. Sinon il pourrait le résoudre puis confirmer
lui-même la résolution. L'attribution automatique ne donne jamais un ticket à son déclarant.

Toutes les règles sur les comptes sont réunies dans `app/Services/AccountPolicy.php`. L'écran
n'affiche que ce que la personne connectée a le droit de faire, et le serveur refait le contrôle :
une requête fabriquée à la main est refusée et inscrite au journal (« Action refusée »).

### Identifiant et adresse e-mail

On se connecte avec un **identifiant** (`marie.dupont`) et un mot de passe. L'**adresse e-mail**
n'est pas saisie par l'administrateur : chaque personne la choisit et la confirme elle-même
(voir « Adresse e-mail » ci-dessous). Identifiant et adresse sont uniques.

- **Création d'un compte** (Administration > Utilisateurs) : l'identifiant est facultatif ;
  laissé vide, il est formé du prénom et du nom, sans accents (`Hélène Le Gall` →
  `helene.le-gall`), suivi d'un numéro s'il est déjà pris (`marie.dupont2`). Format : 2 à 50
  caractères, minuscules, chiffres, point, tiret ou tiret bas.
- **Correction** : le bouton « Modifier l'identifiant » d'une ligne d'Administration >
  Utilisateurs corrige une faute de frappe ou suit un changement de nom. Mot de passe, adresse,
  tickets et session en cours ne changent pas ; le journal d'audit garde l'ancienne et la
  nouvelle valeur. Mêmes droits que pour le rôle : un administrateur ne modifie pas un compte
  administrateur.
- Le mot de passe ne peut être ni l'identifiant ni l'adresse e-mail.
- Le jour où la connexion par l'ENT sera possible (contrainte C1), l'identifiant pourra être
  celui de l'ENT.

### Import de comptes (CSV)

Administration > Utilisateurs > « Importer un fichier CSV » crée plusieurs comptes d'un coup.

1. **Le fichier** : une ligne d'en-tête, puis une ligne par personne ; `nom` et `prenom`
   obligatoires ; `role` (utilisateur, direction, technicien, administrateur), `fonction`,
   `identifiant` (sinon prenom.nom), `langue` (fr/en) et `niveau` (technicien : 1 à 3)
   facultatifs. Un modèle est proposé au téléchargement. Accepté tel qu'Excel l'enregistre :
   séparateur « ; » ou « , », UTF-8 ou ancien encodage Windows ; 300 lignes et 1 Mo au plus.
2. **L'aperçu** : chaque ligne est marquée « à créer » ou « refusée », avec la raison (nom
   manquant, rôle inconnu ou interdit, fonction inconnue, identifiant pris ou en double,
   langue ou niveau incorrects). Rien n'est créé à cette étape.
3. **La création** : les lignes valides sont revérifiées puis créées, chacune avec un mot de
   passe provisoire tiré au hasard, à changer à la première connexion ; une ligne
   `user_created` par compte au journal (« import CSV »).
4. **La feuille de coupons** : A4, 8 coupons à découper (nom, identifiant, mot de passe
   provisoire, adresse du portail et son QR code), à remettre en main propre. Les mots de
   passe ne sont affichés que sur cette page, une seule fois (`Cache-Control: no-store`) :
   jamais en session, au journal ni en clair dans la base.

Mêmes règles que la création à la main (`AccountPolicy`) : seul le superadministrateur importe
des administrateurs, et un superadministrateur ne se crée jamais par import.

### Mon compte

Entrée du menu pour tous les rôles (`/account`) : informations du compte, langue (interface à
chaque connexion et e-mails reçus), mot de passe, adresse e-mail avec son état (confirmée, en
attente avec « Renvoyer le lien », ou absente), et pour les administrateurs la double
authentification et leurs ordinateurs de confiance.

### Adresse e-mail

- **Première connexion** : avec le mot de passe provisoire remis par l'administrateur, la
  personne choisit son nouveau mot de passe **et** son adresse e-mail. Un lien de confirmation
  (valable 48 heures) y est envoyé. Le lien ouvre une page avec un seul bouton « Confirmer mon
  adresse » : l'adresse n'est enregistrée qu'après ce clic. Une faute de frappe ne peut donc pas
  envoyer les e-mails chez un inconnu, et une messagerie ou un antivirus qui ouvre les liens pour
  les analyser ne confirme rien à la place de la personne.
- **Usage** : notifications des tickets et lien « mot de passe oublié ». Tant qu'aucune adresse
  n'est confirmée, aucun e-mail n'est envoyé à la personne ; « Mon compte » le lui explique, sans
  bandeau permanent sur les autres pages.
- **Changement** : dans « Mon compte », avec le mot de passe actuel et un nouveau lien de
  confirmation. L'ancienne adresse est prévenue du changement.
- **Domaines** : `security.email_domains` peut restreindre les adresses acceptées, par exemple
  `['ac-versailles.fr']`, pour que les e-mails restent dans l'établissement (§2.3.1). Vide par
  défaut : toute adresse est acceptée.

**Base créée avant ce changement** : importer une fois `database/migration_adresse_email.sql`.
L'adresse devient facultative et la table des liens envoyés est créée ; les adresses déjà
enregistrées sont conservées. L'importer deux fois est sans risque.

**Base créée avant ce changement** : importer une fois `database/migration_identifiants.sql`
(phpMyAdmin > Importer). Chaque compte reçoit comme identifiant la partie de son adresse avant
le @ (`prof@latournelle.local` → `prof`) ; aucun mot de passe ni ticket n'est modifié. Si deux
adresses ont la même partie avant le @, le numéro du compte est ajouté (`dupont.12`).

### Fonctions

Le **rôle** fixe ce qu'une personne peut faire sur le portail ; la **fonction** dit ce qu'elle
fait au lycée : Professeur, Direction, Vie scolaire, Administration et gestion, Documentaliste,
Agent technique, Référent numérique. Les deux sont indépendants : la proviseure a la fonction
« Direction » ; pour consulter les statistiques, un administrateur lui donne aussi le rôle
Direction. La fonction ne donne aucun droit ; le serveur ne regarde que le rôle.

La fonction s'affiche sous le nom dans la barre supérieure, dans « Mon compte », à côté du
déclarant sur un ticket et dans la file d'attente : le technicien sait à qui il a affaire.
Elle est facultative ; sans fonction, c'est le rôle qui s'affiche.

Dans **Administration > Fonctions**, l'administrateur ajoute une fonction (libellés français et
anglais, contrainte C2), la renomme ou la désactive. Une fonction n'est jamais supprimée :
désactivée, elle n'est plus proposée pour un nouveau compte, mais les comptes qui l'ont la
gardent. Il choisit la fonction de chaque compte dans **Administration > Utilisateurs**, avec les
mêmes règles que pour le rôle : un administrateur ne modifie pas un compte administrateur.
Chaque changement est inscrit au journal d'audit (« Professeur -> Vie scolaire »).

**Base créée avant ce changement** : importer une fois `database/migration_fonctions.sql`
(phpMyAdmin > Importer). Elle crée la liste des fonctions sans modifier les comptes ni les
tickets ; les comptes existants restent sans fonction jusqu'à ce qu'un administrateur la
choisisse. Sur le poste MAMP, réimporter ensuite `database/mamp_setup.sql` donne leur fonction
aux comptes de démonstration et ajoute le compte `direction`.

### Superadministrateur

Le superadministrateur a tous les droits d'un administrateur, et lui seul gère les
administrateurs. Un compte superadministrateur ne se gère jamais depuis le site : un compte
volé ne peut donc pas en créer d'autres. Il se crée, ou se récupère si son mot de passe est
perdu, avec un accès au serveur :

```bash
php scripts/superadmin.php sophie.lambert Sophie Lambert          # crée le compte
php scripts/superadmin.php sophie.lambert                       # compte existant : rôle + nouveau mot de passe + A2F à refaire
php scripts/superadmin.php sophie.lambert --fonction="Direction"   # fixe aussi la fonction
```

Le script affiche un mot de passe provisoire, à changer à la première connexion, et inscrit
l'opération au journal d'audit. Sous MAMP pour Windows, le PHP à utiliser est
`C:\MAMP\bin\php\php8.x.x\php.exe` (le numéro dépend de la version installée).

**Base créée avant l'ajout de ce rôle** : importer une fois `database/migration_superadmin.sql`
(phpMyAdmin > Importer). Elle ajoute le rôle sans toucher aux comptes ni aux tickets. Sur le
poste MAMP, réimporter ensuite `database/mamp_setup.sql` ajoute le compte de démonstration
`superadmin` sans modifier les autres.

### Mot de passe oublié

Le lien **« Mot de passe oublié ? »** de la page de connexion demande l'identifiant (ou l'adresse
confirmée) et envoie à l'adresse confirmée du compte un **lien pour choisir un nouveau mot de
passe**. Le portail n'envoie jamais de mot de passe par e-mail.

- **Le lien** est valable 1 heure (`security.reset_link_minutes`) et ne sert qu'une fois ; un
  nouveau lien annule le précédent ; 3 liens par heure au plus pour un compte. La base ne garde
  que l'empreinte SHA-256 du jeton. Une fois le mot de passe changé, un e-mail d'avertissement
  part à la personne, et une éventuelle demande à l'administrateur est close.
- **Même réponse** que l'identifiant existe ou non : la page ne permet pas de savoir qui a un compte.
- **Sans adresse confirmée**, ou depuis le lien « Plus accès à votre messagerie ? » (page
  `/password/admin`), la demande est transmise aux administrateurs. Ils vérifient l'identité de
  la personne, de vive voix ou par téléphone, puis lui remettent un mot de passe provisoire :

- **Qui est prévenu** : par e-mail, chaque administrateur qui a le droit de réinitialiser ce
  mot de passe (les administrateurs et le superadministrateur pour un enseignant ou un
  technicien, le superadministrateur seul pour un administrateur). Pour un superadministrateur,
  qui ne se gère pas depuis le site, tous les autres administrateurs sont prévenus : l'écran
  leur indique que la réinitialisation se fait sur le serveur (`scripts/superadmin.php`).
- **Où la traiter** : en tête d'**Administration > Utilisateurs**, avec une pastille sur le lien
  « Administration » et sur l'onglet. « Remettre un mot de passe » pose le mot de passe
  provisoire et clôt la demande ; « Ignorer » la clôt sans rien changer (demande faite par
  quelqu'un d'autre, par exemple).
- **Annulation automatique** : si la personne retrouve son mot de passe et se connecte, sa
  demande est annulée. Un administrateur ne lui impose donc pas un mot de passe dont elle n'a
  plus besoin.
- **Protections** : la réponse est identique que l'adresse corresponde à un compte ou non (la
  page ne permet pas de savoir qui a un compte) ; une seule demande en attente par compte, les
  administrateurs ne sont prévenus qu'une fois ; 5 demandes par heure au plus depuis un même
  poste (`security.reset_requests_per_hour`). Un compte désactivé ne déclenche aucun e-mail.
- **Journal d'audit** : chaque demande (adresse inconnue comprise), chaque demande ignorée et
  chaque réinitialisation « suite à une demande ».

**Base créée avant les demandes à l'administrateur** : importer une fois `database/migration_demandes_mdp.sql`
(phpMyAdmin > Importer). Elle crée la table des demandes sans toucher au reste ; l'importer deux
fois est sans risque.

## Cycle de vie d'un ticket

```
Nouveau ──► En cours ◄──► En attente
 │  │          │  ▲
 │  ▼          ▼  │ (réouverture par le déclarant)
 │ Rejeté    Résolu ──► Clôturé
 ▼
Annulé (par le déclarant)
```

- **Nouveau → En cours** : un technicien prend le ticket en charge.
- **Attribution automatique** : un ticket resté sans technicien plus de 60 minutes (réglage `tickets.auto_assign_minutes`, 0 pour désactiver) est attribué par `auto_assign.php` au technicien actif le moins chargé dont le niveau convient. Il reste « Nouveau » jusqu'à ce que ce technicien le prenne en charge.
- **Échéance dépassée** : `overdue_reminder.php` envoie un seul rappel, au technicien affecté ou, à défaut, à l'adresse de l'équipe.
- **En attente** : le technicien pose une question ; la réponse du déclarant remet le ticket « En cours ».
- **Résolu → Clôturé** : le déclarant confirme, ou le script `auto_close.php` clôture après 7 jours.
- **Résolu → En cours** : le déclarant indique que le problème persiste.
- **Doublon** : un ticket identique (même déclarant, titre, description, catégorie et lieu) envoyé deux fois en moins de 5 minutes n'est créé qu'une fois ; le second envoi affiche le ticket déjà enregistré. Le bouton d'envoi se désactive aussi au premier clic.
- **Nouveau → Annulé** : le déclarant retire sa demande tant que personne ne l'a prise en charge (bouton « Annuler ma demande », motif obligatoire). Le ticket n'est pas supprimé : il reste visible avec son historique, et le technicien affecté, ou à défaut l'équipe, est prévenu par e-mail. Aucun ticket n'est jamais supprimé depuis le site.
- Un message au déclarant est obligatoire pour « En attente », « Résolu » et « Rejeté ».
- Chaque étape envoie un e-mail dans la langue du destinataire.

Les transitions sont définies dans `Ticket::TRANSITIONS` et vérifiées côté serveur.

## Mesures de sécurité (contraintes C4 et C5)

| Risque | Mesure | Où |
|---|---|---|
| Injection SQL | Requêtes préparées PDO uniquement, préparation réelle côté MySQL | `Core/Database.php` |
| XSS | Échappement de toutes les sorties avec `e()` ; en-tête CSP sans script ni style en ligne | `helpers.php`, `bootstrap.php` |
| CSRF | Jeton sur tous les formulaires POST, vérifié par le routeur ; cookie SameSite | `Core/Csrf.php`, `Core/Router.php` |
| Vol de mots de passe | Hachage Argon2id (BCrypt en repli), re-hachage automatique | `Core/Auth.php` |
| Force brute | Trois limites sur 15 min, comptées sur le journal : 5 échecs d'un poste sur un compte bloquent ce poste pour ce compte (un attaquant ne bloque pas la vraie personne, qui se connecte d'un autre poste) ; 20 échecs d'un poste, tous comptes confondus, bloquent ce poste (essai d'un mot de passe courant sur tous les comptes) ; 50 échecs sur un compte, tous postes confondus, bloquent le compte. Message et temps de réponse identiques pour un identifiant inconnu | `Services/LoginThrottle.php`, `Core/Auth.php` |
| Mot de passe faible | 12 caractères, minuscule, majuscule et chiffre ; refus des mots courants (azerty, motdepasse, tournelle…), des répétitions et de l'identifiant ou de l'e-mail | `Core/Auth.php` |
| Mot de passe oublié | Lien d'une heure à usage unique vers l'adresse confirmée, jeton stocké haché (SHA-256) ; en secours, remise par un administrateur après vérification d'identité ; réponse identique pour une adresse inconnue ; 5 demandes par heure et par poste | `Controllers/AuthController.php`, `Models/PasswordRequest.php` |
| Vol de session | Cookie HttpOnly et SameSite, nouvel identifiant à la connexion, expiration après 30 min ; tout changement de mot de passe (par la personne, par lien ou par un administrateur) ferme les autres sessions du compte (`users.session_version`) | `Core/Session.php`, `Core/Auth.php` |
| Élévation de privilèges | Rôle relu en base à chaque requête, contrôle par route et par ticket | `Core/Router.php`, `Models/Ticket.php` |
| Fichier malveillant | Type vérifié sur le contenu, liste blanche, nom aléatoire, stockage hors racine web | `Models/Attachment.php` |
| Mot de passe provisoire | Tiré au hasard par le serveur (12 caractères, environ 69 bits, sans caractères ambigus), affiché une seule fois à l'administrateur, jamais au journal ; changement imposé à la première connexion | `Core/Auth.php`, `Controllers/AdminController.php` |
| Mot de passe d'administrateur volé | Double authentification obligatoire pour les administrateurs et le superadministrateur : code à 6 chiffres d'une application (TOTP, RFC 6238), configurée par QR code à la première connexion. Secret et QR code produits sur notre serveur, sans service extérieur ; un code ne sert qu'une fois ; un code faux compte comme un échec de connexion (mêmes blocages) | `Services/Totp.php`, `Services/QrCode.php`, `Core/Auth.php` |
| Comptes administrateurs (C5) | Séparation des privilèges : seul le superadministrateur gère les administrateurs ; superadministrateur géré uniquement sur le serveur ; personne ne modifie son propre rôle ; refus inscrits au journal | `Services/AccountPolicy.php`, `scripts/superadmin.php` |
| Actions non tracées | Journal d'audit : connexions, échecs, comptes, rôles, mots de passe, référentiels ; consultable, sans modification ni suppression possibles | `Models/Log.php`, `Controllers/AuditController.php` |
| Requête fabriquée | Saisies qui ne sont pas du texte UTF-8 valide ignorées ; numéro de page ramené dans les bornes | `Core/Controller.php`, `Core/Pagination.php` |
| Fuite d'informations | Erreurs techniques journalisées, jamais affichées (`debug => false`) | `bootstrap.php` |
| Navigateur | En-têtes CSP, X-Frame-Options, nosniff, Referrer-Policy, Permissions-Policy (ni caméra, ni micro, ni localisation), Cross-Origin-Opener-Policy ; HSTS (1 an) quand le site est en HTTPS | `bootstrap.php` |

Le site doit être servi en HTTPS avant sa mise en service : sans cela, mots de passe et
cookies de session circulent en clair sur le réseau du lycée. Le cookie de session passe
automatiquement en mode `Secure`, et l'en-tête HSTS est envoyé, dès que le site est en HTTPS.

**Limites par poste et proxy** : les limites de connexion reposent sur l'adresse IP vue par le
serveur. Sur le réseau du lycée, chaque poste a la sienne. Si un proxy ou un répartiteur est un
jour placé devant le serveur, tous les postes partageraient son adresse : il faudrait alors
lire l'adresse d'origine qu'il transmet (en-tête `X-Forwarded-For`, en ne faisant confiance
qu'à ce proxy), sans quoi 20 erreurs bloqueraient tout le monde.

**Base créée avant ce renforcement** : importer une fois `database/migration_securite.sql`
(version de session des comptes, index du journal par adresse IP).

**Double authentification** : après le mot de passe, `/login/code` demande le code de
l'application d'authentification (Google Authenticator, Microsoft Authenticator, FreeOTP…).
À la première connexion, la page affiche le QR code à scanner, et la clé à saisir à la main
si besoin ; l'application n'est enregistrée qu'après un premier code correct. Un compte qui
devient administrateur pendant sa session est déconnecté et doit se reconnecter avec le code.
Téléphone perdu : le superadministrateur réinitialise la double authentification d'un
administrateur (Comptes > « Réinitialiser l'A2F ») ; pour le superadministrateur lui-même,
relancer `scripts/superadmin.php` sur le serveur. Le secret est gardé en clair dans la base
(il faut pouvoir recalculer les codes) : la base ne doit être accessible qu'au serveur.

**Faire confiance à cet ordinateur** : sur la page du code, une case évite de ressaisir le code
sur cet ordinateur pendant 48 heures (`security.trusted_device_hours`) ; le mot de passe reste
demandé. Le navigateur garde un jeton aléatoire dans un cookie `TTDEVICE` (HttpOnly, Secure en
HTTPS, SameSite=Strict) ; la base n'en garde que l'empreinte SHA-256 (`trusted_devices`). Les
ordinateurs de confiance d'un compte sont oubliés à chaque changement de mot de passe et à la
réinitialisation de sa double authentification ; la personne peut aussi les oublier tous depuis
« Mon compte ». La purge de nuit supprime ceux qui ont expiré. À ne pas cocher sur un poste partagé.

**Base créée avant la double authentification** : importer une fois `database/migration_a2f.sql`.
Sans elle, les administrateurs ne peuvent plus se connecter. Puis `database/migration_appareils_confiance.sql`
pour la case « Faire confiance à cet ordinateur ».

## Données personnelles (RGPD)

**Information des personnes (article 13).** La page `/privacy`, « Données personnelles », est
lisible sans compte : un lien est en pied de chaque page, sur l'écran de connexion et sous le champ
de l'adresse e-mail. Elle présente le responsable du traitement, la finalité, les données, qui y a
accès, les durées de conservation, les droits et le seul cookie utilisé. Ses durées sont lues dans
`config.php` : elles restent toujours celles qu'applique la purge. Le contact du délégué à la
protection des données de l'académie se renseigne dans `privacy.dpo_contact` ; tant qu'il est vide,
la page renvoie vers la direction du lycée.

**Limitation de la conservation (article 5.1.e).** `scripts/purge.php`, lancé chaque nuit par cron
(voir « Tâches planifiées »), supprime ce qui a dépassé sa durée. Les durées se règlent dans
`config.php`, section `retention`, et sont à faire valider par le chef d'établissement :

| Données | Durée par défaut | Traitement |
|---|---|---|
| Journal : connexions, mots de passe, refus d'accès | 12 mois | lignes supprimées |
| Journal : actions d'administration (§2.3.2) | 36 mois | lignes supprimées ; adresse IP effacée dès 12 mois |
| Tickets clôturés, rejetés ou annulés | 36 mois après la clôture | supprimés avec échanges, historique et pièces jointes (fichiers compris) |
| Comptes désactivés | 12 mois après la désactivation | anonymisés : nom, identifiant, adresse e-mail et fonction effacés, mot de passe inutilisable |
| Demandes de mot de passe traitées ou ignorées | 3 mois | supprimées (celles en attente restent) |
| Liens envoyés par e-mail | 7 jours après utilisation ou expiration | supprimés |
| Ordinateurs de confiance (A2F) | 48 heures après leur enregistrement | supprimés |
| Fichiers déposés sans ticket | 1 jour | supprimés |
| `storage/logs/mail.log` (pilote `log`) | 30 jours | e-mails retirés du fichier |

Un compte anonymisé reste en base sous l'identifiant `ancien-compte-<n°>`, pour que les tickets
encore conservés et le journal gardent un auteur sans plus désigner personne. Les comptes
superadministrateur, gérés sur le serveur, ne sont jamais anonymisés. Dans l'écran des comptes,
un compte désactivé affiche la date à laquelle ses données seront effacées ; le réactiver avant
cette date annule l'effacement. Chaque passage utile de la purge est inscrit au journal
(« Purge des données anciennes »).

```bash
php scripts/purge.php --simulation   # affiche ce qui serait supprimé, sans rien modifier
php scripts/purge.php                # applique la purge
```

**Base créée avant ce changement** : importer une fois `database/migration_rgpd.sql` (date de
désactivation des comptes ; les comptes déjà désactivés partent de la date d'import).

## Ajouter une langue

1. Copier `app/Lang/fr.php` vers `app/Lang/xx.php` et traduire les valeurs.
2. Ajouter `'xx'` à `lang.supported` dans `config/config.php`, et la clé `lang.xx` dans chaque fichier de langue.
3. Ajouter les colonnes `label_xx` aux tables de référentiels, et autoriser `'xx'` dans la contrainte `chk_users_lang`.

## Page d'aide

La page `/help` (icône « ? » de la barre) regroupe le mode d'emploi du portail et les
solutions de base aux incidents mineurs. Elle est liée depuis le formulaire de déclaration.

L'aide et l'assistant « Besoin d'aide ? » sont **réservés aux personnes connectées** : ni la
page de connexion ni celle du mot de passe oublié ne les affichent, et `/help` comme
`/help/ask` renvoient vers la connexion sans session. Ils restent ouverts pendant le
changement de mot de passe imposé à la première connexion, dont la fiche « Première
connexion » explique les règles. Une personne qui ne peut plus se connecter passe par le
lien « Mot de passe oublié ? ».

Le contenu est dans `app/Lang/help_fr.php` et `app/Lang/help_en.php`, séparé du code :
un référent peut ajouter une question sans toucher à la page. Règles à respecter :

- garder la même structure et les mêmes `id` dans les deux fichiers (contrainte C2) ;
- `'ticket' => [4, 'high']` ajoute le lien « Le problème persiste ? », qui ouvre le formulaire
  avec la catégorie n° 4 et la priorité Haute déjà choisies ;
- `[[Ctrl]]` s'affiche comme une touche de clavier ; aucun HTML n'est interprété.

Chaque réponse a une adresse directe (`/help#ecran-noir`), pratique pour répondre à un
collègue par un simple lien.

## Assistant d'aide

La bulle « Besoin d'aide ? », en bas à droite de chaque page (connexion comprise), ouvre un
assistant qui répond à partir du contenu de la FAQ. Après chaque solution, il demande si le
problème est réglé ; sinon, il propose le formulaire de déclaration déjà prérempli avec la
catégorie et la priorité conseillées. Un message qui évoque un danger (fumée, feu,
étincelles, eau) affiche d'abord la consigne de sécurité.

**Tout se passe sur le serveur du lycée.** Il n'y a ni intelligence artificielle ni service
extérieur : aucune question ne quitte l'établissement (§ 2.3.1 du cahier des charges,
contrainte C3).

Fonctionnement (`app/Services/FaqBot.php`) :

1. **Normalisation** : minuscules, accents retirés, synonymes ramenés à un seul mot
   (« projo », « vidéoprojecteur » et « projector » donnent « videoprojecteur »).
2. **Indexation** : chaque mot d'une question de la FAQ reçoit un poids selon l'endroit où il
   apparaît (titre 3, mots-clés 2,5, titre de la section 1, texte de la réponse 0,6).
3. **Score** : somme des poids des mots de la demande, multipliés par leur rareté dans la FAQ,
   puis ajustée selon la part des mots de la demande retrouvés (couverture).
4. **Décision** : une réponse nette est affichée ; deux réponses proches donnent un choix ;
   un score trop faible donne « je n'ai pas trouvé » avec les sujets et la déclaration.

Le navigateur reçoit les réponses en JSON (`POST /help/ask`, protégé par le jeton CSRF) et
les affiche comme du texte, jamais comme du HTML. La conversation suit d'une page à l'autre
et disparaît à la déconnexion : sur un poste partagé, la personne suivante ne la voit pas.

**Améliorer l'assistant** : si une question courante n'est pas comprise, ajoutez les mots
employés dans `'keywords'` de la bonne question (`help_fr.php` et `help_en.php`), ou un
synonyme dans `FaqBot::SYNONYMS`. Ajoutez la question au banc d'essai, puis relancez-le :

```bash
php scripts/test_assistant.php
```

Résultat actuel : sur 80 questions réalistes, 77 reçoivent directement la bonne réponse ;
pour les 3 autres, réellement ambiguës (« comment se connecter » : au portail ou au Wi-Fi ?),
l'assistant propose de choisir, la bonne réponse en premier. Limite connue : les fautes
d'orthographe au milieu d'un mot (« imprimente ») ne sont pas corrigées.

## Lieux : salles et bureaux

Il n'y a pas de bâtiments. Le déclarant tape la salle ou le bureau (« A102 », « Bureau du
proviseur ») ; les lieux connus lui sont proposés pendant la saisie (`<datalist>` HTML, sans
JavaScript).

Pour que les statistiques restent justes, une saisie est rapprochée d'un lieu existant quand
elle n'en diffère que par les majuscules, les accents, les espaces, la ponctuation ou le mot
« salle » : « salle a102 », « A 102 » et « A102 » désignent le même lieu
(`Location::key()`). Un numéro de salle est enregistré en majuscules, sans le mot « salle ».

Un lieu inconnu est accepté : il est enregistré sur le ticket, marqué « À vérifier » et n'est
proposé aux autres déclarants qu'une fois validé. Dans **Administration > Lieux**, un
compteur signale les lieux à vérifier ; l'administrateur :

- les **valide**, en corrigeant le nom si besoin ;
- ou les **fusionne** avec un lieu existant (« Salle des profs » dans « Salle des
  professeurs ») : les tickets passent à ce lieu, puis le doublon est supprimé.

**La fusion est mémorisée** : le nom du lieu fusionné devient une *appellation reconnue* du
lieu cible (table `location_aliases`). La prochaine saisie de « salle des profs » mène
directement à « Salle des professeurs », sans nouveau lieu à vérifier. Les appellations
suivent les fusions en chaîne. Elles sont affichées sous le lieu (« Aussi reconnu : … ») ;
le bouton × en retire une, si la fusion était une erreur. Un nom déjà reconnu ne peut pas
être donné à un autre lieu ; renommer un lieu avec l'une de ses appellations la retire.

**Base créée avant cette version** : importer une fois `database/migration_alias_lieux.sql`.
Les fusions faites avant ne sont pas rattrapées.

Un lieu désactivé n'est plus accepté dans les déclarations. Les saisies de lieux, validations
et fusions sont inscrites au journal d'audit.

**Base créée avant ce changement** : importer une fois `database/migration_lieux.sql`
(phpMyAdmin > Importer). Aucun ticket n'est déplacé : « A101 » du « Bâtiment A » devient
« A101 » ; si deux bâtiments avaient une salle du même nom, le bâtiment est ajouté entre
parenthèses pour les distinguer.

## Indicateurs du tableau de bord

| Indicateur | Calcul |
|---|---|
| Temps moyen de résolution | Moyenne de « résolu le − déclaré le » sur les tickets résolus pendant la période (médiane affichée aussi) |
| Prise en charge moyenne | Moyenne de « affecté le − déclaré le » |
| Délais respectés | Part des tickets résolus dans le délai de leur priorité (4 h, 12 h, 48 h, 72 h) |
| Taux de récurrence | Part des tickets pour lesquels un autre ticket existait déjà dans le même lieu et la même catégorie au cours des 30 jours précédents |
| Volume par catégorie | Nombre de tickets déclarés pendant la période, par catégorie |

Les durées sont en heures calendaires, nuits et week-ends compris.

## Pistes d'évolution

- Délais calculés en heures ouvrées, comme l'indique le cahier des charges.
- Double authentification étendue aux techniciens.
- Saisie d'un ticket « pour le compte de » un autre personnel.
- Statistiques des questions posées à l'assistant sans réponse, pour enrichir la FAQ.
