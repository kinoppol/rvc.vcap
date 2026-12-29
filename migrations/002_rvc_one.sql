-- เชื่อมบัญชีกับ RVC-ONE (SSO + User-sync) เขียนให้รันซ้ำได้

ALTER TABLE users MODIFY role ENUM('student','company','committee','admin','staff') NOT NULL;

-- oa_prev_status = สถานะก่อนถูกระงับโดย RVC-ONE (NULL = ไม่ได้ถูกระงับโดยการซิงค์)
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS oa_user_id INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS oa_prev_status VARCHAR(10) NULL,
  ADD COLUMN IF NOT EXISTS oa_synced_at DATETIME NULL;

ALTER TABLE users ADD UNIQUE INDEX IF NOT EXISTS uq_users_oa_user_id (oa_user_id);
