-- Run once on an EXISTING database (e.g. RDS already loaded with the original
-- schema.sql) to add the group's enhancements without losing data:
--   mysql -h <rds-endpoint> -u admin -p attendance_db < migrations/001_enhancements.sql
ALTER TABLE attendance
  ADD COLUMN marked_by INT NULL AFTER checked_in_at,
  ADD CONSTRAINT fk_attendance_marked_by FOREIGN KEY (marked_by) REFERENCES users(id) ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS absence_requests (
  id INT AUTO_INCREMENT PRIMARY KEY,
  session_id INT NOT NULL,
  user_id INT NOT NULL,
  reason_type VARCHAR(30) NOT NULL,
  details VARCHAR(500) NOT NULL,
  status ENUM('Pending', 'Approved', 'Rejected') NOT NULL DEFAULT 'Pending',
  lecturer_note VARCHAR(255) NULL,
  reviewed_by INT NULL,
  reviewed_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_request (session_id, user_id),
  INDEX idx_status (status),
  FOREIGN KEY (session_id) REFERENCES class_sessions(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
);
