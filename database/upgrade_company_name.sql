-- Run once on an existing LeadPilot database to add company names.
USE leadpilot;
ALTER TABLE users ADD COLUMN company_name VARCHAR(190) NULL AFTER name;
