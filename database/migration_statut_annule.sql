-- Statut « Annulé » : le déclarant retire sa demande tant qu'elle est « Nouveau ».
-- À importer une fois sur une base créée avant cette version (phpMyAdmin > Importer).
-- L'importer deux fois est sans risque.
INSERT IGNORE INTO status (code, label_fr, label_en, sort_order, is_final) VALUES
    ('cancelled', 'Annulé', 'Cancelled', 7, 1);
