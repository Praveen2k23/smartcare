
ALTER TABLE devices
    ADD COLUMN IF NOT EXISTS is_connected TINYINT(1) NOT NULL DEFAULT 0 AFTER status;


UPDATE devices SET is_connected = 1 WHERE status = 'active';

