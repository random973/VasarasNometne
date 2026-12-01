-- 003: Lietotāju kļūdu ziņojumi (H3 vērtēšanas kritērijam)
-- Izpilda projekta ESOŠAJĀ datubāzē phpMyAdmin; neskar esošās tabulas.
-- Neievietot .sql failu publiski pieejamajā servera mapē.
CREATE TABLE IF NOT EXISTS mm_bug_reports (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    category ENUM('funkcionalitate','izskats','pieejamiba','cits')
        NOT NULL DEFAULT 'funkcionalitate',
    page_path VARCHAR(255) NOT NULL,
    description TEXT NOT NULL,
    steps_to_reproduce VARCHAR(1200) NULL,
    contact_email VARCHAR(254) NULL,
    status ENUM('jauns','izskatisana','atrisinats') NOT NULL DEFAULT 'jauns',
    admin_note VARCHAR(1200) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    PRIMARY KEY (id),
    INDEX ix_bug_status_created (status, created_at),
    INDEX ix_bug_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pārbaude: SHOW COLUMNS FROM mm_bug_reports;
