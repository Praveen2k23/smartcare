CREATE DATABASE IF NOT EXISTS Production_SmartCare
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE Production_SmartCare;


-- ADMINS

CREATE TABLE IF NOT EXISTS admins (
    id            INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    full_name     VARCHAR(120)    NOT NULL,
    email         VARCHAR(180)    NOT NULL UNIQUE,
    password      VARCHAR(255)    NOT NULL,
    created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- TEACHERS

CREATE TABLE IF NOT EXISTS teachers (
    id            INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    full_name     VARCHAR(120)    NOT NULL DEFAULT '',
    email         VARCHAR(180)    NOT NULL UNIQUE,
    password      VARCHAR(255)    NOT NULL,
    created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- STUDENTS

CREATE TABLE IF NOT EXISTS students (
    id                      INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    teacher_id              INT UNSIGNED    NOT NULL,
    first_name              VARCHAR(80)     NOT NULL,
    last_name               VARCHAR(80)     NOT NULL,
    date_of_birth           DATE            NOT NULL,
    gender                  ENUM('male','female','other') NOT NULL,
    photo_path              VARCHAR(255)    DEFAULT NULL,
    condition_adhd          TINYINT(1)      NOT NULL DEFAULT 0,
    condition_autism        TINYINT(1)      NOT NULL DEFAULT 0,
    diagnosis_date          DATE            DEFAULT NULL,
    medications             TEXT            DEFAULT NULL,
    allergies               TEXT            DEFAULT NULL,
    special_needs           TEXT            DEFAULT NULL,
    behavioral_notes        TEXT            DEFAULT NULL,
    goals                   TEXT            DEFAULT NULL,
    guardian_name           VARCHAR(120)    NOT NULL,
    relationship            VARCHAR(60)     NOT NULL,
    guardian_phone          VARCHAR(30)     NOT NULL,
    guardian_email          VARCHAR(180)    NOT NULL,
    address                 TEXT            NOT NULL,
    emergency_contact       VARCHAR(30)     DEFAULT NULL,
    emergency_contact_name  VARCHAR(120)    DEFAULT NULL,
    email_notifications     TINYINT(1)      NOT NULL DEFAULT 1,
    sms_notifications       TINYINT(1)      NOT NULL DEFAULT 0,
    push_notifications      TINYINT(1)      NOT NULL DEFAULT 1,
    created_at              DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at              DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE CASCADE,
    INDEX idx_teacher (teacher_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- 4. DEVICES

CREATE TABLE IF NOT EXISTS devices (
    id               INT UNSIGNED     NOT NULL AUTO_INCREMENT,
    device_id        VARCHAR(20)      NOT NULL UNIQUE,
    student_id       INT UNSIGNED     DEFAULT NULL,
    toy_type         VARCHAR(80)      DEFAULT NULL,
    wifi_ssid        VARCHAR(64)      DEFAULT NULL,
    wifi_password    VARCHAR(128)     DEFAULT NULL,

    status           ENUM(
                         'online',
                         'active',
                         'offline',
                         'inactive',
                         'warning',
                         'low_battery'
                     ) NOT NULL DEFAULT 'inactive',

    -- single source of truth forhas the teacher clicked Connect
  
    is_connected     TINYINT(1)       NOT NULL DEFAULT 0,

    -- Battery 
    battery_pct      TINYINT UNSIGNED NOT NULL DEFAULT 0,
    battery_level    TINYINT UNSIGNED NOT NULL DEFAULT 0,

    signal_strength  ENUM('Excellent','Strong','Good','Medium','Weak','None')
                                      NOT NULL DEFAULT 'None',

    -- Firmware 
    firmware_ver     VARCHAR(20)      DEFAULT NULL,
    firmware_version VARCHAR(20)      DEFAULT NULL,

    -- IP set after successful WiFi connect verification
    ip_address       VARCHAR(45)      DEFAULT NULL,

    -- Timestamps 
    last_ping        DATETIME         DEFAULT NULL,
    last_seen        DATETIME         DEFAULT NULL,

    registered_at    DATETIME         NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE SET NULL,
    INDEX idx_student (student_id),
    INDEX idx_status  (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;



-- SENSOR READINGS

CREATE TABLE IF NOT EXISTS sensor_readings (
    id              BIGINT UNSIGNED     NOT NULL AUTO_INCREMENT,
    device_id       VARCHAR(20)         NOT NULL,
    student_id      INT UNSIGNED        DEFAULT NULL,
    accel_x         FLOAT               NOT NULL DEFAULT 0,
    accel_y         FLOAT               NOT NULL DEFAULT 0,
    accel_z         FLOAT               NOT NULL DEFAULT 0,
    gyro_x          FLOAT               NOT NULL DEFAULT 0,
    gyro_y          FLOAT               NOT NULL DEFAULT 0,
    gyro_z          FLOAT               NOT NULL DEFAULT 0,
    temperature     FLOAT               DEFAULT NULL,
    pressure        FLOAT               DEFAULT NULL,
    behavior        ENUM(
                        'calm',
                        'focused_play',
                        'self_regulation',
                        'agitation',
                        'aggressive',
                        'throwing'         
                    ) NOT NULL DEFAULT 'calm',
    battery_pct     TINYINT UNSIGNED    NOT NULL DEFAULT 0,
    signal_strength ENUM('Excellent','Strong','Good','Medium','Weak','None')
                                        NOT NULL DEFAULT 'None',
    recorded_at     DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    FOREIGN KEY (device_id)  REFERENCES devices(device_id)  ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES students(id)        ON DELETE SET NULL,
    INDEX idx_device        (device_id),
    INDEX idx_student       (student_id),
    INDEX idx_recorded      (recorded_at),
    INDEX idx_behavior      (behavior),
    -- SPEED-FIX: compound index for the latest-behavior JOIN and today's range filter
    INDEX idx_device_ts     (device_id, recorded_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ALERTS

CREATE TABLE IF NOT EXISTS alerts (
    id              INT UNSIGNED        NOT NULL AUTO_INCREMENT,
    device_id       VARCHAR(20)         NOT NULL,
    student_id      INT UNSIGNED        DEFAULT NULL,
    teacher_id      INT UNSIGNED        DEFAULT NULL,
    severity        ENUM('low','medium','high') NOT NULL DEFAULT 'low',
    type            ENUM(
                        'aggressive_behavior',
                        'agitation',
                        'low_battery',
                        'device_offline',
                        'focus_achievement'
                    ) NOT NULL,
    message         VARCHAR(255)        NOT NULL,
    is_read         TINYINT(1)          NOT NULL DEFAULT 0,
    created_at      DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    FOREIGN KEY (device_id)  REFERENCES devices(device_id)  ON DELETE CASCADE,
    FOREIGN KEY (student_id) REFERENCES students(id)        ON DELETE SET NULL,
    FOREIGN KEY (teacher_id) REFERENCES teachers(id)        ON DELETE SET NULL,
    INDEX idx_teacher  (teacher_id),
    INDEX idx_student  (student_id),
    INDEX idx_is_read  (is_read),
    INDEX idx_severity (severity),
    INDEX idx_created  (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- ASSIGNED ACTIVITIES 


CREATE TABLE IF NOT EXISTS assigned_activities (
    id              INT UNSIGNED        NOT NULL AUTO_INCREMENT,
    student_id      INT UNSIGNED        NOT NULL,
    teacher_id      INT UNSIGNED        NOT NULL,
    activity_name   VARCHAR(180)        NOT NULL,
    category        ENUM('adhd','autism','combined') NOT NULL DEFAULT 'combined',
    status          ENUM('assigned','in_progress','completed','removed')
                                        NOT NULL DEFAULT 'assigned',
    assigned_at     DATETIME            NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at    DATETIME            DEFAULT NULL,
    PRIMARY KEY (id),
    FOREIGN KEY (student_id) REFERENCES students(id)  ON DELETE CASCADE,
    FOREIGN KEY (teacher_id) REFERENCES teachers(id)  ON DELETE CASCADE,
    INDEX idx_student    (student_id),
    INDEX idx_teacher    (teacher_id),
    INDEX idx_status     (status),
    INDEX idx_assigned   (assigned_at),
    INDEX idx_cat_status (category, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- run on existing databases to add 'throwing' behavior

ALTER TABLE sensor_readings
    MODIFY COLUMN behavior ENUM(
        'calm',
        'focused_play',
        'self_regulation',
        'agitation',
        'aggressive',
        'throwing'
    ) NOT NULL DEFAULT 'calm';

-- speed fix
ALTER TABLE sensor_readings
    ADD INDEX IF NOT EXISTS idx_device_ts (device_id, recorded_at);


-- account

INSERT IGNORE INTO admins (full_name, email, password)
VALUES (
    'System Admin',
    'admin@smartcare.com',
    '$2y$12$WN0ROawFgN9ZrD4Bi/NRg.ogSz3yBTa5qcBgP4SWlf0ddoLB/zZkO'
);