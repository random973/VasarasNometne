-- 002: Pieteikšanās un administratīvās izskatīšanas dati.
-- Palaist pēc mm_camps izveides. Pārbaudīt: mm_camps.id = INT UNSIGNED,
-- ENGINE=InnoDB. Neveido jaunu datubāzi un neizdzēš esošās tabulas.
-- Ja tabula jau pastāv ar citu struktūru, IF NOT EXISTS to NELABOS.
CREATE TABLE IF NOT EXISTS mm_applications (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    camp_id INT UNSIGNED NOT NULL,

    guardian_name VARCHAR(120) NOT NULL,
    guardian_email VARCHAR(254) NOT NULL,
    guardian_phone VARCHAR(40) NOT NULL,

    child_name VARCHAR(120) NOT NULL,
    child_age TINYINT UNSIGNED NOT NULL,

    -- Veselības piezīmes ir īpaši aizsargājami personas dati.
    -- Prototipa testiem izmantot tikai izdomātu informāciju.
    care_notes VARCHAR(600) NULL,

    status ENUM('jauns','apstiprinats','noraidits') NOT NULL DEFAULT 'jauns',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    decided_at DATETIME NULL,

    PRIMARY KEY (id),
    INDEX ix_application_camp_status (camp_id,status),
    INDEX ix_application_status_date (status,created_at),
    UNIQUE KEY uq_camp_guardian_child (camp_id,guardian_email,child_name),

    CONSTRAINT mm_applications_camp_fk
        FOREIGN KEY (camp_id) REFERENCES mm_camps(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vietu skaits = 'jauns' + 'apstiprinats'. Noraidītie vietas neaizņem.
-- Svarīgi: šī SQL migrācija nepievieno īstus bērnu datus.
