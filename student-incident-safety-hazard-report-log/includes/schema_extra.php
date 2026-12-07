<?php
/**
 * Schema additions that were introduced after the first release (News, profile pictures, roles & permissions).
 * ensure_schema() applies them automatically the first time a page is opened, so an existing
 * database keeps working without re-importing schema.sql. Safe to run any number of times.
 */
declare(strict_types=1);

const NEWS_CATEGORIES = ['Announcement', 'Safety Alert', 'Advisory', 'Update'];

const NEWS_DDL = "CREATE TABLE IF NOT EXISTS news (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

/** Starter posts: [title, category, summary, body, pinned, days ago] */
function news_seed_rows(): array
{
    return [
        ['Welcome to the Campus Safety Log', 'Announcement', 'How to report a hazard and follow it until it is fixed.',
         "Spotted something unsafe on campus? Use Submit Incident Report (or the Quick Report button) and describe what happened, where, and how serious it is. Photos help the safety team respond faster.\n\nEvery report moves through four stages: Reported, Assessed, Action Taken and Closed. You can follow yours under All Incident Reports and Report Updates.", 1, 2],
        ['Fire exit inspection this week', 'Safety Alert', 'Keep every fire exit and stairwell clear of boxes and furniture.',
         "The Office of Campus Safety is inspecting fire exits in all dormitories and academic buildings. Please make sure exits and stairwells are free of boxes, bikes and furniture.\n\nIf you find a blocked exit, report it right away as a High severity hazard.", 0, 5],
        ['Rainy season reminder: wet floors and ramps', 'Advisory', 'Slippery entrances and ramps are the most common hazard in the wet months.',
         "During heavy rain, entrances, ramps and walkways become slippery. Walk carefully, use handrails, and report puddles, leaks or missing wet floor signs.\n\nFacilities will prioritise any report marked Medium or High severity.", 0, 9],
        ['Evening lighting repairs on the quadrangle', 'Update', 'Lamp posts along the central walkway are being repaired.',
         "Facilities Management has started replacing the lamp posts along the Central Quadrangle walkway. Work is done in the afternoon so the path stays usable after 6 PM.\n\nIf you notice another dark spot, report it under Central Quadrangle.", 0, 14],
        ['Office hours of the Campus Safety Desk', 'Announcement', 'Monday to Friday, 8:00 AM to 5:00 PM.',
         "Reports can be submitted at any time, but the safety team reviews them during office hours: Monday to Friday, 8:00 AM to 5:00 PM.\n\nFor emergencies, contact campus security directly instead of using this portal.", 0, 20],
    ];
}

function seed_news(PDO $pdo): void
{
    $authorId = $pdo->query("SELECT id FROM users WHERE role IN ('sysadmin','moderator') AND status = 'active' ORDER BY (role = 'sysadmin') DESC, id LIMIT 1")->fetchColumn() ?: null;
    $st = $pdo->prepare('INSERT INTO news (title, category, summary, body, status, is_pinned, author_id, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?)');
    foreach (news_seed_rows() as [$title, $cat, $sum, $body, $pin, $ago]) {
        $when = date('Y-m-d H:i:s', strtotime("-{$ago} days"));
        $st->execute([$title, $cat, $sum, $body, 'published', $pin, $authorId, $when, $when]);
    }
}

/**
 * Roles: student / admin  ->  student / moderator / sysadmin.
 * Existing "admin" accounts become Moderators (keeping every permission so nothing stops working), and one of them -
 * admin@university.edu, otherwise the oldest - is promoted to System Administrator so the system always has one.
 */
function migrate_roles(PDO $pdo, callable $count): void
{
    if ($count("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'permissions'") === 0) {
        $pdo->exec("ALTER TABLE users ADD COLUMN permissions VARCHAR(255) NULL AFTER role");
    }
    $type = (string)$pdo->query("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role'")->fetchColumn();
    if (stripos($type, 'sysadmin') === false) {
        $pdo->exec("ALTER TABLE users MODIFY role ENUM('student','admin','moderator','sysadmin') NOT NULL DEFAULT 'student'");
        $pdo->exec("UPDATE users SET role = 'moderator' WHERE role = 'admin'");
        $pdo->exec("ALTER TABLE users MODIFY role ENUM('student','moderator','sysadmin') NOT NULL DEFAULT 'student'");
    }
    if ($count("SELECT COUNT(*) FROM users WHERE role = 'sysadmin'") === 0) {
        $id = $pdo->query("SELECT id FROM users WHERE role = 'moderator' ORDER BY (email = 'admin@university.edu') DESC, id LIMIT 1")->fetchColumn();
        if ($id) {
            $pdo->prepare("UPDATE users SET role = 'sysadmin', permissions = NULL WHERE id = ?")->execute([$id]);
        }
    }
    $pdo->prepare("UPDATE users SET permissions = ? WHERE role = 'moderator' AND permissions IS NULL")->execute([implode(',', array_keys(PERMISSIONS))]);
}

function ensure_schema(PDO $pdo): void
{
    if (!empty($_SESSION['schema_v4_ok'])) {
        return;
    }
    try {
        $count = fn(string $sql): int => (int)$pdo->query($sql)->fetchColumn();
        if ($count("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'avatar_path'") === 0) {
            $pdo->exec('ALTER TABLE users ADD COLUMN avatar_path VARCHAR(255) NULL AFTER department');
        }
        if ($count("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'news'") === 0) {
            $pdo->exec(NEWS_DDL);
            seed_news($pdo);
        }
        migrate_roles($pdo, $count);
        $_SESSION['schema_v4_ok'] = true;
    } catch (Throwable $e) {
        // Missing privileges or tables not imported yet: the normal pages will report the real problem.
    }
}
