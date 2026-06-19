-- Migration: Forsta return landing page support
-- Run once in phpMyAdmin on production database (u511101901_survey_router)

-- Step 1: Return status columns
ALTER TABLE `survey_participation`
    ADD COLUMN `status` VARCHAR(20) DEFAULT NULL AFTER `redirect_url`;

ALTER TABLE `survey_participation`
    ADD COLUMN `returned_at` DATETIME DEFAULT NULL AFTER `status`;

-- Step 2: Incentive email columns
ALTER TABLE `survey_participation`
    ADD COLUMN `incentive_email` VARCHAR(255) DEFAULT NULL AFTER `returned_at`;

ALTER TABLE `survey_participation`
    ADD COLUMN `email_submitted_at` DATETIME DEFAULT NULL AFTER `incentive_email`;

-- Step 3: Fast SGUID lookup (skip if index already exists)
ALTER TABLE `survey_participation`
    ADD UNIQUE KEY `uk_participation_sguid` (`sguid`);

-- If a step fails with "Duplicate column name" or "Duplicate key name", skip that step.
