-- ลิงก์ไฟล์ (เช่น Google Drive) และลิงก์วิดีโอ (เช่น YouTube) ของผลงาน
ALTER TABLE works
  ADD COLUMN IF NOT EXISTS file_link VARCHAR(500) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS video_link VARCHAR(500) NOT NULL DEFAULT '';
