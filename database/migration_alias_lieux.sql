-- Mémoriser les fusions de lieux : le nom d'un lieu fusionné reste reconnu.
-- À importer une fois sur une base créée avant cette version (phpMyAdmin > Importer).
-- L'importer deux fois est sans risque. Les fusions faites avant ne sont pas rattrapées.
CREATE TABLE IF NOT EXISTS location_aliases (
    id           INT UNSIGNED      NOT NULL AUTO_INCREMENT,
    location_id  SMALLINT UNSIGNED NOT NULL,
    name         VARCHAR(80)       NOT NULL,
    alias_key    VARCHAR(80)       NOT NULL,
    created_at   DATETIME          NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_location_aliases_key (alias_key),
    CONSTRAINT fk_location_aliases_location FOREIGN KEY (location_id) REFERENCES locations (id) ON DELETE CASCADE
) ENGINE=InnoDB;
