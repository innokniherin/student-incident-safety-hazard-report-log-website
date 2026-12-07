-- =====================================================================
-- OPTIONAL manual migration for an existing incident_log database.
-- The portal already does this automatically the first time any page loads,
-- so you only need this file if you prefer to run it yourself in phpMyAdmin.
-- It adds the profile-picture column and the news table. No data is deleted; safe to re-run.
-- =====================================================================
USE incident_log;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'avatar_path');
SET @s := IF(@c = 0, 'ALTER TABLE users ADD COLUMN avatar_path VARCHAR(255) NULL AFTER department', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS news (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  title      VARCHAR(150) NOT NULL,
  category   ENUM('Announcement','Safety Alert','Advisory','Update') NOT NULL DEFAULT 'Announcement',
  summary    VARCHAR(255) NULL,
  body       TEXT NOT NULL,
  status     ENUM('published','draft') NOT NULL DEFAULT 'published',
  is_pinned  TINYINT(1) NOT NULL DEFAULT 0,
  author_id  INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_news_status_date (status, created_at),
  CONSTRAINT fk_news_author FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT chk_news_title CHECK (CHAR_LENGTH(title) >= 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Starter posts, only when the news table is empty
SET @empty := (SELECT COUNT(*) = 0 FROM news);
INSERT INTO news (title, category, summary, body, status, is_pinned, author_id, created_at, updated_at)
SELECT 'Welcome to the Campus Safety Log','Announcement','How to report a hazard and follow it until it is fixed.','Spotted something unsafe on campus? Use Submit Incident Report (or the Quick Report button) and describe what happened, where, and how serious it is. Photos help the safety team respond faster.\n\nEvery report moves through four stages: Reported, Assessed, Action Taken and Closed. You can follow yours under All Incident Reports and Report Updates.','published',1,(SELECT MIN(id) FROM users WHERE role = 'admin'),NOW() - INTERVAL 2 DAY,NOW() - INTERVAL 2 DAY FROM DUAL WHERE @empty;
INSERT INTO news (title, category, summary, body, status, is_pinned, author_id, created_at, updated_at)
SELECT 'Fire exit inspection this week','Safety Alert','Keep every fire exit and stairwell clear of boxes and furniture.','The Office of Campus Safety is inspecting fire exits in all dormitories and academic buildings. Please make sure exits and stairwells are free of boxes, bikes and furniture.\n\nIf you find a blocked exit, report it right away as a High severity hazard.','published',0,(SELECT MIN(id) FROM users WHERE role = 'admin'),NOW() - INTERVAL 5 DAY,NOW() - INTERVAL 5 DAY FROM DUAL WHERE @empty;
INSERT INTO news (title, category, summary, body, status, is_pinned, author_id, created_at, updated_at)
SELECT 'Rainy season reminder: wet floors and ramps','Advisory','Slippery entrances and ramps are the most common hazard in the wet months.','During heavy rain, entrances, ramps and walkways become slippery. Walk carefully, use handrails, and report puddles, leaks or missing wet floor signs.\n\nFacilities will prioritise any report marked Medium or High severity.','published',0,(SELECT MIN(id) FROM users WHERE role = 'admin'),NOW() - INTERVAL 9 DAY,NOW() - INTERVAL 9 DAY FROM DUAL WHERE @empty;
INSERT INTO news (title, category, summary, body, status, is_pinned, author_id, created_at, updated_at)
SELECT 'Evening lighting repairs on the quadrangle','Update','Lamp posts along the central walkway are being repaired.','Facilities Management has started replacing the lamp posts along the Central Quadrangle walkway. Work is done in the afternoon so the path stays usable after 6 PM.\n\nIf you notice another dark spot, report it under Central Quadrangle.','published',0,(SELECT MIN(id) FROM users WHERE role = 'admin'),NOW() - INTERVAL 14 DAY,NOW() - INTERVAL 14 DAY FROM DUAL WHERE @empty;
INSERT INTO news (title, category, summary, body, status, is_pinned, author_id, created_at, updated_at)
SELECT 'Office hours of the Campus Safety Desk','Announcement','Monday to Friday, 8:00 AM to 5:00 PM.','Reports can be submitted at any time, but the safety team reviews them during office hours: Monday to Friday, 8:00 AM to 5:00 PM.\n\nFor emergencies, contact campus security directly instead of using this portal.','published',0,(SELECT MIN(id) FROM users WHERE role = 'admin'),NOW() - INTERVAL 20 DAY,NOW() - INTERVAL 20 DAY FROM DUAL WHERE @empty;
