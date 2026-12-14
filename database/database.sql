DROP DATABASE IF EXISTS barangay_incident_db;
CREATE DATABASE barangay_incident_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE barangay_incident_db;

-- ============================================================================
-- 1. LOOKUP TABLES (6)
-- ============================================================================

CREATE TABLE SERVICE (
    Service_ID   INT AUTO_INCREMENT PRIMARY KEY,
    Service_Name VARCHAR(60)  NOT NULL UNIQUE,
    Description  VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE INCIDENT_TYPE (
    Type_ID     INT AUTO_INCREMENT PRIMARY KEY,
    Type_Name   VARCHAR(50)  NOT NULL UNIQUE,
    Service_ID  INT          NOT NULL,
    Description VARCHAR(255) NOT NULL,
    Is_Urgent   BOOLEAN      NOT NULL DEFAULT 0,
    CONSTRAINT fk_type_service FOREIGN KEY (Service_ID) REFERENCES SERVICE(Service_ID)
) ENGINE=InnoDB;

CREATE TABLE INCIDENT_STATUS (
    Status_ID   INT AUTO_INCREMENT PRIMARY KEY,
    Status_Name VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE PUROK (
    Purok_ID   INT AUTO_INCREMENT PRIMARY KEY,
    Purok_Name VARCHAR(50) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE ROLE (
    Role_ID   INT AUTO_INCREMENT PRIMARY KEY,
    Role_Name VARCHAR(30) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE PERMISSION (
    Permission_ID   INT AUTO_INCREMENT PRIMARY KEY,
    Permission_Code VARCHAR(30)  NOT NULL UNIQUE,
    Permission_Name VARCHAR(60)  NOT NULL,
    Description     VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

-- ============================================================================
-- 2. PEOPLE & ACCESS CONTROL TABLES (5)
-- ============================================================================

CREATE TABLE RESIDENT (
    Resident_ID INT AUTO_INCREMENT PRIMARY KEY,
    First_Name  VARCHAR(50) NOT NULL,
    Middle_Name VARCHAR(50) NULL,
    Last_Name   VARCHAR(50) NOT NULL,
    Suffix      VARCHAR(10) NOT NULL DEFAULT '',
    Contact     VARCHAR(20) NOT NULL,
    Purok_ID    INT         NULL,
    CONSTRAINT uq_resident_identity UNIQUE (First_Name, Last_Name, Suffix, Contact),
    CONSTRAINT fk_resident_purok FOREIGN KEY (Purok_ID) REFERENCES PUROK(Purok_ID) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE STAFF_USER (
    User_ID       INT AUTO_INCREMENT PRIMARY KEY,
    First_Name    VARCHAR(50)  NOT NULL,
    Last_Name     VARCHAR(50)  NOT NULL,
    Username      VARCHAR(30)  NOT NULL UNIQUE,
    Password_Hash VARCHAR(255) NOT NULL,
    Role_ID       INT          NOT NULL,
    Is_Active     BOOLEAN      NOT NULL DEFAULT 1,
    CONSTRAINT fk_staff_role FOREIGN KEY (Role_ID) REFERENCES ROLE(Role_ID)
) ENGINE=InnoDB;

CREATE TABLE STAFF_SERVICE (
    User_ID    INT NOT NULL,
    Service_ID INT NOT NULL,
    PRIMARY KEY (User_ID, Service_ID),
    CONSTRAINT fk_ss_user    FOREIGN KEY (User_ID)    REFERENCES STAFF_USER(User_ID) ON DELETE CASCADE,
    CONSTRAINT fk_ss_service FOREIGN KEY (Service_ID) REFERENCES SERVICE(Service_ID) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE ROLE_PERMISSION (
    Role_ID       INT NOT NULL,
    Permission_ID INT NOT NULL,
    PRIMARY KEY (Role_ID, Permission_ID),
    CONSTRAINT fk_rp_role FOREIGN KEY (Role_ID)       REFERENCES ROLE(Role_ID)             ON DELETE CASCADE,
    CONSTRAINT fk_rp_perm FOREIGN KEY (Permission_ID) REFERENCES PERMISSION(Permission_ID) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE STAFF_PERMISSION (
    User_ID       INT      NOT NULL,
    Permission_ID INT      NOT NULL,
    Is_Allowed    BOOLEAN  NOT NULL,
    Granted_By    INT      NULL,
    Granted_At    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (User_ID, Permission_ID),
    CONSTRAINT fk_sp_user    FOREIGN KEY (User_ID)       REFERENCES STAFF_USER(User_ID)    ON DELETE CASCADE,
    CONSTRAINT fk_sp_perm    FOREIGN KEY (Permission_ID) REFERENCES PERMISSION(Permission_ID) ON DELETE CASCADE,
    CONSTRAINT fk_sp_granter FOREIGN KEY (Granted_By)    REFERENCES STAFF_USER(User_ID)    ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================================
-- 3. INCIDENT, HISTORY & AUDIT TABLES (5)
-- ============================================================================

CREATE TABLE INCIDENT (
    Incident_ID   INT AUTO_INCREMENT PRIMARY KEY,
    Incident_Ref  VARCHAR(10)  NOT NULL UNIQUE,
    Incident_Date DATE         NOT NULL,
    Incident_Time TIME         NULL,
    Purok_ID      INT          NOT NULL,
    Landmark      VARCHAR(100) NULL,
    Description   VARCHAR(500) NULL,
    Other_Specify VARCHAR(100) NULL,
    Reported_At   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Type_ID       INT          NOT NULL,
    Resident_ID   INT          NOT NULL,
    CONSTRAINT fk_inc_purok    FOREIGN KEY (Purok_ID)    REFERENCES PUROK(Purok_ID),
    CONSTRAINT fk_inc_type     FOREIGN KEY (Type_ID)     REFERENCES INCIDENT_TYPE(Type_ID),
    CONSTRAINT fk_inc_resident FOREIGN KEY (Resident_ID) REFERENCES RESIDENT(Resident_ID)
) ENGINE=InnoDB;

CREATE TABLE INCIDENT_ASSIGNMENT (
    Assignment_ID INT AUTO_INCREMENT PRIMARY KEY,
    Incident_ID   INT      NOT NULL,
    User_ID       INT      NOT NULL,
    Assigned_By   INT      NULL,
    Assigned_At   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Unassigned_At DATETIME NULL,
    CONSTRAINT fk_ia_incident FOREIGN KEY (Incident_ID) REFERENCES INCIDENT(Incident_ID) ON DELETE CASCADE,
    CONSTRAINT fk_ia_user     FOREIGN KEY (User_ID)     REFERENCES STAFF_USER(User_ID),
    CONSTRAINT fk_ia_assigner FOREIGN KEY (Assigned_By) REFERENCES STAFF_USER(User_ID)   ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE INCIDENT_STATUS_HISTORY (
    History_ID  INT AUTO_INCREMENT PRIMARY KEY,
    Incident_ID INT          NOT NULL,
    Status_ID   INT          NOT NULL,
    Changed_By  INT          NULL,
    Changed_At  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Remarks     VARCHAR(255) NULL,
    CONSTRAINT fk_ish_incident FOREIGN KEY (Incident_ID) REFERENCES INCIDENT(Incident_ID)     ON DELETE CASCADE,
    CONSTRAINT fk_ish_status   FOREIGN KEY (Status_ID)   REFERENCES INCIDENT_STATUS(Status_ID),
    CONSTRAINT fk_ish_user     FOREIGN KEY (Changed_By)  REFERENCES STAFF_USER(User_ID)       ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE INCIDENT_FOLLOWUP (
    Followup_ID   INT AUTO_INCREMENT PRIMARY KEY,
    Incident_ID   INT          NOT NULL,
    User_ID       INT          NOT NULL,
    Followup_At   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    Followup_Note VARCHAR(255) NOT NULL,
    CONSTRAINT fk_if_incident FOREIGN KEY (Incident_ID) REFERENCES INCIDENT(Incident_ID) ON DELETE CASCADE,
    CONSTRAINT fk_if_user     FOREIGN KEY (User_ID)     REFERENCES STAFF_USER(User_ID)
) ENGINE=InnoDB;

CREATE TABLE ACTIVITY_LOG (
    Log_ID      INT AUTO_INCREMENT PRIMARY KEY,
    User_ID     INT          NULL,
    Incident_ID INT          NULL,
    Action      VARCHAR(40)  NOT NULL,
    Details     VARCHAR(255) NULL,
    IP_Address  VARCHAR(45)  NULL,
    Logged_At   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_log_user     FOREIGN KEY (User_ID)     REFERENCES STAFF_USER(User_ID)  ON DELETE SET NULL,
    CONSTRAINT fk_log_incident FOREIGN KEY (Incident_ID) REFERENCES INCIDENT(Incident_ID) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================================
-- 4. SEED DATA
-- ============================================================================

INSERT INTO SERVICE (Service_Name, Description) VALUES
('Peace and Order',           'Noise, disputes, threats, theft and other peace-keeping concerns.'),
('Fire and Rescue',           'Fires, rescue work and life-threatening emergencies.'),
('Health and Sanitation',     'Medical emergencies, garbage, sanitation and disease concerns.'),
('Disaster Response',         'Floods, landslides, fallen trees and storm damage.'),
('Traffic and Road Safety',   'Road accidents, obstructions and traffic concerns.'),
('General Barangay Services', 'Property damage, animals, and anything that does not fit elsewhere.');

INSERT INTO INCIDENT_TYPE (Type_Name, Service_ID, Description, Is_Urgent) VALUES
('Noise',                          1, 'Loud music, karaoke, construction or other disturbing noise.', 0),
('Property damage',                6, 'Vandalism or damage to fences, walls, vehicles or belongings.', 0),
('Traffic',                        5, 'Road obstruction, illegal parking or reckless driving.', 0),
('Dispute',                        1, 'Quarrels or neighbor and boundary disputes that need mediation.', 0),
('Other',                          6, 'Something not listed. You will be asked to describe it so we can route it correctly.', 0),
('Theft / Robbery',                1, 'Stolen or snatched belongings, break-ins.', 1),
('Threat / Physical harm',         1, 'Threats, fighting, assault or domestic violence.', 1),
('Fire',                           2, 'House, grass or vehicle fire, or heavy smoke.', 1),
('Medical emergency',              3, 'A person is injured, very sick or unconscious.', 1),
('Road accident',                  5, 'A collision or crash, with or without injuries.', 1),
('Flood / landslide / fallen tree',4, 'Natural hazards blocking roads or endangering homes.', 1),
('Garbage / sanitation',           3, 'Uncollected garbage, clogged canals, foul odor or stagnant water.', 0),
('Stray / dangerous animals',      6, 'Aggressive dogs, loose livestock or animal bites.', 0);

INSERT INTO INCIDENT_STATUS (Status_Name) VALUES
('Open'), ('Under Investigation'), ('Referred'), ('Closed');

INSERT INTO PUROK (Purok_Name) VALUES
('Purok 1'), ('Purok 2'), ('Purok 3'), ('Purok 4'), ('Purok 5'), ('Purok 6'), ('Purok 7');

INSERT INTO ROLE (Role_Name) VALUES ('Admin'), ('Officer');

INSERT INTO PERMISSION (Permission_Code, Permission_Name, Description) VALUES
('VIEW_ASSIGNED', 'View assigned cases',           'See the incidents assigned to you, including complainant details.'),
('UPDATE_STATUS', 'Update case status',            'Change the status (Open, Under Investigation, Referred, Closed) of your assigned incidents.'),
('ADD_FOLLOWUP',  'Add follow-up notes',           'Record dated follow-up notes (site visits, calls, mediation) on your assigned incidents.'),
('VIEW_ALL',      'View all incidents (read-only)','Monitor every incident in the barangay without being able to change it. Meant for public officials who oversee cases.');

-- Default role permissions: Admin gets VIEW_ALL; Officer gets VIEW_ASSIGNED, UPDATE_STATUS, ADD_FOLLOWUP
INSERT INTO ROLE_PERMISSION (Role_ID, Permission_ID) VALUES
(1, 4),
(2, 1), (2, 2), (2, 3);

-- Default demo accounts (all seeded with password: Admin@123 — change after first login)
INSERT INTO STAFF_USER (First_Name, Last_Name, Username, Password_Hash, Role_ID, Is_Active) VALUES
('System', 'Administrator', 'admin',     '$2y$12$twtHwqmDDVwO0/KHc.Ah8uflYwJVimwFwbkMURiTS4GD.i2X24C3.', 1, 1),
('Leo',    'Ramos',         'leo.ramos', '$2y$12$twtHwqmDDVwO0/KHc.Ah8uflYwJVimwFwbkMURiTS4GD.i2X24C3.', 2, 1),
('Mia',    'Tan',           'mia.tan',   '$2y$12$twtHwqmDDVwO0/KHc.Ah8uflYwJVimwFwbkMURiTS4GD.i2X24C3.', 2, 1);

INSERT INTO STAFF_SERVICE (User_ID, Service_ID) VALUES
(2, 1), (2, 5),
(3, 1), (3, 6);

INSERT INTO RESIDENT (First_Name, Middle_Name, Last_Name, Suffix, Contact, Purok_ID) VALUES
('Ana',  NULL, 'Cruz',  '', '09170000011', 1),
('Nilo', NULL, 'Reyes', '', '09170000012', 3),
('Eva',  NULL, 'Lim',   '', '09170000013', 5),
('Ben',  NULL, 'Go',    '', '09170000014', 2);

INSERT INTO INCIDENT (Incident_Ref, Incident_Date, Incident_Time, Purok_ID, Landmark, Description, Type_ID, Resident_ID) VALUES
('INC-001', '2026-02-03', '21:30:00', 1, 'Near basketball court', 'Loud karaoke past 10 PM.', 1, 1),
('INC-002', '2026-02-05', '14:00:00', 3, 'Corner store',          'Neighbor fence was damaged.', 2, 2),
('INC-003', '2026-02-08', '07:45:00', 1, 'Main highway junction', 'Tricycles blocking the road.', 3, 1),
('INC-004', '2026-02-10', '18:00:00', 5, 'Behind elementary school','Boundary quarrel between neighbors.', 4, 3),
('INC-005', '2026-02-11', '23:15:00', 2, 'Near waiting shed',     'Noise from a drinking session.', 1, 4),
('INC-006', '2026-02-12', '16:20:00', 3, 'Beside public well',    'Argument over a shared well.', 4, 2);

INSERT INTO INCIDENT_ASSIGNMENT (Incident_ID, User_ID, Assigned_By, Assigned_At) VALUES
(1, 2, 1, '2026-02-03 22:00:00'),
(2, 3, 1, '2026-02-05 14:30:00'),
(3, 2, 1, '2026-02-08 08:15:00'),
(4, 3, 1, '2026-02-10 18:30:00'),
(5, 2, 1, '2026-02-11 23:40:00'),
(6, 3, 1, '2026-02-12 16:45:00');

INSERT INTO INCIDENT_STATUS_HISTORY (Incident_ID, Status_ID, Changed_By, Changed_At, Remarks) VALUES
(1, 1, NULL, '2026-02-03 21:40:00', 'Initial public report'),
(2, 1, NULL, '2026-02-05 14:10:00', 'Initial public report'),
(2, 2, 3,    '2026-02-06 09:00:00', 'Started inspection'),
(3, 1, NULL, '2026-02-08 08:00:00', 'Initial public report'),
(3, 3, 2,    '2026-02-10 10:00:00', 'Endorsed to traffic unit'),
(4, 1, NULL, '2026-02-10 18:10:00', 'Initial public report'),
(4, 4, 3,    '2026-02-11 15:00:00', 'Mediation completed and settled'),
(5, 1, NULL, '2026-02-11 23:25:00', 'Initial public report'),
(6, 1, NULL, '2026-02-12 16:30:00', 'Initial public report'),
(6, 2, 3,    '2026-02-13 09:30:00', 'Conducted initial visit');

INSERT INTO INCIDENT_FOLLOWUP (Incident_ID, User_ID, Followup_At, Followup_Note) VALUES
(1, 2, '2026-02-04 10:00:00', 'Visited site'),
(1, 2, '2026-02-06 14:00:00', 'Called parties'),
(2, 3, '2026-02-06 11:30:00', 'Photos collected'),
(3, 2, '2026-02-09 09:00:00', 'Interviewed witnesses'),
(3, 2, '2026-02-10 10:00:00', 'Endorsed to traffic unit'),
(4, 3, '2026-02-11 15:00:00', 'Mediation completed'),
(6, 3, '2026-02-13 09:30:00', 'Initial visit');

-- ============================================================================
-- 5. STORED FUNCTIONS (3)
-- ============================================================================

DELIMITER $$

-- Function 1: Deterministic urgency label for SELECT queries / Views
CREATE FUNCTION fn_urgency_label(p_is_urgent TINYINT(1))
RETURNS VARCHAR(20)
DETERMINISTIC
NO SQL
BEGIN
    IF p_is_urgent = 1 THEN
        RETURN 'Urgent';
    ELSE
        RETURN 'Standard';
    END IF;
END$$

-- Function 2: Count logged follow-up notes for an incident
CREATE FUNCTION fn_followup_count(p_incident_id INT)
RETURNS INT
READS SQL DATA
BEGIN
    DECLARE v_count INT DEFAULT 0;
    SELECT COUNT(*) INTO v_count
    FROM INCIDENT_FOLLOWUP
    WHERE Incident_ID = p_incident_id;
    RETURN v_count;
END$$

-- Function 3: Resolve effective RBAC permission (STAFF_PERMISSION override -> ROLE_PERMISSION default)
CREATE FUNCTION fn_staff_has_permission(p_user_id INT, p_perm_code VARCHAR(30))
RETURNS TINYINT(1)
READS SQL DATA
BEGIN
    DECLARE v_is_active TINYINT(1) DEFAULT 0;
    DECLARE v_role_id   INT        DEFAULT NULL;
    DECLARE v_override  TINYINT(1) DEFAULT NULL;
    DECLARE v_role_has  TINYINT(1) DEFAULT 0;

    SELECT Is_Active, Role_ID
    INTO v_is_active, v_role_id
    FROM STAFF_USER
    WHERE User_ID = p_user_id
    LIMIT 1;

    IF v_role_id IS NULL OR v_is_active = 0 THEN
        RETURN 0;
    END IF;

    SELECT sp.Is_Allowed
    INTO v_override
    FROM STAFF_PERMISSION sp
    JOIN PERMISSION p ON sp.Permission_ID = p.Permission_ID
    WHERE sp.User_ID = p_user_id
      AND p.Permission_Code = p_perm_code
    LIMIT 1;

    IF v_override IS NOT NULL THEN
        RETURN v_override;
    END IF;

    SELECT COUNT(*) > 0
    INTO v_role_has
    FROM ROLE_PERMISSION rp
    JOIN PERMISSION p ON rp.Permission_ID = p.Permission_ID
    WHERE rp.Role_ID = v_role_id
      AND p.Permission_Code = p_perm_code;

    RETURN IFNULL(v_role_has, 0);
END$$

DELIMITER ;

-- ============================================================================
-- 6. VIEWS (3)
-- ============================================================================

-- View 1: Current incident state (active officer, latest status, urgency label, follow-up count)
CREATE VIEW vw_incident_current AS
SELECT
    i.Incident_ID,
    i.Incident_Ref,
    i.Incident_Date,
    i.Incident_Time,
    i.Purok_ID,
    pk.Purok_Name,
    i.Landmark,
    i.Description,
    i.Other_Specify,
    i.Reported_At,
    i.Type_ID,
    t.Type_Name,
    t.Is_Urgent,
    fn_urgency_label(t.Is_Urgent) AS Urgency_Label,
    sv.Service_ID,
    sv.Service_Name,
    i.Resident_ID,
    TRIM(CONCAT_WS(' ', r.First_Name, NULLIF(r.Middle_Name, ''), r.Last_Name, NULLIF(r.Suffix, ''))) AS Resident_Name,
    r.Contact,
    ia.User_ID AS Assigned_User_ID,
    CASE WHEN u.User_ID IS NOT NULL THEN CONCAT(u.First_Name, ' ', u.Last_Name) ELSE NULL END AS Officer_Name,
    sh.Status_ID,
    s.Status_Name,
    fn_followup_count(i.Incident_ID) AS Followup_Count,
    (SELECT MAX(f.Followup_At) FROM INCIDENT_FOLLOWUP f WHERE f.Incident_ID = i.Incident_ID) AS Last_Followup_At
FROM INCIDENT i
JOIN PUROK pk           ON i.Purok_ID = pk.Purok_ID
JOIN INCIDENT_TYPE t    ON i.Type_ID = t.Type_ID
JOIN SERVICE sv         ON t.Service_ID = sv.Service_ID
JOIN RESIDENT r         ON i.Resident_ID = r.Resident_ID
LEFT JOIN INCIDENT_ASSIGNMENT ia
    ON ia.Assignment_ID = (
        SELECT MAX(ia2.Assignment_ID)
        FROM INCIDENT_ASSIGNMENT ia2
        WHERE ia2.Incident_ID = i.Incident_ID
          AND ia2.Unassigned_At IS NULL
    )
LEFT JOIN STAFF_USER u  ON ia.User_ID = u.User_ID
LEFT JOIN INCIDENT_STATUS_HISTORY sh
    ON sh.History_ID = (
        SELECT MAX(sh2.History_ID)
        FROM INCIDENT_STATUS_HISTORY sh2
        WHERE sh2.Incident_ID = i.Incident_ID
    )
LEFT JOIN INCIDENT_STATUS s ON sh.Status_ID = s.Status_ID;

-- View 2: Aggregate incident counts per barangay service
CREATE VIEW vw_service_summary AS
SELECT
    sv.Service_ID,
    sv.Service_Name,
    COUNT(v.Incident_ID) AS Total_Incidents,
    SUM(CASE WHEN v.Incident_ID IS NOT NULL AND v.Assigned_User_ID IS NULL THEN 1 ELSE 0 END) AS Unassigned_Count,
    SUM(CASE WHEN v.Incident_ID IS NOT NULL AND v.Status_Name <> 'Closed'  THEN 1 ELSE 0 END) AS Pending_Count,
    SUM(CASE WHEN v.Status_Name = 'Closed' THEN 1 ELSE 0 END) AS Closed_Count,
    SUM(CASE WHEN v.Is_Urgent = 1 THEN 1 ELSE 0 END) AS Urgent_Count
FROM SERVICE sv
LEFT JOIN vw_incident_current v ON v.Service_ID = sv.Service_ID
GROUP BY sv.Service_ID, sv.Service_Name;

-- View 3: Activity log joined with staff account, role, and incident reference
CREATE VIEW vw_activity_log_details AS
SELECT
    l.Log_ID,
    l.User_ID,
    u.Username,
    r.Role_Name,
    l.Incident_ID,
    i.Incident_Ref,
    l.Action,
    l.Details,
    l.IP_Address,
    l.Logged_At
FROM ACTIVITY_LOG l
LEFT JOIN STAFF_USER u ON l.User_ID = u.User_ID
LEFT JOIN ROLE r       ON u.Role_ID = r.Role_ID
LEFT JOIN INCIDENT i   ON l.Incident_ID = i.Incident_ID;

-- ============================================================================
-- 7. STORED PROCEDURES (4)
-- ============================================================================

DELIMITER $$

-- Procedure 1: Atomic public report submission (RESIDENT + INCIDENT + initial Open status)
CREATE PROCEDURE sp_submit_incident(
    IN  p_first_name    VARCHAR(50),
    IN  p_middle_name   VARCHAR(50),
    IN  p_last_name     VARCHAR(50),
    IN  p_suffix        VARCHAR(10),
    IN  p_contact       VARCHAR(20),
    IN  p_res_purok_id  INT,
    IN  p_inc_purok_id  INT,
    IN  p_landmark      VARCHAR(100),
    IN  p_inc_date      DATE,
    IN  p_inc_time      TIME,
    IN  p_type_id       INT,
    IN  p_other_specify VARCHAR(100),
    IN  p_description   VARCHAR(500),
    OUT p_incident_id   INT,
    OUT p_incident_ref  VARCHAR(10)
)
BEGIN
    DECLARE v_resident_id INT DEFAULT NULL;
    DECLARE v_open_status INT DEFAULT NULL;
    DECLARE v_next_num    INT DEFAULT 1;
    DECLARE v_suffix      VARCHAR(10);
    DECLARE v_middle      VARCHAR(50);

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    SET v_suffix = TRIM(IFNULL(p_suffix, ''));
    SET v_middle = NULLIF(TRIM(IFNULL(p_middle_name, '')), '');

    START TRANSACTION;

    SELECT Resident_ID INTO v_resident_id
    FROM RESIDENT
    WHERE First_Name = TRIM(p_first_name)
      AND Last_Name  = TRIM(p_last_name)
      AND Suffix     = v_suffix
      AND Contact    = TRIM(p_contact)
    LIMIT 1;

    IF v_resident_id IS NULL THEN
        INSERT INTO RESIDENT (First_Name, Middle_Name, Last_Name, Suffix, Contact, Purok_ID)
        VALUES (TRIM(p_first_name), v_middle, TRIM(p_last_name), v_suffix, TRIM(p_contact), p_res_purok_id);
        SET v_resident_id = LAST_INSERT_ID();
    ELSEIF p_res_purok_id IS NOT NULL THEN
        UPDATE RESIDENT SET Purok_ID = COALESCE(Purok_ID, p_res_purok_id)
        WHERE Resident_ID = v_resident_id;
    END IF;

    SELECT COALESCE(MAX(CAST(SUBSTRING(Incident_Ref, 5) AS UNSIGNED)), 0) + 1
    INTO v_next_num
    FROM INCIDENT
    FOR UPDATE;

    SET p_incident_ref = CONCAT('INC-', LPAD(v_next_num, 3, '0'));

    INSERT INTO INCIDENT (
        Incident_Ref, Incident_Date, Incident_Time, Purok_ID, Landmark,
        Description, Other_Specify, Type_ID, Resident_ID
    ) VALUES (
        p_incident_ref, p_inc_date, p_inc_time, p_inc_purok_id,
        NULLIF(TRIM(IFNULL(p_landmark, '')), ''),
        TRIM(p_description),
        NULLIF(TRIM(IFNULL(p_other_specify, '')), ''),
        p_type_id, v_resident_id
    );

    SET p_incident_id = LAST_INSERT_ID();

    SELECT Status_ID INTO v_open_status
    FROM INCIDENT_STATUS
    WHERE Status_Name = 'Open'
    LIMIT 1;

    INSERT INTO INCIDENT_STATUS_HISTORY (Incident_ID, Status_ID, Changed_By, Remarks)
    VALUES (p_incident_id, v_open_status, NULL, 'Initial public report');

    COMMIT;
END$$

-- Procedure 2: Atomic officer assignment / reassignment (closes prior active assignment first)
CREATE PROCEDURE sp_assign_officer(
    IN p_incident_id INT,
    IN p_new_user_id INT,
    IN p_assigned_by INT,
    IN p_ack         TINYINT(1)
)
BEGIN
    DECLARE v_exists      INT         DEFAULT 0;
    DECLARE v_cur_user_id INT         DEFAULT NULL;
    DECLARE v_cur_status  VARCHAR(50) DEFAULT NULL;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    SELECT COUNT(*) INTO v_exists FROM INCIDENT WHERE Incident_ID = p_incident_id;
    IF v_exists = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Incident not found.';
    END IF;

    SELECT Assigned_User_ID, Status_Name
    INTO v_cur_user_id, v_cur_status
    FROM vw_incident_current
    WHERE Incident_ID = p_incident_id;

    IF v_cur_user_id <=> p_new_user_id THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Nothing changed.';
    END IF;

    IF v_cur_user_id IS NOT NULL AND v_cur_status <> 'Closed' AND IFNULL(p_ack, 0) <> 1 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Please acknowledge the on-duty officer warning before reassigning an unresolved case.';
    END IF;

    START TRANSACTION;

    UPDATE INCIDENT_ASSIGNMENT
    SET Unassigned_At = NOW()
    WHERE Incident_ID = p_incident_id
      AND Unassigned_At IS NULL;

    IF p_new_user_id IS NOT NULL THEN
        INSERT INTO INCIDENT_ASSIGNMENT (Incident_ID, User_ID, Assigned_By)
        VALUES (p_incident_id, p_new_user_id, p_assigned_by);
    END IF;

    COMMIT;
END$$

-- Procedure 3: Officer case status transition (validates assignment, RBAC function, and inserts history)
CREATE PROCEDURE sp_update_incident_status(
    IN p_incident_id INT,
    IN p_status_id   INT,
    IN p_user_id     INT,
    IN p_remarks     VARCHAR(255)
)
BEGIN
    DECLARE v_assigned   INT DEFAULT 0;
    DECLARE v_valid_st   INT DEFAULT 0;
    DECLARE v_cur_status INT DEFAULT NULL;

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        RESIGNAL;
    END;

    IF fn_staff_has_permission(p_user_id, 'UPDATE_STATUS') = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'You do not have access to change case status.';
    END IF;

    SELECT COUNT(*) INTO v_assigned
    FROM INCIDENT_ASSIGNMENT
    WHERE Incident_ID = p_incident_id
      AND User_ID = p_user_id
      AND Unassigned_At IS NULL;

    IF v_assigned = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'That incident is not assigned to you.';
    END IF;

    SELECT COUNT(*) INTO v_valid_st FROM INCIDENT_STATUS WHERE Status_ID = p_status_id;
    IF v_valid_st = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Invalid status selected.';
    END IF;

    SELECT Status_ID INTO v_cur_status
    FROM INCIDENT_STATUS_HISTORY
    WHERE Incident_ID = p_incident_id
    ORDER BY History_ID DESC
    LIMIT 1;

    IF v_cur_status = p_status_id THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Case is already in that status.';
    END IF;

    START TRANSACTION;

    INSERT INTO INCIDENT_STATUS_HISTORY (Incident_ID, Status_ID, Changed_By, Remarks)
    VALUES (p_incident_id, p_status_id, p_user_id, NULLIF(TRIM(IFNULL(p_remarks, '')), ''));

    COMMIT;
END$$

-- Procedure 4: Search & filter incidents by tab view and optional keyword
CREATE PROCEDURE sp_search_incidents(
    IN p_view    VARCHAR(20),
    IN p_keyword VARCHAR(100)
)
BEGIN
    DECLARE v_kw VARCHAR(100);
    SET v_kw = TRIM(IFNULL(p_keyword, ''));

    SELECT *
    FROM vw_incident_current
    WHERE (
            p_view = 'all'
         OR (p_view = 'unassigned' AND Assigned_User_ID IS NULL)
         OR (p_view = 'pending'    AND Status_Name <> 'Closed')
         OR (p_view = 'closed'     AND Status_Name = 'Closed')
          )
      AND (
            v_kw = ''
         OR Incident_Ref  LIKE CONCAT('%', v_kw, '%')
         OR Type_Name     LIKE CONCAT('%', v_kw, '%')
         OR Service_Name  LIKE CONCAT('%', v_kw, '%')
         OR Purok_Name    LIKE CONCAT('%', v_kw, '%')
         OR IFNULL(Landmark, '')     LIKE CONCAT('%', v_kw, '%')
         OR Resident_Name LIKE CONCAT('%', v_kw, '%')
         OR IFNULL(Officer_Name, '') LIKE CONCAT('%', v_kw, '%')
         OR IFNULL(Description, '')  LIKE CONCAT('%', v_kw, '%')
          )
    ORDER BY (Assigned_User_ID IS NULL) DESC, Incident_Date DESC, Incident_ID DESC;
END$$

DELIMITER ;

-- ============================================================================
-- 8. TRIGGERS (4)
-- ============================================================================

DELIMITER $$

-- Trigger 1: Block future incident dates/times and missing "Other" specifications
CREATE TRIGGER trg_incident_before_insert
BEFORE INSERT ON INCIDENT
FOR EACH ROW
BEGIN
    DECLARE v_type_name VARCHAR(50);

    IF NEW.Incident_Date > CURDATE()
       OR (NEW.Incident_Date = CURDATE() AND NEW.Incident_Time IS NOT NULL AND NEW.Incident_Time > CURTIME()) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Incident date and time cannot be in the future.';
    END IF;

    SELECT Type_Name INTO v_type_name
    FROM INCIDENT_TYPE
    WHERE Type_ID = NEW.Type_ID;

    IF v_type_name = 'Other' AND (NEW.Other_Specify IS NULL OR CHAR_LENGTH(TRIM(NEW.Other_Specify)) < 3) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Please specify the incident type when "Other" is selected.';
    END IF;
END$$

-- Trigger 2: Prevent assigning incidents to Admins or deactivated staff accounts
CREATE TRIGGER trg_assignment_before_insert
BEFORE INSERT ON INCIDENT_ASSIGNMENT
FOR EACH ROW
BEGIN
    DECLARE v_role_name VARCHAR(30) DEFAULT NULL;
    DECLARE v_is_active TINYINT(1)  DEFAULT 0;

    SELECT r.Role_Name, u.Is_Active
    INTO v_role_name, v_is_active
    FROM STAFF_USER u
    JOIN ROLE r ON u.Role_ID = r.Role_ID
    WHERE u.User_ID = NEW.User_ID;

    IF v_role_name IS NULL OR v_is_active = 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Cannot assign an inactive or nonexistent staff account.';
    END IF;

    IF v_role_name <> 'Officer' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Only staff with the Officer role can be assigned to handle incidents.';
    END IF;
END$$

-- Trigger 3: Prevent adding follow-up notes to Closed incidents
CREATE TRIGGER trg_followup_before_insert
BEFORE INSERT ON INCIDENT_FOLLOWUP
FOR EACH ROW
BEGIN
    DECLARE v_latest_status VARCHAR(50) DEFAULT NULL;

    SELECT s.Status_Name
    INTO v_latest_status
    FROM INCIDENT_STATUS_HISTORY sh
    JOIN INCIDENT_STATUS s ON sh.Status_ID = s.Status_ID
    WHERE sh.Incident_ID = NEW.Incident_ID
    ORDER BY sh.History_ID DESC
    LIMIT 1;

    IF v_latest_status = 'Closed' THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Cannot add a follow-up note because this incident is already Closed.';
    END IF;
END$$

-- Trigger 4: Automatically record status transitions and initial submissions in ACTIVITY_LOG
CREATE TRIGGER trg_status_after_insert
AFTER INSERT ON INCIDENT_STATUS_HISTORY
FOR EACH ROW
BEGIN
    DECLARE v_status_name VARCHAR(50);

    SELECT Status_Name INTO v_status_name
    FROM INCIDENT_STATUS
    WHERE Status_ID = NEW.Status_ID;

    IF NEW.Changed_By IS NULL THEN
        INSERT INTO ACTIVITY_LOG (User_ID, Incident_ID, Action, Details)
        VALUES (
            NULL,
            NEW.Incident_ID,
            'REPORT_SUBMITTED',
            LEFT(CONCAT('Initial status: ', v_status_name, IF(NEW.Remarks IS NOT NULL, CONCAT(' — ', NEW.Remarks), '')), 255)
        );
    ELSE
        INSERT INTO ACTIVITY_LOG (User_ID, Incident_ID, Action, Details)
        VALUES (
            NEW.Changed_By,
            NEW.Incident_ID,
            'STATUS_CHANGED',
            LEFT(CONCAT('Status -> ', v_status_name, IF(NEW.Remarks IS NOT NULL, CONCAT(' (', NEW.Remarks, ')'), '')), 255)
        );
    END IF;
END$$

DELIMITER ;