-- =====================================================================
-- Student Incident, Safety & Hazard Report Log  -  Database
-- Compatible with MySQL 5.7+/8.x and MariaDB 10.3+ (XAMPP / WAMP / LAMP)
-- WARNING: running this file DROPS and recreates the incident_log tables.
-- =====================================================================
CREATE DATABASE IF NOT EXISTS incident_log CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE incident_log;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS news;
DROP TABLE IF EXISTS report_updates;
DROP TABLE IF EXISTS incident_reports;
DROP TABLE IF EXISTS campus_locations;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- 1. users : System Administrator, Moderator and Student accounts
--    (role = access level, permissions = comma list of what a Moderator may do, avatar_path = profile picture)
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  student_id    VARCHAR(30)  NULL,
  full_name     VARCHAR(100) NOT NULL,
  email         VARCHAR(120) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('student','moderator','sysadmin') NOT NULL DEFAULT 'student',
  permissions   VARCHAR(255) NULL COMMENT 'Moderator permissions (comma list); sysadmin has all, student none',
  phone         VARCHAR(30)  NULL,
  department    VARCHAR(100) NULL,
  avatar_path   VARCHAR(255) NULL COMMENT 'Profile picture file name (uploads/)',
  status        ENUM('active','inactive') NOT NULL DEFAULT 'active',
  last_login    DATETIME NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_student_id (student_id),
  KEY idx_users_role (role),
  CONSTRAINT chk_users_name CHECK (CHAR_LENGTH(full_name) >= 2)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 2. campus_locations : buildings, zones and their known exact spots
-- ---------------------------------------------------------------------
CREATE TABLE campus_locations (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  building_name VARCHAR(100) NOT NULL,
  zone_type     ENUM('Academic Building','Administrative','Laboratory','Library','Dormitory','Cafeteria','Sports & Recreation','Outdoor / Grounds','Parking','Other') NOT NULL DEFAULT 'Academic Building',
  exact_spots   TEXT NULL COMMENT 'Comma-separated known spots, e.g. Main Stairs, Room 101',
  description   TEXT NULL,
  status        ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_location_building (building_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 3. incident_reports : every incident / hazard report
-- ---------------------------------------------------------------------
CREATE TABLE incident_reports (
  id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  report_code       VARCHAR(20)  NULL,
  title             VARCHAR(150) NOT NULL,
  description       TEXT NOT NULL,
  severity          ENUM('Low','Medium','High') NOT NULL DEFAULT 'Low',
  status            ENUM('Reported','Assessed','Action Taken','Closed') NOT NULL DEFAULT 'Reported',
  location_id       INT UNSIGNED NOT NULL,
  exact_spot        VARCHAR(150) NOT NULL,
  incident_datetime DATETIME NOT NULL,
  evidence_ref      VARCHAR(255) NULL COMMENT 'Photo reference, link or note',
  evidence_path     VARCHAR(255) NULL COMMENT 'Uploaded photo file name (uploads/)',
  remarks           TEXT NULL,
  reporter_id       INT UNSIGNED NOT NULL,
  assigned_to       INT UNSIGNED NULL,
  closed_at         DATETIME NULL,
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_report_code (report_code),
  KEY idx_reports_status (status),
  KEY idx_reports_severity (severity),
  KEY idx_reports_incident_dt (incident_datetime),
  KEY idx_reports_location (location_id),
  KEY idx_reports_reporter (reporter_id),
  CONSTRAINT fk_reports_location FOREIGN KEY (location_id) REFERENCES campus_locations(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_reports_reporter FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_reports_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT chk_reports_title CHECK (CHAR_LENGTH(title) >= 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 4. report_updates : status changes, comments and resolution history
-- ---------------------------------------------------------------------
CREATE TABLE report_updates (
  id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  report_id   INT UNSIGNED NOT NULL,
  user_id     INT UNSIGNED NULL,
  update_type ENUM('Submitted','Status Change','Assignment','Comment','Edited') NOT NULL,
  old_status  ENUM('Reported','Assessed','Action Taken','Closed') NULL,
  new_status  ENUM('Reported','Assessed','Action Taken','Closed') NULL,
  comment     TEXT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_updates_report (report_id),
  KEY idx_updates_created (created_at),
  CONSTRAINT fk_updates_report FOREIGN KEY (report_id) REFERENCES incident_reports(id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_updates_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 5. news : announcements and safety advisories (System Administrator / permitted Moderators post, everyone reads)
-- ---------------------------------------------------------------------
CREATE TABLE news (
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

-- =====================================================================
-- SAMPLE DATA
--   System Administrator : admin@university.edu  / Admin@123
--   Moderator            : safety@university.edu / Admin@123
--   Admin 2 : safety@university.edu  / Admin@123
--   Student : maria.santos@student.university.edu / Student@123  (and 4 more)
-- =====================================================================

INSERT INTO users (student_id, full_name, email, password_hash, role, permissions, phone, department, status) VALUES
(NULL,'System Administrator','admin@university.edu','$2y$10$zWmyEnwE5sUvH6sPd9VGOOzWlGVc955W66zDMjgU4oSQPoAQF6cd.','sysadmin',NULL,'0917-100-0001','Office of Campus Safety','active'),
(NULL,'Engr. Ramon Dela Cruz','safety@university.edu','$2y$10$zWmyEnwE5sUvH6sPd9VGOOzWlGVc955W66zDMjgU4oSQPoAQF6cd.','moderator','reports.view,reports.manage,reports.edit,news.manage,logs.view,updates.manage,files.access','0917-100-0002','Facilities Management Office','active'),
('2023-0001','Maria Santos','maria.santos@student.university.edu','$2y$10$CarbCY7OZZ2lk9Wdr1StCep5ZFjmCHEboPpNu2CRVvI7JQSpg/fK6','student',NULL,'0918-200-0001','College of Engineering','active'),
('2023-0002','Juan Reyes','juan.reyes@student.university.edu','$2y$10$CarbCY7OZZ2lk9Wdr1StCep5ZFjmCHEboPpNu2CRVvI7JQSpg/fK6','student',NULL,'0918-200-0002','College of Education','active'),
('2022-0145','Angela Bautista','angela.bautista@student.university.edu','$2y$10$CarbCY7OZZ2lk9Wdr1StCep5ZFjmCHEboPpNu2CRVvI7JQSpg/fK6','student',NULL,'0918-200-0003','College of Nursing','active'),
('2024-0310','Paolo Garcia','paolo.garcia@student.university.edu','$2y$10$CarbCY7OZZ2lk9Wdr1StCep5ZFjmCHEboPpNu2CRVvI7JQSpg/fK6','student',NULL,'0918-200-0004','College of Business','active'),
('2021-0077','Kristine Mendoza','kristine.mendoza@student.university.edu','$2y$10$CarbCY7OZZ2lk9Wdr1StCep5ZFjmCHEboPpNu2CRVvI7JQSpg/fK6','student',NULL,'0918-200-0005','College of Arts and Sciences','active');

INSERT INTO campus_locations (building_name, zone_type, exact_spots, description, status) VALUES
('Engineering Building','Academic Building','Main Stairs, East Stairwell, Room 201, Hallway 2F, Restroom 1F','Four-storey building housing the College of Engineering.','active'),
('Science Laboratory Complex','Laboratory','Chemistry Lab, Physics Lab, Storage Room, Corridor','Chemistry, Physics and Biology laboratories.','active'),
('Main Library','Library','Reading Hall, Entrance Ramp, Study Cubicles, Elevator','Central university library.','active'),
('Student Center','Administrative','Registrar Queue Area, Lobby, Back Door','Student services and organization offices.','active'),
('Cafeteria','Cafeteria','Serving Counter, Dining Area, Kitchen Entrance','Main student canteen.','active'),
('Gymnasium','Sports & Recreation','Court Floor, Bleachers, Locker Room','Indoor sports facility.','active'),
('North Dormitory','Dormitory','Hallway 3F, Laundry Area, Fire Exit','Residence hall for male students.','active'),
('Main Parking Area','Parking','Entrance Gate, Row C, Motorcycle Bay','Open-air parking lot near the main gate.','active'),
('Central Quadrangle','Outdoor / Grounds','Fountain, Walkway, Flagpole Area','Open grounds at the heart of the campus.','active'),
('Nursing Skills Building','Academic Building','Simulation Lab, Ramp, Rooftop Access','College of Nursing facilities.','active');

INSERT INTO incident_reports (report_code, title, description, severity, status, location_id, exact_spot, incident_datetime, evidence_ref, evidence_path, remarks, reporter_id, assigned_to, closed_at, created_at, updated_at) VALUES
('IR-2026-0001','Broken step on east stairwell','The third step from the top of the east stairwell is cracked and has a loose edge. Two students tripped this week.','High','Closed',1,'East Stairwell','2026-01-12 09:15:00','Photo taken on phone; Facebook group post',NULL,'Reported by a student; please act as soon as possible.',3,2,'2026-01-16 17:15:00','2026-01-12 12:15:00','2026-01-16 17:15:00'),
('IR-2026-0002','Exposed electrical wiring near Room 201','Wires hang from a broken wall socket beside the door of Room 201. The cover plate is missing.','High','Closed',1,'Room 201','2026-01-27 14:40:00','IMG_2201.jpg',NULL,'Reported by a student; please act as soon as possible.',4,2,'2026-02-02 23:40:00','2026-01-27 19:40:00','2026-02-02 23:40:00'),
('IR-2026-0003','Wet floor at cafeteria entrance','Water leaks from the roof when it rains and pools at the entrance, creating a slip hazard.','Medium','Closed',5,'Dining Area','2026-02-05 12:10:00',NULL,NULL,NULL,5,1,'2026-02-12 14:10:00','2026-02-05 13:10:00','2026-02-12 14:10:00'),
('IR-2026-0004','Poor lighting along the walkway','Three lamp posts on the quadrangle walkway are not working. The area is very dark after 6 PM.','Medium','Closed',9,'Walkway','2026-02-18 18:45:00','Night photo, see attached',NULL,NULL,6,2,'2026-02-22 04:45:00','2026-02-18 23:45:00','2026-02-22 04:45:00'),
('IR-2026-0005','Cracked basketball court floor','Large crack on the court floor near the free-throw line. Players may twist their ankles.','Medium','Closed',6,'Court Floor','2026-03-03 16:00:00',NULL,NULL,NULL,7,1,'2026-03-10 22:00:00','2026-03-03 19:00:00','2026-03-10 22:00:00'),
('IR-2026-0006','Chemical smell in storage room','Strong chemical odour near the storage room. Possible leaking container.','High','Closed',2,'Storage Room','2026-03-14 10:30:00','Lab technician informed verbally',NULL,'Reported by a student; please act as soon as possible.',3,2,'2026-03-18 18:30:00','2026-03-14 15:30:00','2026-03-18 18:30:00'),
('IR-2026-0007','Loose handrail at library ramp','The metal handrail on the entrance ramp wobbles when used.','Medium','Closed',3,'Entrance Ramp','2026-03-25 08:20:00',NULL,NULL,NULL,4,1,'2026-04-05 19:20:00','2026-03-25 12:20:00','2026-04-05 19:20:00'),
('IR-2026-0008','Broken ceiling tile in hallway','A ceiling tile has fallen and others look water-damaged.','Low','Closed',1,'Hallway 2F','2026-04-02 13:05:00','IMG_3310.jpg',NULL,NULL,5,2,'2026-04-09 20:05:00','2026-04-02 15:05:00','2026-04-09 20:05:00'),
('IR-2026-0009','Potholes at parking entrance','Deep potholes at the entrance gate damage vehicles and are dangerous for motorcycles.','Medium','Closed',8,'Entrance Gate','2026-04-16 07:50:00',NULL,NULL,NULL,6,1,'2026-04-22 16:50:00','2026-04-16 11:50:00','2026-04-22 16:50:00'),
('IR-2026-0010','Blocked fire exit','Boxes and furniture are stored in front of the fire exit door on the 3rd floor.','High','Closed',7,'Fire Exit','2026-04-29 20:10:00','Photo of blocked door',NULL,'Reported by a student; please act as soon as possible.',7,2,'2026-05-08 03:10:00','2026-04-29 22:10:00','2026-05-08 03:10:00'),
('IR-2026-0011','Malfunctioning elevator door','Library elevator doors close too quickly and nearly hit a student using crutches.','High','Closed',3,'Elevator','2026-05-08 11:25:00',NULL,NULL,'Reported by a student; please act as soon as possible.',3,2,'2026-05-16 20:25:00','2026-05-08 14:25:00','2026-05-16 20:25:00'),
('IR-2026-0012','Leaking pipe in restroom','Water leaks from a pipe under the sink, floor remains wet all day.','Low','Closed',1,'Restroom 1F','2026-05-20 15:35:00',NULL,NULL,NULL,4,1,'2026-05-29 22:35:00','2026-05-20 16:35:00','2026-05-29 22:35:00'),
('IR-2026-0013','Slippery ramp when raining','The ramp has no anti-slip surface and becomes dangerous in the rain.','Medium','Action Taken',10,'Ramp','2026-06-03 09:00:00','Video link on drive',NULL,NULL,5,2,NULL,'2026-06-03 10:00:00','2026-06-09 12:00:00'),
('IR-2026-0014','Flickering lights in laundry area','Fluorescent lights flicker constantly and one fixture sparks occasionally.','High','Action Taken',7,'Laundry Area','2026-06-17 21:15:00',NULL,NULL,'Reported by a student; please act as soon as possible.',6,2,NULL,'2026-06-18 01:15:00','2026-06-22 03:15:00'),
('IR-2026-0015','Uneven pavement near fountain','Raised tiles near the fountain cause tripping.','Low','Closed',9,'Fountain','2026-07-01 10:40:00',NULL,NULL,NULL,7,1,'2026-07-11 18:40:00','2026-07-01 12:40:00','2026-07-11 18:40:00'),
('IR-2026-0016','Broken glass at locker room','Shattered window glass on the floor of the locker room.','High','Closed',6,'Locker Room','2026-07-14 17:20:00','IMG_4418.jpg',NULL,'Reported by a student; please act as soon as possible.',3,2,'2026-07-26 02:20:00','2026-07-14 21:20:00','2026-07-26 02:20:00'),
('IR-2026-0017','Missing manhole cover','Open drain without cover near the walkway to the dormitory.','High','Closed',9,'Walkway','2026-07-28 06:55:00',NULL,NULL,'Reported by a student; please act as soon as possible.',4,2,'2026-08-02 13:55:00','2026-07-28 10:55:00','2026-08-02 13:55:00'),
('IR-2026-0018','Overflowing trash near kitchen','Garbage stacked near the kitchen entrance attracts pests.','Low','Closed',5,'Kitchen Entrance','2026-08-06 13:30:00',NULL,NULL,NULL,5,1,'2026-08-12 20:30:00','2026-08-06 15:30:00','2026-08-12 20:30:00'),
('IR-2026-0019','Fume hood not working','The chemistry lab fume hood does not extract air; students noticed fumes in the room.','High','Action Taken',2,'Chemistry Lab','2026-08-19 14:10:00','Lab incident note',NULL,'Reported by a student; please act as soon as possible.',6,2,NULL,'2026-08-19 16:10:00','2026-08-26 19:10:00'),
('IR-2026-0020','Wobbly bleachers','The top row of bleachers moves when people sit down.','Medium','Assessed',6,'Bleachers','2026-09-02 15:45:00',NULL,NULL,NULL,7,2,NULL,'2026-09-02 20:45:00','2026-09-03 23:45:00'),
('IR-2026-0021','Dim lights in Row C parking','Several lights in Row C are off; vehicle break-ins were rumoured.','Medium','Assessed',8,'Row C','2026-09-15 19:20:00',NULL,NULL,NULL,3,1,NULL,'2026-09-16 00:20:00','2026-09-20 03:20:00'),
('IR-2026-0022','Cracked window in Room 201','A window pane has a long crack and may fall during strong wind.','Medium','Assessed',1,'Room 201','2026-09-28 09:35:00','IMG_5102.jpg',NULL,NULL,4,2,NULL,'2026-09-28 13:35:00','2026-10-02 13:35:00'),
('IR-2026-0023','Rusty rooftop access ladder','The ladder to the rooftop is badly rusted and unsafe.','High','Assessed',10,'Rooftop Access','2026-10-07 11:00:00',NULL,NULL,'Reported by a student; please act as soon as possible.',5,2,NULL,'2026-10-07 15:00:00','2026-10-11 15:00:00'),
('IR-2026-0024','Slippery floor in lobby after mopping','No wet floor sign placed after mopping; a student slipped.','Low','Closed',4,'Lobby','2026-10-14 08:05:00',NULL,NULL,NULL,6,1,'2026-10-20 14:05:00','2026-10-14 10:05:00','2026-10-20 14:05:00'),
('IR-2026-0025','Loose floor tile in simulation lab','A tile moves underfoot near the simulation beds.','Low','Reported',10,'Simulation Lab','2026-10-22 10:15:00',NULL,NULL,NULL,7,NULL,NULL,'2026-10-22 15:15:00','2026-10-22 15:15:00'),
('IR-2026-0026','Sparking outlet in registrar queue area','Outlet near the queue area sparks when phones are plugged in.','High','Reported',4,'Registrar Queue Area','2026-11-04 10:50:00','Photo to follow',NULL,'Reported by a student; please act as soon as possible.',3,NULL,NULL,'2026-11-04 11:50:00','2026-11-04 11:50:00'),
('IR-2026-0027','Broken study cubicle chair','Metal frame of a chair is bent and pinches users.','Low','Reported',3,'Study Cubicles','2026-11-10 14:25:00',NULL,NULL,NULL,4,NULL,NULL,'2026-11-10 15:25:00','2026-11-10 15:25:00'),
('IR-2026-0028','Water pooling on motorcycle bay','Poor drainage leaves a large puddle after rain, hiding potholes.','Medium','Reported',8,'Motorcycle Bay','2026-11-17 08:40:00',NULL,NULL,NULL,5,NULL,NULL,'2026-11-17 09:40:00','2026-11-17 09:40:00'),
('IR-2026-0029','Handrail missing on east stairwell','One section of the handrail was removed and never replaced.','Medium','Reported',1,'East Stairwell','2026-11-20 16:10:00','Photo uploaded to group chat',NULL,NULL,6,NULL,NULL,'2026-11-20 21:10:00','2026-11-20 21:10:00');

INSERT INTO report_updates (report_id, user_id, update_type, old_status, new_status, comment, created_at) VALUES
(1,3,'Submitted',NULL,'Reported','Report submitted by student.','2026-01-12 12:15:00'),
(1,1,'Assignment',NULL,NULL,'Assigned to Engr. Ramon Dela Cruz for assessment.','2026-01-14 15:15:00'),
(1,2,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-01-14 15:15:00'),
(1,2,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-01-15 15:15:00'),
(1,2,'Comment',NULL,NULL,'Temporary warning signs and barriers installed while repairs continue.','2026-01-15 17:15:00'),
(1,2,'Status Change','Action Taken','Closed','Area re-inspected and found safe. Case closed.','2026-01-16 17:15:00'),
(2,4,'Submitted',NULL,'Reported','Report submitted by student.','2026-01-27 19:40:00'),
(2,1,'Assignment',NULL,NULL,'Assigned to Engr. Ramon Dela Cruz for assessment.','2026-01-28 20:40:00'),
(2,2,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-01-28 20:40:00'),
(2,2,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-01-29 20:40:00'),
(2,2,'Comment',NULL,NULL,'Temporary warning signs and barriers installed while repairs continue.','2026-01-29 22:40:00'),
(2,2,'Status Change','Action Taken','Closed','Area re-inspected and found safe. Case closed.','2026-02-02 23:40:00'),
(3,5,'Submitted',NULL,'Reported','Report submitted by student.','2026-02-05 13:10:00'),
(3,1,'Assignment',NULL,NULL,'Assigned to System Administrator for assessment.','2026-02-07 13:10:00'),
(3,1,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-02-07 13:10:00'),
(3,1,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-02-11 13:10:00'),
(3,1,'Status Change','Action Taken','Closed','Area re-inspected and found safe. Case closed.','2026-02-12 14:10:00'),
(4,6,'Submitted',NULL,'Reported','Report submitted by student.','2026-02-18 23:45:00'),
(4,1,'Assignment',NULL,NULL,'Assigned to Engr. Ramon Dela Cruz for assessment.','2026-02-20 02:45:00'),
(4,2,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-02-20 02:45:00'),
(4,2,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-02-21 03:45:00'),
(4,2,'Status Change','Action Taken','Closed','Area re-inspected and found safe. Case closed.','2026-02-22 04:45:00'),
(5,7,'Submitted',NULL,'Reported','Report submitted by student.','2026-03-03 19:00:00'),
(5,1,'Assignment',NULL,NULL,'Assigned to System Administrator for assessment.','2026-03-07 20:00:00'),
(5,1,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-03-07 20:00:00'),
(5,1,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-03-08 22:00:00'),
(5,1,'Status Change','Action Taken','Closed','Area re-inspected and found safe. Case closed.','2026-03-10 22:00:00'),
(6,3,'Submitted',NULL,'Reported','Report submitted by student.','2026-03-14 15:30:00'),
(6,1,'Assignment',NULL,NULL,'Assigned to Engr. Ramon Dela Cruz for assessment.','2026-03-16 17:30:00'),
(6,2,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-03-16 17:30:00'),
(6,2,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-03-17 17:30:00'),
(6,2,'Comment',NULL,NULL,'Temporary warning signs and barriers installed while repairs continue.','2026-03-17 19:30:00'),
(6,2,'Status Change','Action Taken','Closed','Area re-inspected and found safe. Case closed.','2026-03-18 18:30:00'),
(7,4,'Submitted',NULL,'Reported','Report submitted by student.','2026-03-25 12:20:00'),
(7,1,'Assignment',NULL,NULL,'Assigned to System Administrator for assessment.','2026-03-29 14:20:00'),
(7,1,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-03-29 14:20:00'),
(7,1,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-04-02 17:20:00'),
(7,1,'Status Change','Action Taken','Closed','Area re-inspected and found safe. Case closed.','2026-04-05 19:20:00'),
(8,5,'Submitted',NULL,'Reported','Report submitted by student.','2026-04-02 15:05:00'),
(8,1,'Assignment',NULL,NULL,'Assigned to Engr. Ramon Dela Cruz for assessment.','2026-04-04 16:05:00'),
(8,2,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-04-04 16:05:00'),
(8,2,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-04-05 18:05:00'),
(8,2,'Status Change','Action Taken','Closed','Area re-inspected and found safe. Case closed.','2026-04-09 20:05:00'),
(9,6,'Submitted',NULL,'Reported','Report submitted by student.','2026-04-16 11:50:00'),
(9,1,'Assignment',NULL,NULL,'Assigned to System Administrator for assessment.','2026-04-19 11:50:00'),
(9,1,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-04-19 11:50:00'),
(9,1,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-04-20 14:50:00'),
(9,1,'Status Change','Action Taken','Closed','Area re-inspected and found safe. Case closed.','2026-04-22 16:50:00'),
(10,7,'Submitted',NULL,'Reported','Report submitted by student.','2026-04-29 22:10:00'),
(10,1,'Assignment',NULL,NULL,'Assigned to Engr. Ramon Dela Cruz for assessment.','2026-05-04 01:10:00'),
(10,2,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-05-04 01:10:00'),
(10,2,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-05-05 01:10:00'),
(10,2,'Comment',NULL,NULL,'Temporary warning signs and barriers installed while repairs continue.','2026-05-05 03:10:00'),
(10,2,'Status Change','Action Taken','Closed','Area re-inspected and found safe. Case closed.','2026-05-08 03:10:00'),
(11,3,'Submitted',NULL,'Reported','Report submitted by student.','2026-05-08 14:25:00'),
(11,1,'Assignment',NULL,NULL,'Assigned to Engr. Ramon Dela Cruz for assessment.','2026-05-12 17:25:00'),
(11,2,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-05-12 17:25:00'),
(11,2,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-05-13 17:25:00'),
(11,2,'Comment',NULL,NULL,'Temporary warning signs and barriers installed while repairs continue.','2026-05-13 19:25:00'),
(11,2,'Status Change','Action Taken','Closed','Area re-inspected and found safe. Case closed.','2026-05-16 20:25:00'),
(12,4,'Submitted',NULL,'Reported','Report submitted by student.','2026-05-20 16:35:00'),
(12,1,'Assignment',NULL,NULL,'Assigned to System Administrator for assessment.','2026-05-21 18:35:00'),
(12,1,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-05-21 18:35:00'),
(12,1,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-05-25 20:35:00'),
(12,1,'Status Change','Action Taken','Closed','Area re-inspected and found safe. Case closed.','2026-05-29 22:35:00'),
(13,5,'Submitted',NULL,'Reported','Report submitted by student.','2026-06-03 10:00:00'),
(13,1,'Assignment',NULL,NULL,'Assigned to Engr. Ramon Dela Cruz for assessment.','2026-06-07 12:00:00'),
(13,2,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-06-07 12:00:00'),
(13,2,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-06-09 12:00:00'),
(14,6,'Submitted',NULL,'Reported','Report submitted by student.','2026-06-18 01:15:00'),
(14,1,'Assignment',NULL,NULL,'Assigned to Engr. Ramon Dela Cruz for assessment.','2026-06-19 02:15:00'),
(14,2,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-06-19 02:15:00'),
(14,2,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-06-22 03:15:00'),
(14,2,'Comment',NULL,NULL,'Temporary warning signs and barriers installed while repairs continue.','2026-06-22 05:15:00'),
(15,7,'Submitted',NULL,'Reported','Report submitted by student.','2026-07-01 12:40:00'),
(15,1,'Assignment',NULL,NULL,'Assigned to System Administrator for assessment.','2026-07-05 15:40:00'),
(15,1,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-07-05 15:40:00'),
(15,1,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-07-09 15:40:00'),
(15,1,'Status Change','Action Taken','Closed','Area re-inspected and found safe. Case closed.','2026-07-11 18:40:00'),
(16,3,'Submitted',NULL,'Reported','Report submitted by student.','2026-07-14 21:20:00'),
(16,1,'Assignment',NULL,NULL,'Assigned to Engr. Ramon Dela Cruz for assessment.','2026-07-17 22:20:00'),
(16,2,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-07-17 22:20:00'),
(16,2,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-07-22 00:20:00'),
(16,2,'Comment',NULL,NULL,'Temporary warning signs and barriers installed while repairs continue.','2026-07-22 02:20:00'),
(16,2,'Status Change','Action Taken','Closed','Area re-inspected and found safe. Case closed.','2026-07-26 02:20:00'),
(17,4,'Submitted',NULL,'Reported','Report submitted by student.','2026-07-28 10:55:00'),
(17,1,'Assignment',NULL,NULL,'Assigned to Engr. Ramon Dela Cruz for assessment.','2026-07-30 11:55:00'),
(17,2,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-07-30 11:55:00'),
(17,2,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-07-31 12:55:00'),
(17,2,'Comment',NULL,NULL,'Temporary warning signs and barriers installed while repairs continue.','2026-07-31 14:55:00'),
(17,2,'Status Change','Action Taken','Closed','Area re-inspected and found safe. Case closed.','2026-08-02 13:55:00'),
(18,5,'Submitted',NULL,'Reported','Report submitted by student.','2026-08-06 15:30:00'),
(18,1,'Assignment',NULL,NULL,'Assigned to System Administrator for assessment.','2026-08-07 18:30:00'),
(18,1,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-08-07 18:30:00'),
(18,1,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-08-09 20:30:00'),
(18,1,'Status Change','Action Taken','Closed','Area re-inspected and found safe. Case closed.','2026-08-12 20:30:00'),
(19,6,'Submitted',NULL,'Reported','Report submitted by student.','2026-08-19 16:10:00'),
(19,1,'Assignment',NULL,NULL,'Assigned to Engr. Ramon Dela Cruz for assessment.','2026-08-23 18:10:00'),
(19,2,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-08-23 18:10:00'),
(19,2,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-08-26 19:10:00'),
(19,2,'Comment',NULL,NULL,'Temporary warning signs and barriers installed while repairs continue.','2026-08-26 21:10:00'),
(20,7,'Submitted',NULL,'Reported','Report submitted by student.','2026-09-02 20:45:00'),
(20,1,'Assignment',NULL,NULL,'Assigned to Engr. Ramon Dela Cruz for assessment.','2026-09-03 23:45:00'),
(20,2,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-09-03 23:45:00'),
(21,3,'Submitted',NULL,'Reported','Report submitted by student.','2026-09-16 00:20:00'),
(21,1,'Assignment',NULL,NULL,'Assigned to System Administrator for assessment.','2026-09-20 03:20:00'),
(21,1,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-09-20 03:20:00'),
(22,4,'Submitted',NULL,'Reported','Report submitted by student.','2026-09-28 13:35:00'),
(22,1,'Assignment',NULL,NULL,'Assigned to Engr. Ramon Dela Cruz for assessment.','2026-10-02 13:35:00'),
(22,2,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-10-02 13:35:00'),
(23,5,'Submitted',NULL,'Reported','Report submitted by student.','2026-10-07 15:00:00'),
(23,1,'Assignment',NULL,NULL,'Assigned to Engr. Ramon Dela Cruz for assessment.','2026-10-11 15:00:00'),
(23,2,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-10-11 15:00:00'),
(24,6,'Submitted',NULL,'Reported','Report submitted by student.','2026-10-14 10:05:00'),
(24,1,'Assignment',NULL,NULL,'Assigned to System Administrator for assessment.','2026-10-15 11:05:00'),
(24,1,'Status Change','Reported','Assessed','Site inspected by Facilities team. Hazard confirmed and prioritised.','2026-10-15 11:05:00'),
(24,1,'Status Change','Assessed','Action Taken','Repair/replacement work carried out by maintenance crew.','2026-10-19 12:05:00'),
(24,1,'Status Change','Action Taken','Closed','Area re-inspected and found safe. Case closed.','2026-10-20 14:05:00'),
(25,7,'Submitted',NULL,'Reported','Report submitted by student.','2026-10-22 15:15:00'),
(26,3,'Submitted',NULL,'Reported','Report submitted by student.','2026-11-04 11:50:00'),
(27,4,'Submitted',NULL,'Reported','Report submitted by student.','2026-11-10 15:25:00'),
(28,5,'Submitted',NULL,'Reported','Report submitted by student.','2026-11-17 09:40:00'),
(29,6,'Submitted',NULL,'Reported','Report submitted by student.','2026-11-20 21:10:00');

INSERT INTO news (title, category, summary, body, status, is_pinned, author_id, created_at, updated_at) VALUES
('Welcome to the Campus Safety Log','Announcement','How to report a hazard and follow it until it is fixed.','Spotted something unsafe on campus? Use Submit Incident Report (or the Quick Report button) and describe what happened, where, and how serious it is. Photos help the safety team respond faster.\n\nEvery report moves through four stages: Reported, Assessed, Action Taken and Closed. You can follow yours under All Incident Reports and Report Updates.','published',1,1,NOW() - INTERVAL 2 DAY,NOW() - INTERVAL 2 DAY),
('Fire exit inspection this week','Safety Alert','Keep every fire exit and stairwell clear of boxes and furniture.','The Office of Campus Safety is inspecting fire exits in all dormitories and academic buildings. Please make sure exits and stairwells are free of boxes, bikes and furniture.\n\nIf you find a blocked exit, report it right away as a High severity hazard.','published',0,1,NOW() - INTERVAL 5 DAY,NOW() - INTERVAL 5 DAY),
('Rainy season reminder: wet floors and ramps','Advisory','Slippery entrances and ramps are the most common hazard in the wet months.','During heavy rain, entrances, ramps and walkways become slippery. Walk carefully, use handrails, and report puddles, leaks or missing wet floor signs.\n\nFacilities will prioritise any report marked Medium or High severity.','published',0,1,NOW() - INTERVAL 9 DAY,NOW() - INTERVAL 9 DAY),
('Evening lighting repairs on the quadrangle','Update','Lamp posts along the central walkway are being repaired.','Facilities Management has started replacing the lamp posts along the Central Quadrangle walkway. Work is done in the afternoon so the path stays usable after 6 PM.\n\nIf you notice another dark spot, report it under Central Quadrangle.','published',0,1,NOW() - INTERVAL 14 DAY,NOW() - INTERVAL 14 DAY),
('Office hours of the Campus Safety Desk','Announcement','Monday to Friday, 8:00 AM to 5:00 PM.','Reports can be submitted at any time, but the safety team reviews them during office hours: Monday to Friday, 8:00 AM to 5:00 PM.\n\nFor emergencies, contact campus security directly instead of using this portal.','published',0,1,NOW() - INTERVAL 20 DAY,NOW() - INTERVAL 20 DAY);
