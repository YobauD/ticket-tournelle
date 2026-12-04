-- =====================================================================
--  Ticket'Tournelle — Données de développement pour MAMP
--  À importer APRÈS database.sql (phpMyAdmin > Importer).
--
--  1. Compte MySQL de l'application, au moindre privilège
--  2. Lieux d'exemple
--  3. Comptes de démonstration, identifiants : superadmin, admin, tech1, tech2,
--     prof, teacher et direction (un compte Utilisateur de fonction Direction),
--     mot de passe provisoire : Provisoire-2026A, sans adresse e-mail : à la
--     première connexion, chacun choisit son mot de passe et son adresse
--
--  Réservé au poste de développement : ne pas importer sur le serveur du lycée.
-- =====================================================================

USE ticket_tournelle;
SET NAMES utf8mb4;

-- ---------------------------------------------------------------------
--  1. Compte applicatif : lire et écrire des lignes, rien d'autre
--     (ni DROP, ni ALTER, ni accès aux autres bases).
--     Deux hôtes, car selon la configuration de MySQL une connexion
--     locale est vue comme 'localhost' ou comme '127.0.0.1'.
--     Ce mot de passe est celui de config/config.local.php.
-- ---------------------------------------------------------------------
CREATE USER IF NOT EXISTS 'tt_app'@'localhost' IDENTIFIED BY 'TicketTournelle-Local-2026';
CREATE USER IF NOT EXISTS 'tt_app'@'127.0.0.1' IDENTIFIED BY 'TicketTournelle-Local-2026';
ALTER USER 'tt_app'@'localhost' IDENTIFIED BY 'TicketTournelle-Local-2026';
ALTER USER 'tt_app'@'127.0.0.1' IDENTIFIED BY 'TicketTournelle-Local-2026';
GRANT SELECT, INSERT, UPDATE, DELETE ON ticket_tournelle.* TO 'tt_app'@'localhost';
GRANT SELECT, INSERT, UPDATE, DELETE ON ticket_tournelle.* TO 'tt_app'@'127.0.0.1';
FLUSH PRIVILEGES;

-- ---------------------------------------------------------------------
--  2. Lieux d'exemple (à remplacer par les salles et bureaux réels du lycée).
--     Les déclarants peuvent aussi saisir un lieu absent de cette liste.
-- ---------------------------------------------------------------------
INSERT IGNORE INTO locations (name) VALUES
    ('A101'),
    ('A102'),
    ('A203 (salle informatique)'),
    ('B01 (atelier)'),
    ('B12'),
    ('Bureau du proviseur'),
    ('Secrétariat'),
    ('Vie scolaire'),
    ('CDI'),
    ('Salle des professeurs');

-- ---------------------------------------------------------------------
--  3. Comptes de démonstration, un par rôle (superadministrateur compris).
--     Le mot de passe est stocké haché (BCrypt), jamais en clair.
--     must_change_password = 1 : changement imposé à la première connexion.
-- ---------------------------------------------------------------------
--     On se connecte avec l'identifiant (prof, admin…). Pas d'adresse e-mail :
--     la personne la choisit et la confirme à sa première connexion.
INSERT IGNORE INTO users (role_id, username, last_name, first_name, password_hash, tech_level, lang, must_change_password)
SELECT r.id, d.username, d.last_name, d.first_name,
       '$2y$10$WzYO63cAbvJXb973WhKSBOrzpEpyzj4sxhx3VfEBQT/1M2Crma8ai',
       d.tech_level, d.lang, 1
  FROM (
        SELECT 'superadmin' AS role, 'superadmin' AS username, 'Moreau' AS last_name, 'Claire' AS first_name, NULL AS tech_level, 'fr' AS lang
        UNION ALL SELECT 'admin',      'admin',     'Admin',   'Alice',  NULL, 'fr'
        UNION ALL SELECT 'technician', 'tech1',     'Martin',  'Karim',  1,    'fr'
        UNION ALL SELECT 'technician', 'tech2',     'Leroy',   'Sophie', 2,    'fr'
        UNION ALL SELECT 'user',       'prof',      'Dupont',  'Marie',  NULL, 'fr'
        UNION ALL SELECT 'user',       'teacher',   'Smith',   'John',   NULL, 'en'
        UNION ALL SELECT 'direction',  'direction', 'Lambert', 'Sophie', NULL, 'fr'
       ) d
  JOIN roles r ON r.code = d.role;

-- Le compte de démonstration « direction » reçoit le rôle Direction s'il avait été créé
-- avant l'ajout de ce rôle (rôle Utilisateur). Sans effet si le rôle n'existe pas encore.
UPDATE users
   SET role_id = (SELECT id FROM roles WHERE code = 'direction')
 WHERE username = 'direction'
   AND role_id = (SELECT id FROM roles WHERE code = 'user')
   AND EXISTS (SELECT 1 FROM roles WHERE code = 'direction');

-- ---------------------------------------------------------------------
--  4. Fonction de chaque compte de démonstration (seulement si elle n'est pas
--     déjà renseignée : un réimport ne défait pas ce qu'un administrateur a choisi)
-- ---------------------------------------------------------------------
--     (écrit sans UPDATE ... JOIN : l'import par phpMyAdmin sous PHP 8.2
--      affichait sinon un avertissement de dépréciation)
UPDATE users
   SET job_title_id = (
        SELECT j.id FROM job_titles j
         WHERE j.label_fr = CASE username
                              WHEN 'superadmin' THEN 'Direction'
                              WHEN 'direction'  THEN 'Direction'
                              WHEN 'prof'       THEN 'Professeur'
                              WHEN 'teacher'    THEN 'Professeur'
                              ELSE 'Référent numérique'
                            END)
 WHERE job_title_id IS NULL
   AND username IN ('superadmin', 'admin', 'tech1', 'tech2', 'prof', 'teacher', 'direction');
