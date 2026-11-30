-- Iteration 9: indexes for the usage statistics and the larger dataset (NFR-04).
-- Run this ONCE if you created the database before this file existed (a fresh install from 001 + 002 already has them).
-- In phpMyAdmin: click the `scholarships` database FIRST, then open the SQL tab. Safe to run twice.
SET NAMES utf8mb4;

SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'search_log' AND INDEX_NAME = 'idx_state_time');
SET @sql := IF(@has = 0, 'ALTER TABLE search_log ADD KEY idx_state_time (state_code, searched_at)', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'search_log' AND INDEX_NAME = 'idx_field_time');
SET @sql := IF(@has = 0, 'ALTER TABLE search_log ADD KEY idx_field_time (field_id, searched_at)', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'search_log' AND INDEX_NAME = 'idx_time');
SET @sql := IF(@has = 0, 'ALTER TABLE search_log ADD KEY idx_time (searched_at)', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'saved_scholarships' AND INDEX_NAME = 'idx_sch_status');
SET @sql := IF(@has = 0, 'ALTER TABLE saved_scholarships ADD KEY idx_sch_status (scholarship_id, app_status)', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'saved_scholarships' AND INDEX_NAME = 'idx_saved_at');
SET @sql := IF(@has = 0, 'ALTER TABLE saved_scholarships ADD KEY idx_saved_at (saved_at)', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
