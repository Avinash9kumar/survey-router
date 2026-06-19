-- AER Survey Panel Router - Database Schema
-- MySQL 8.0+ / MariaDB 10.4+
-- Run once during initial deployment

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- --------------------------------------------------------
-- IP GEO cache (performance: avoid repeated API calls)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `ip_cache` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ip`            VARCHAR(45)  NOT NULL,
    `raw_response`  JSON         NOT NULL,
    `country_code`  VARCHAR(10)  DEFAULT NULL,
    `country`       VARCHAR(100) DEFAULT NULL,
    `region_name`   VARCHAR(100) DEFAULT NULL,
    `city`          VARCHAR(100) DEFAULT NULL,
    `postal`        VARCHAR(20)  DEFAULT NULL,
    `latitude`      DECIMAL(10,7) DEFAULT NULL,
    `longitude`     DECIMAL(10,7) DEFAULT NULL,
    `timezone`      VARCHAR(64)  DEFAULT NULL,
    `isp`           VARCHAR(255) DEFAULT NULL,
    `organization_name` VARCHAR(255) DEFAULT NULL,
    `asn_number`    VARCHAR(32)  DEFAULT NULL,
    `connection_type` VARCHAR(64) DEFAULT NULL,
    `vpn_flag`      TINYINT(1)   NOT NULL DEFAULT 0,
    `proxy_flag`    TINYINT(1)   NOT NULL DEFAULT 0,
    `tor_flag`      TINYINT(1)   NOT NULL DEFAULT 0,
    `cached_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `expires_at`    DATETIME     NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_ip_cache_ip` (`ip`),
    KEY `idx_ip_cache_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Respondents (one row per unique IP)
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `respondents` (
    `id`                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ip`                  VARCHAR(45)  NOT NULL,
    `country_code`        VARCHAR(10)  DEFAULT NULL,
    `country`             VARCHAR(100) DEFAULT NULL,
    `region_name`         VARCHAR(100) DEFAULT NULL,
    `city`                VARCHAR(100) DEFAULT NULL,
    `postal`              VARCHAR(20)  DEFAULT NULL,
    `latitude`            DECIMAL(10,7) DEFAULT NULL,
    `longitude`           DECIMAL(10,7) DEFAULT NULL,
    `timezone`            VARCHAR(64)  DEFAULT NULL,
    `isp`                 VARCHAR(255) DEFAULT NULL,
    `organization_name`   VARCHAR(255) DEFAULT NULL,
    `asn_number`          VARCHAR(32)  DEFAULT NULL,
    `connection_type`     VARCHAR(64)  DEFAULT NULL,
    `vpn_flag`            TINYINT(1)   NOT NULL DEFAULT 0,
    `proxy_flag`          TINYINT(1)   NOT NULL DEFAULT 0,
    `tor_flag`            TINYINT(1)   NOT NULL DEFAULT 0,
    `browser`             VARCHAR(128) DEFAULT NULL,
    `language_header`     VARCHAR(255) DEFAULT NULL,
    `user_agent`          TEXT         DEFAULT NULL,
    `referer`             TEXT         DEFAULT NULL,
    `first_seen`          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_seen`           DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `total_surveys`       INT UNSIGNED NOT NULL DEFAULT 0,
    `duplicate_attempts`  INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at`          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_respondents_ip` (`ip`),
    KEY `idx_respondents_country` (`country_code`),
    KEY `idx_respondents_last_seen` (`last_seen`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Survey participation history
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `survey_participation` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `respondent_id` INT UNSIGNED NOT NULL,
    `surveyid`      VARCHAR(20)  NOT NULL,
    `sguid`         VARCHAR(64)  NOT NULL,
    `redirect_url`  TEXT         NOT NULL,
    `status`              VARCHAR(20)  DEFAULT NULL,
    `returned_at`         DATETIME     DEFAULT NULL,
    `incentive_email`     VARCHAR(255) DEFAULT NULL,
    `email_submitted_at`  DATETIME     DEFAULT NULL,
    `created_at`          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_participation_respondent` (`respondent_id`),
    KEY `idx_participation_surveyid` (`surveyid`),
    UNIQUE KEY `uk_participation_sguid` (`sguid`),
    UNIQUE KEY `uk_participation_respondent_survey` (`respondent_id`, `surveyid`),
    CONSTRAINT `fk_participation_respondent`
        FOREIGN KEY (`respondent_id`) REFERENCES `respondents` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Duplicate attempt log
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `duplicate_attempts` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `respondent_id` INT UNSIGNED NOT NULL,
    `surveyid`      VARCHAR(20)  NOT NULL,
    `ip`            VARCHAR(45)  NOT NULL,
    `country`       VARCHAR(100) DEFAULT NULL,
    `city`          VARCHAR(100) DEFAULT NULL,
    `isp`           VARCHAR(255) DEFAULT NULL,
    `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_duplicate_respondent` (`respondent_id`),
    KEY `idx_duplicate_surveyid` (`surveyid`),
    KEY `idx_duplicate_ip` (`ip`),
    CONSTRAINT `fk_duplicate_respondent`
        FOREIGN KEY (`respondent_id`) REFERENCES `respondents` (`id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
