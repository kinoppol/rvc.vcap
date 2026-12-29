-- เติมระดับให้นักศึกษาที่ซิงค์จาก RVC-ONE จากหลักที่ 3 ของรหัส 11 หลัก (2 = ปวช., 3 = ปวส.) เฉพาะที่ยังว่าง
UPDATE profiles p JOIN users u ON u.id=p.user_id
  SET p.level=IF(SUBSTRING(p.student_code,3,1)='2','ปวช.','ปวส.'), p.updated_at=p.updated_at
  WHERE u.oa_user_id IS NOT NULL AND p.level='' AND p.student_code REGEXP '^[0-9]{2}[23][0-9]{8}$';
