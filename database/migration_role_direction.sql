-- =====================================================================
--  Ticket'Tournelle : rôle « Direction » (pour une base existante)
--  Déclare des tickets comme un utilisateur et consulte les statistiques,
--  sans droit d'administration ni accès à la file d'attente.
--  À importer une fois, après database.sql. Sans effet si le rôle existe déjà.
-- =====================================================================
USE ticket_tournelle;

INSERT IGNORE INTO roles (code, label_fr, label_en) VALUES
    ('direction', 'Direction', 'Management');
