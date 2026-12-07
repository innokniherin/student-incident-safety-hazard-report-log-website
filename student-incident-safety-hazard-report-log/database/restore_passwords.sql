-- Restores the ORIGINAL demo passwords (same hashes as schema.sql). Safe to re-run; does not delete any data.
--   Admin accounts   -> Admin@123
--   Student accounts -> Student@123
-- phpMyAdmin: select the `incident_log` database -> SQL tab -> paste this -> Go.
USE incident_log;

UPDATE users SET password_hash = '$2y$10$zWmyEnwE5sUvH6sPd9VGOOzWlGVc955W66zDMjgU4oSQPoAQF6cd.', status = 'active'
 WHERE email IN ('admin@university.edu', 'safety@university.edu');

UPDATE users SET password_hash = '$2y$10$CarbCY7OZZ2lk9Wdr1StCep5ZFjmCHEboPpNu2CRVvI7JQSpg/fK6', status = 'active'
 WHERE email IN ('maria.santos@student.university.edu', 'juan.reyes@student.university.edu', 'angela.bautista@student.university.edu',
                 'paolo.garcia@student.university.edu', 'kristine.mendoza@student.university.edu');
