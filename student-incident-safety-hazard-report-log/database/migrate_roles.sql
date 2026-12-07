-- =====================================================================
-- Roles & permissions migration (optional: the app also runs this automatically on first page load).
-- Run in phpMyAdmin on the incident_log database if you prefer to do it by hand.
--   student / admin  ->  student / moderator / sysadmin
--   * every existing "admin" becomes a Moderator with all permissions (nothing stops working)
--   * admin@university.edu (or, if missing, the oldest moderator) becomes the System Administrator
-- =====================================================================
ALTER TABLE users ADD COLUMN permissions VARCHAR(255) NULL AFTER role;
ALTER TABLE users MODIFY role ENUM('student','admin','moderator','sysadmin') NOT NULL DEFAULT 'student';
UPDATE users SET role = 'moderator' WHERE role = 'admin';
ALTER TABLE users MODIFY role ENUM('student','moderator','sysadmin') NOT NULL DEFAULT 'student';

UPDATE users SET role = 'sysadmin', permissions = NULL
WHERE id = (SELECT id FROM (SELECT id FROM users WHERE role = 'moderator'
                            ORDER BY (email = 'admin@university.edu') DESC, id LIMIT 1) AS first_mod)
  AND NOT EXISTS (SELECT 1 FROM (SELECT id FROM users WHERE role = 'sysadmin') AS s);

UPDATE users SET permissions = 'reports.view,reports.manage,reports.edit,locations.manage,news.manage,logs.view,updates.manage,files.access'
WHERE role = 'moderator' AND permissions IS NULL;
