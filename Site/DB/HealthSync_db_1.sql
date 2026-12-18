-- ============================================================================
-- HEALTHSYNC DEMO DATABASE (BRACU CSE370 - STRICT 3NF, 19 TABLES + 2 VIEWS)
-- Synced with HealthSync_370_2_Schema_Clean.drawio | Raw SQL Only (No ORM)
-- Target DBMS: MySQL 8.0+ / MariaDB (XAMPP / phpMyAdmin)
-- ============================================================================

DROP DATABASE IF EXISTS healthsync;
CREATE DATABASE healthsync CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE healthsync;

-- ============================================================================
-- 1. CORE USER & OVERLAPPING ROLE SUBCLASS TABLES (5 TABLES)
-- ============================================================================

CREATE TABLE `User` (
    user_id        INT AUTO_INCREMENT PRIMARY KEY,
    nid            VARCHAR(20)  NOT NULL UNIQUE,
    first_name     VARCHAR(50)  NOT NULL,
    last_name      VARCHAR(50)  NOT NULL,
    email          VARCHAR(100) NOT NULL UNIQUE,
    phone          VARCHAR(20)  NOT NULL UNIQUE,
    password_hash  VARCHAR(255) NOT NULL,
    dob            DATE         NOT NULL,
    address        VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE Field_Staff (
    user_id      INT PRIMARY KEY,
    staff_type   ENUM('Delivery_Rider', 'Lab_Collector') NOT NULL,
    is_available TINYINT(1) NOT NULL DEFAULT 1,
    CONSTRAINT fk_fs_user FOREIGN KEY (user_id) REFERENCES `User`(user_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE Admin (
    user_id INT PRIMARY KEY,
    CONSTRAINT fk_adm_user FOREIGN KEY (user_id) REFERENCES `User`(user_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE Patient (
    user_id           INT PRIMARY KEY,
    blood_group       ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NOT NULL,
    emergency_contact VARCHAR(20) NOT NULL,
    CONSTRAINT fk_pat_user FOREIGN KEY (user_id) REFERENCES `User`(user_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE Doctor (
    user_id        INT PRIMARY KEY,
    bmdc_reg_no    VARCHAR(30)  NOT NULL UNIQUE,
    specialization VARCHAR(100) NOT NULL,
    is_verified    TINYINT(1)   NOT NULL DEFAULT 0,
    CONSTRAINT fk_doc_user FOREIGN KEY (user_id) REFERENCES `User`(user_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ============================================================================
-- 2. CLINICAL CARE, CHAMBERS & APPOINTMENTS (3 TABLES)
-- ============================================================================

CREATE TABLE Chamber_Location (
    chamber_name VARCHAR(120) PRIMARY KEY,
    location     VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE Chamber (
    doctor_id        INT           NOT NULL,
    chamber_no       INT           NOT NULL,
    chamber_name     VARCHAR(120)  NOT NULL,
    visiting_hours   VARCHAR(100)  NOT NULL,
    consultation_fee DECIMAL(10,2) NOT NULL CHECK (consultation_fee >= 0),
    PRIMARY KEY (doctor_id, chamber_no),
    CONSTRAINT fk_ch_doc FOREIGN KEY (doctor_id) REFERENCES Doctor(user_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_ch_loc FOREIGN KEY (chamber_name) REFERENCES Chamber_Location(chamber_name)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE Appointment (
    appointment_id   INT AUTO_INCREMENT PRIMARY KEY,
    appointment_date DATE NOT NULL,
    time_slot        VARCHAR(40) NOT NULL,
    status           ENUM('Scheduled', 'Completed', 'Cancelled') NOT NULL DEFAULT 'Scheduled',
    patient_id       INT NOT NULL,
    doctor_id        INT NOT NULL,
    chamber_no       INT NOT NULL,
    UNIQUE KEY uq_chamber_slot (doctor_id, chamber_no, appointment_date, time_slot),
    CONSTRAINT fk_app_pat FOREIGN KEY (patient_id) REFERENCES Patient(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_app_ch  FOREIGN KEY (doctor_id, chamber_no) REFERENCES Chamber(doctor_id, chamber_no)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ============================================================================
-- 3. UNIFIED PATIENT HEALTH HISTORY (1 CONSOLIDATED TABLE - 1:N WITH PATIENT)
-- ============================================================================

CREATE TABLE Patient_History (
    history_id   INT AUTO_INCREMENT PRIMARY KEY,
    history_type ENUM('Allergy', 'Chronic_Condition', 'Past_Surgery', 'Medication_History', 'External_Report') NOT NULL,
    description  VARCHAR(255) NOT NULL,
    patient_id   INT NOT NULL,
    CONSTRAINT fk_ph_pat FOREIGN KEY (patient_id) REFERENCES Patient(user_id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ============================================================================
-- 4. PHARMACY CATALOG, INVENTORY & PRESCRIPTIONS (5 TABLES)
-- ============================================================================

CREATE TABLE Generic_Drug (
    generic_name          VARCHAR(100) PRIMARY KEY,
    category              VARCHAR(60)  NOT NULL,
    requires_prescription TINYINT(1)   NOT NULL DEFAULT 0,
    is_emergency          TINYINT(1)   NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE Medicine (
    medicine_id   INT AUTO_INCREMENT PRIMARY KEY,
    brand_name    VARCHAR(120)  NOT NULL,
    generic_name  VARCHAR(100)  NOT NULL,
    manufacturer  VARCHAR(120)  NOT NULL,
    unit_price    DECIMAL(10,2) NOT NULL CHECK (unit_price >= 0),
    reorder_level INT           NOT NULL CHECK (reorder_level >= 0),
    CONSTRAINT fk_med_gen FOREIGN KEY (generic_name) REFERENCES Generic_Drug(generic_name)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE Medicine_Batch (
    medicine_id INT           NOT NULL,
    batch_no    VARCHAR(40)   NOT NULL,
    expiry_date DATE          NOT NULL,
    stock_qty   INT           NOT NULL CHECK (stock_qty >= 0),
    cost_price  DECIMAL(10,2) NOT NULL CHECK (cost_price >= 0),
    admin_id    INT           NOT NULL,
    PRIMARY KEY (medicine_id, batch_no),
    CONSTRAINT fk_mb_med FOREIGN KEY (medicine_id) REFERENCES Medicine(medicine_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_mb_adm FOREIGN KEY (admin_id) REFERENCES Admin(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE Prescription (
    prescription_id INT AUTO_INCREMENT PRIMARY KEY,
    issue_date      DATE NOT NULL,
    diagnosis       VARCHAR(200) NOT NULL,
    status          ENUM('Active', 'Fulfilled', 'Expired') NOT NULL DEFAULT 'Active',
    patient_id      INT NOT NULL,
    doctor_id       INT NOT NULL,
    CONSTRAINT fk_rx_pat FOREIGN KEY (patient_id) REFERENCES Patient(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_rx_doc FOREIGN KEY (doctor_id) REFERENCES Doctor(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE Prescription_Medicine (
    prescription_id INT         NOT NULL,
    medicine_id     INT         NOT NULL,
    dosage          VARCHAR(80) NOT NULL,
    duration_days   INT         NOT NULL CHECK (duration_days > 0),
    PRIMARY KEY (prescription_id, medicine_id),
    CONSTRAINT fk_pm_rx  FOREIGN KEY (prescription_id) REFERENCES Prescription(prescription_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_pm_med FOREIGN KEY (medicine_id) REFERENCES Medicine(medicine_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ============================================================================
-- 5. E-PHARMACY ORDERS (2 TABLES)
-- ============================================================================

CREATE TABLE `Order` (
    order_id          INT AUTO_INCREMENT PRIMARY KEY,
    order_date        DATE NOT NULL,
    order_status      ENUM('Pending', 'Verified', 'Dispatched', 'Delivered', 'Cancelled') NOT NULL DEFAULT 'Pending',
    payment_method    ENUM('bKash', 'Nagad', 'Cash on Delivery', 'Card') NOT NULL,
    delivery_staff_id INT NULL,
    admin_id          INT NULL,
    patient_id        INT NOT NULL,
    prescription_id   INT NULL,
    CONSTRAINT fk_ord_fs  FOREIGN KEY (delivery_staff_id) REFERENCES Field_Staff(user_id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_ord_adm FOREIGN KEY (admin_id) REFERENCES Admin(user_id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_ord_pat FOREIGN KEY (patient_id) REFERENCES Patient(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_ord_rx  FOREIGN KEY (prescription_id) REFERENCES Prescription(prescription_id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE Order_Items (
    order_id    INT           NOT NULL,
    medicine_id INT           NOT NULL,
    quantity    INT           NOT NULL CHECK (quantity > 0),
    price       DECIMAL(10,2) NOT NULL CHECK (price >= 0),
    PRIMARY KEY (order_id, medicine_id),
    CONSTRAINT fk_oi_ord FOREIGN KEY (order_id) REFERENCES `Order`(order_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_oi_med FOREIGN KEY (medicine_id) REFERENCES Medicine(medicine_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ============================================================================
-- 6. HOME DIAGNOSTIC LABS (3 TABLES)
-- ============================================================================

CREATE TABLE Lab_Test (
    test_id   INT AUTO_INCREMENT PRIMARY KEY,
    test_name VARCHAR(120)  NOT NULL UNIQUE,
    category  VARCHAR(60)   NOT NULL,
    price     DECIMAL(10,2) NOT NULL CHECK (price >= 0)
) ENGINE=InnoDB;

CREATE TABLE Lab_Booking (
    booking_id         INT AUTO_INCREMENT PRIMARY KEY,
    booking_date       DATE         NOT NULL,
    collection_slot    VARCHAR(50)  NOT NULL,
    status             ENUM('Pending', 'Assigned', 'Collected', 'Processing', 'Report_Ready', 'Cancelled') NOT NULL DEFAULT 'Pending',
    report_url         VARCHAR(255) NULL,
    collector_staff_id INT          NULL,
    admin_id           INT          NULL,
    patient_id         INT          NOT NULL,
    CONSTRAINT fk_lb_fs  FOREIGN KEY (collector_staff_id) REFERENCES Field_Staff(user_id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_lb_adm FOREIGN KEY (admin_id) REFERENCES Admin(user_id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_lb_pat FOREIGN KEY (patient_id) REFERENCES Patient(user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

CREATE TABLE Lab_Booking_Tests (
    booking_id   INT           NOT NULL,
    test_id      INT           NOT NULL,
    booked_price DECIMAL(10,2) NOT NULL CHECK (booked_price >= 0),
    PRIMARY KEY (booking_id, test_id),
    CONSTRAINT fk_lbt_lb FOREIGN KEY (booking_id) REFERENCES Lab_Booking(booking_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_lbt_lt FOREIGN KEY (test_id) REFERENCES Lab_Test(test_id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB;

-- ============================================================================
-- 7. DERIVED-ATTRIBUTE VIEWS (2 VIEWS FROM EER DASHED OVALS)
-- ============================================================================

CREATE VIEW v_user_age AS
SELECT
    u.*,
    TIMESTAMPDIFF(YEAR, u.dob, CURDATE()) AS age
FROM `User` u;

CREATE VIEW v_order_totals AS
SELECT
    o.*,
    COALESCE(agg.total_amount, 0.00) AS total_amount
FROM `Order` o
LEFT JOIN (
    SELECT order_id, SUM(quantity * price) AS total_amount
    FROM Order_Items
    GROUP BY order_id
) agg ON o.order_id = agg.order_id;

-- ============================================================================
-- 8. REALISTIC DHAKA SEED DATA
-- ============================================================================

-- 8.1 Users (20 Dhaka residents)
INSERT INTO `User` (user_id, nid, first_name, last_name, email, phone, password_hash, dob, address) VALUES
(1,  '1995269401201', 'Tanvir',    'Ahmed',     'tanvir.admin@healthsync.bd',   '01711000101', '$2b$12$hashAdminTanvir001',   '1995-04-12', 'House 14, Road 6, Dhanmondi, Dhaka'),
(2,  '1996269401202', 'Nusrat',    'Jahan',     'nusrat.admin@healthsync.bd',   '01711000102', '$2b$12$hashAdminNusrat002',   '1996-09-23', 'House 21, Sector 7, Uttara, Dhaka'),
(3,  '1998269401203', 'Rahim',     'Mia',       'rahim.rider@healthsync.bd',    '01812000201', '$2b$12$hashStaffRahim003',    '1998-02-15', 'Section 10, Block C, Mirpur, Dhaka'),
(4,  '1997269401204', 'Karim',     'Uddin',     'karim.rider@healthsync.bd',    '01812000202', '$2b$12$hashStaffKarim004',    '1997-11-05', 'Tajmahal Road, Mohammadpur, Dhaka'),
(5,  '2000269401205', 'Rubel',     'Rana',      'rubel.rider@healthsync.bd',    '01812000203', '$2b$12$hashStaffRubel005',    '2000-01-19', 'East Rampura, Dhaka'),
(6,  '1999269401206', 'Sajib',     'Hossain',   'sajib.lab@healthsync.bd',      '01913000204', '$2b$12$hashStaffSajib006',    '1999-06-18', 'Middle Badda, Pragoti Sarani, Dhaka'),
(7,  '1996269401207', 'Mitu',      'Akter',     'mitu.lab@healthsync.bd',       '01913000205', '$2b$12$hashStaffMitu007',     '1996-08-30', 'Malibagh Chowdhury Para, Dhaka'),
(8,  '1976269401208', 'Mahbubur',  'Rahman',    'dr.mahbub@healthsync.bd',      '01715000301', '$2b$12$hashDocMahbub008',     '1976-01-20', 'Road 27, Dhanmondi, Dhaka'),
(9,  '1981269401209', 'Farhana',   'Yasmin',    'dr.farhana@healthsync.bd',     '01715000302', '$2b$12$hashDocFarhana009',    '1981-05-14', 'Road 11, Banani, Dhaka'),
(10, '1979269401210', 'Kamrul',    'Hasan',     'dr.kamrul@healthsync.bd',      '01715000303', '$2b$12$hashDocKamrul010',     '1979-10-08', 'Block D, Bashundhara R/A, Dhaka'),
(11, '1984269401211', 'Sharmin',   'Sultana',   'dr.sharmin@healthsync.bd',     '01715000304', '$2b$12$hashDocSharmin011',    '1984-03-27', 'Road 55, Gulshan-2, Dhaka'),
(12, '1983269401212', 'Nazmul',    'Huda',      'dr.nazmul@healthsync.bd',      '01715000305', '$2b$12$hashDocNazmul012',     '1983-07-17', 'Sector 4, Uttara, Dhaka'),
(13, '1989269401213', 'Arifur',    'Rashid',    'dr.arifur@healthsync.bd',      '01715000306', '$2b$12$hashDocArifur013',     '1989-12-11', 'Green Road, Panthapath, Dhaka'),
(14, '1963269401214', 'Rafiqul',   'Islam',     'rafiqul.islam@gmail.com',      '01614000401', '$2b$12$hashPatRafiqul014',    '1963-07-04', 'House 22, Road 9/A, Dhanmondi, Dhaka'),
(15, '1994269401215', 'Tasnim',    'Chowdhury', 'tasnim.chy@gmail.com',         '01614000402', '$2b$12$hashPatTasnim015',     '1994-11-19', 'Block F, Banani, Dhaka'),
(16, '1971269401216', 'Mahmudul',  'Hasan',     'mahmudul.hasan@gmail.com',     '01614000403', '$2b$12$hashPatMahmudul016',   '1971-03-09', 'Avenue 4, Mirpur DOHS, Dhaka'),
(17, '1986269401217', 'Farzana',   'Begum',     'farzana.begum@gmail.com',      '01614000404', '$2b$12$hashPatFarzana017',    '1986-08-16', 'Shantinagar, Motijheel, Dhaka'),
(18, '2001269401218', 'Nafis',     'Iqbal',     'nafis.iqbal@gmail.com',        '01316000405', '$2b$12$hashPatNafis018',      '2001-05-22', 'Mohakhali Wireless Gate, Dhaka'),
(19, '1991269401219', 'Sadia',     'Afrin',     'sadia.afrin@gmail.com',        '01316000406', '$2b$12$hashPatSadia019',      '1991-09-03', 'Sector 4, Uttara, Dhaka'),
(20, '1968269401220', 'Anisur',    'Rahman',    'anisur.rahman@gmail.com',      '01316000407', '$2b$12$hashPatAnisur020',     '1968-02-14', 'Eskaton Garden Road, Ramna, Dhaka');

-- 8.2 Overlapping Role Subclasses (Admin #1 & Doctor #8 also act as Patients)
INSERT INTO Admin (user_id) VALUES (1), (2);

INSERT INTO Field_Staff (user_id, staff_type, is_available) VALUES
(3, 'Delivery_Rider', 1),
(4, 'Delivery_Rider', 1),
(5, 'Delivery_Rider', 0),
(6, 'Lab_Collector',  1),
(7, 'Lab_Collector',  1);

INSERT INTO Doctor (user_id, bmdc_reg_no, specialization, is_verified) VALUES
(8,  'BMDC-A-41205', 'Cardiology',    1),
(9,  'BMDC-A-48912', 'Medicine',      1),
(10, 'BMDC-A-45330', 'Endocrinology', 1),
(11, 'BMDC-A-52109', 'Pediatrics',    1),
(12, 'BMDC-A-50418', 'Pulmonology',   1),
(13, 'BMDC-A-67891', 'Dermatology',   0);

INSERT INTO Patient (user_id, blood_group, emergency_contact) VALUES
(1,  'O+',  '01711999101'), -- Overlapping: Admin acting as Patient
(8,  'B+',  '01715999301'), -- Overlapping: Doctor acting as Patient
(14, 'A+',  '01711223344'),
(15, 'B+',  '01811223355'),
(16, 'O-',  '01911223366'),
(17, 'AB+', '01711223377'),
(18, 'O+',  '01611223388'),
(19, 'A-',  '01711223399'),
(20, 'B-',  '01811223400');

-- 8.3 Verified Dhaka Hospitals & Diagnostic Centers (Branch-Qualified Names)
INSERT INTO Chamber_Location (chamber_name, location) VALUES
('Square Hospitals Ltd.',                   '18/F, Bir Uttam Qazi Nuruzzaman Sarak, West Panthapath, Dhaka 1205'),
('Popular Diagnostic Centre - Dhanmondi',   'House 16, Road 2, Dhanmondi R/A, Dhaka 1205'),
('Popular Diagnostic Centre - Uttara',      'House 23, Road 7, Sector 4, Uttara, Dhaka 1230'),
('Popular Diagnostic Centre - Mirpur',      'House 67, Avenue 5, Block C, Section 6, Mirpur-10, Dhaka'),
('Labaid Specialized Hospital',             'House 1, Road 4, Dhanmondi, Dhaka 1205'),
('Ibn Sina Diagnostic Center - Dhanmondi',  'House 48, Road 9/A, Dhanmondi, Dhaka'),
('Evercare Hospital Dhaka',                 'Plot 81, Block E, Bashundhara R/A, Dhaka 1229'),
('United Hospital Limited',                 'Plot 15, Road 71, Gulshan-2, Dhaka 1212');

INSERT INTO Chamber (doctor_id, chamber_no, chamber_name, visiting_hours, consultation_fee) VALUES
(8,  1, 'Square Hospitals Ltd.',                  'Sat-Wed 5:00 PM - 9:00 PM', 1500.00),
(8,  2, 'Popular Diagnostic Centre - Dhanmondi',  'Thu 6:00 PM - 9:00 PM',     1200.00),
(9,  1, 'Labaid Specialized Hospital',            'Sun-Thu 4:00 PM - 8:00 PM', 1000.00),
(9,  2, 'Ibn Sina Diagnostic Center - Dhanmondi', 'Sat 5:00 PM - 8:00 PM',      800.00),
(10, 1, 'Evercare Hospital Dhaka',                'Sat-Tue 6:00 PM - 9:00 PM', 1600.00),
(11, 1, 'United Hospital Limited',                'Sun-Wed 3:00 PM - 7:00 PM', 1400.00),
(12, 1, 'Popular Diagnostic Centre - Uttara',     'Sat-Wed 6:00 PM - 9:00 PM', 1000.00),
(12, 2, 'Popular Diagnostic Centre - Mirpur',     'Thu 5:00 PM - 8:00 PM',      900.00),
(13, 1, 'Popular Diagnostic Centre - Dhanmondi',  'Mon-Wed 7:00 PM - 9:00 PM',  900.00);

-- 8.4 Appointments (Oct - Dec 2026 & Early Jan 2027)
INSERT INTO Appointment (appointment_id, appointment_date, time_slot, status, patient_id, doctor_id, chamber_no) VALUES
(1,  '2026-10-12', '5:30 PM', 'Completed', 14, 8,  1),
(2,  '2026-10-18', '4:30 PM', 'Completed', 15, 9,  1),
(3,  '2026-10-25', '6:30 PM', 'Cancelled', 16, 8,  2),
(4,  '2026-10-28', '6:00 PM', 'Completed', 20, 12, 1),
(5,  '2026-11-05', '6:00 PM', 'Completed', 17, 10, 1),
(6,  '2026-11-14', '5:00 PM', 'Completed', 14, 8,  1),
(7,  '2026-11-22', '5:30 PM', 'Completed', 16, 9,  2),
(8,  '2026-11-25', '3:30 PM', 'Completed', 18, 11, 1),
(9,  '2026-11-29', '6:30 PM', 'Completed', 20, 8,  2),
(10, '2026-12-03', '6:30 PM', 'Completed', 14, 10, 1),
(11, '2026-12-06', '4:00 PM', 'Cancelled', 19, 9,  1),
(12, '2026-12-08', '5:00 PM', 'Completed', 16, 9,  1),
(13, '2026-12-10', '7:00 PM', 'Completed', 1,  9,  1),
(14, '2026-12-11', '6:00 PM', 'Completed', 16, 8,  1),
(15, '2026-12-12', '6:30 PM', 'Completed', 17, 10, 1),
(16, '2027-01-04', '5:30 PM', 'Scheduled', 14, 8,  1);

-- 8.5 Unified Patient Health History (Consolidated 1:N Table)
INSERT INTO Patient_History (history_type, description, patient_id) VALUES
('Allergy',            'Aspirin',                                                  14),
('Allergy',            'Penicillin',                                               14),
('Chronic_Condition',  'Type 2 Diabetes',                                          14),
('Chronic_Condition',  'Hypertension',                                             14),
('Chronic_Condition',  'Coronary Artery Disease',                                  14),
('Past_Surgery',       'Coronary Angioplasty (2022 - National Heart Foundation)',  14),
('Medication_History', 'Comet 500mg twice daily since 2019',                       14),
('External_Report',    'https://cdn.healthsync.bd/reports/pat14_ecg_nov2026.pdf',  14),
('External_Report',    'https://cdn.healthsync.bd/reports/pat14_hba1c_dec2026.pdf',14),
('Allergy',            'Dust Mites',                                               15),
('Allergy',            'Sulfa Drugs',                                              16),
('Chronic_Condition',  'Bronchial Asthma',                                         16),
('Chronic_Condition',  'Hypertension',                                             16),
('Past_Surgery',       'Appendectomy (2015 - Dhaka Medical College Hospital)',     16),
('External_Report',    'https://cdn.healthsync.bd/reports/pat16_spirometry.pdf',   16),
('Allergy',            'Azithromycin',                                             17),
('Chronic_Condition',  'Type 2 Diabetes',                                          17),
('Chronic_Condition',  'Hypothyroidism',                                           17),
('Past_Surgery',       'Laparoscopic Cholecystectomy (2021 - Square Hospital)',    17),
('External_Report',    'https://cdn.healthsync.bd/reports/pat17_tsh_nov2026.pdf',  17),
('Chronic_Condition',  'COPD',                                                     20),
('Chronic_Condition',  'Hypertension',                                             20),
('Allergy',            'Ibuprofen',                                                20);

-- 8.6 Pharmacy Catalog (Verified MedEx / Arogga BD Brands & Prices)
INSERT INTO Generic_Drug (generic_name, category, requires_prescription, is_emergency) VALUES
('Paracetamol',  'Analgesic',        0, 0),
('Omeprazole',   'Gastrointestinal', 0, 0),
('Esomeprazole', 'Gastrointestinal', 0, 0),
('Azithromycin', 'Antibiotic',       1, 0),
('Metformin',    'Antidiabetic',     1, 0),
('Amlodipine',   'Cardiovascular',   1, 0),
('Ramipril',     'Cardiovascular',   1, 0),
('Nifedipine',   'Cardiovascular',   1, 0),
('Montelukast',  'Respiratory',      1, 0),
('Aspirin',      'Cardiovascular',   1, 1),
('Nitroglycerin','Cardiovascular',   1, 1),
('Salbutamol',   'Respiratory',      1, 1);

INSERT INTO Medicine (medicine_id, brand_name, generic_name, manufacturer, unit_price, reorder_level) VALUES
(1,  'Napa 500mg (10s Strip)',       'Paracetamol',   'Beximco Pharmaceuticals PLC',  12.00, 200),
(2,  'Ace 500mg (10s Strip)',        'Paracetamol',   'Square Pharmaceuticals PLC',   12.00, 200),
(3,  'Seclo 20mg Cap (10s Strip)',   'Omeprazole',    'Square Pharmaceuticals PLC',   60.00, 120),
(4,  'Sergel 20mg Cap (10s Strip)',  'Esomeprazole',  'Healthcare Pharmaceuticals',   80.00, 120),
(5,  'Sergel 20mg Tab (10s Strip)',  'Esomeprazole',  'Healthcare Pharmaceuticals',   70.00, 100),
(6,  'Maxpro 20mg Cap (14s Strip)',  'Esomeprazole',  'Renata PLC',                   98.00, 100),
(7,  'Zimax 500mg (6s Strip)',       'Azithromycin',  'Square Pharmaceuticals PLC',  264.00,  60),
(8,  'Comet 500mg (10s Strip)',      'Metformin',     'Square Pharmaceuticals PLC',   50.00, 100),
(9,  'Amdocal 5mg (15s Strip)',      'Amlodipine',    'Beximco Pharmaceuticals PLC',  82.43,  80),
(10, 'Tritace 5mg (10s Strip)',      'Ramipril',      'Synovia Pharma PLC',          140.40,  60),
(11, 'Ripril 5mg (10s Strip)',       'Ramipril',      'Square Pharmaceuticals PLC',   80.00,  80),
(12, 'Ramoril 5mg (10s Strip)',      'Ramipril',      'Incepta Pharmaceuticals Ltd.', 80.00,  80),
(13, 'G-Ramipril 5mg (10s Strip)',   'Ramipril',      'Gonoshasthaya Pharma Ltd.',    40.00,  80),
(14, 'Nifecap 10mg (10s Strip)',     'Nifedipine',    'Drug International Ltd.',      21.10,  70),
(15, 'Nifin 10mg (10s Strip)',       'Nifedipine',    'ACME Laboratories Ltd.',        3.50,  70),
(16, 'Monas OFT 4mg (15s Strip)',    'Montelukast',   'ACME Laboratories Ltd.',      112.50,  70),
(17, 'Ecosprin 75mg (14s Strip)',    'Aspirin',       'ACME Laboratories Ltd.',       11.20, 100),
(18, 'Nitromint 400mcg Spray',       'Nitroglycerin', 'Egis Pharmaceuticals (BD)',   225.00,  40),
(19, 'Sultolin 100mcg MDI',          'Salbutamol',    'Square Pharmaceuticals PLC',  250.00,  50),
(20, 'Salmolin 100mcg MDI',          'Salbutamol',    'ACME Laboratories Ltd.',      230.00,  50),
(21, 'Ventil 100mcg MDI',            'Salbutamol',    'Drug International Ltd.',     220.00,  50);

-- 8.7 Medicine Batches (Includes Expired, Expiring <60d on Jan 2, & Emergency Low Stock)
INSERT INTO Medicine_Batch (medicine_id, batch_no, expiry_date, stock_qty, cost_price, admin_id) VALUES
(1,  'BEX-NP-2601', '2027-09-30', 520,   8.50, 1),
(2,  'SQR-AC-2602', '2027-10-31', 440,   8.40, 1),
(3,  'SQR-SC-2603', '2027-08-15', 260,  44.00, 1),
(4,  'HCP-SG-2604', '2027-11-15', 210,  58.00, 1),
(5,  'HCP-ST-2605', '2027-07-20', 180,  51.00, 2),
(6,  'REN-MX-2606', '2027-09-10', 150,  72.00, 2),
(7,  'SQR-ZM-2607', '2027-02-05',  35, 200.00, 1), -- Low stock (35 < 60) & Expiring soon
(8,  'SQR-CM-2608', '2027-10-10', 240,  36.00, 1),
(9,  'BEX-AM-2609', '2027-08-25', 140,  60.00, 1),
(10, 'SYN-TR-2610', '2027-02-12',  90, 108.00, 2), -- Expiring soon (<60d)
(11, 'SQR-RP-2611', '2027-09-30', 160,  58.00, 1),
(12, 'INC-RM-2612', '2027-10-15', 130,  57.00, 2),
(13, 'GPL-GR-2613', '2027-08-30', 190,  28.00, 2),
(14, 'DIL-NF-2614', '2027-07-31', 110,  15.00, 1),
(15, 'ACM-NF-2615', '2027-09-15', 140,   2.20, 2),
(16, 'ACM-MN-2616', '2027-02-10',  48,  84.00, 2), -- Low stock (48 < 70) & Expiring soon
(17, 'ACM-EC-2599', '2026-11-30',  80,   7.50, 1), -- Already expired (ignored in usable stock)
(17, 'ACM-EC-2617', '2027-06-01',  55,   8.00, 1), -- Usable stock (55) < reorder (100) [EMERGENCY]
(18, 'EGI-NT-2618', '2027-01-28',  12, 175.00, 2), -- Low stock (12 < 40) & Expiring soon [EMERGENCY]
(19, 'SQR-SL-2619', '2027-08-15',  18, 195.00, 2), -- Low stock (18 < 50) [EMERGENCY]
(20, 'ACM-SM-2620', '2027-09-20',  75, 178.00, 1),
(21, 'DIL-VN-2621', '2027-11-01',  95, 170.00, 1);

-- 8.8 Prescriptions & Prescribed Medicines (Includes 2 Multi-Doctor Conflicts + 2 Allergy Conflicts)
INSERT INTO Prescription (prescription_id, issue_date, diagnosis, status, patient_id, doctor_id) VALUES
(1, '2026-12-08', 'Hypertension & Stable Angina',           'Active',    14, 8),
(2, '2026-12-12', 'Uncontrolled Type 2 Diabetes & BP',      'Active',    14, 10), -- Conflict #1: 2nd doctor prescribing Amlodipine
(3, '2026-12-08', 'Hypertension & Bronchial Asthma',        'Active',    16, 9),
(4, '2026-12-11', 'Resistant Hypertension Review',          'Active',    16, 8),  -- Conflict #2: Different brand (Tritace vs Ripril), SAME generic Ramipril!
(5, '2026-11-05', 'Type 2 Diabetes Follow-up',              'Fulfilled', 17, 10),
(6, '2026-12-12', 'Acute Lower Respiratory Infection',      'Active',    17, 12), -- Allergy Alert: Zimax (Azithromycin) vs Patient 17 allergy!
(7, '2026-10-18', 'Acute Bacterial Pharyngitis',            'Expired',   15, 9),
(8, '2026-12-10', 'COPD Maintenance Therapy',               'Active',    20, 12);

INSERT INTO Prescription_Medicine (prescription_id, medicine_id, dosage, duration_days) VALUES
(1, 9,  '1 tab morning after breakfast', 30),
(1, 17, '1 tab daily after lunch',       30), -- Aspirin -> Triggers Allergy Alert for Patient 14!
(1, 18, '1-2 puffs sublingual SOS',      30),
(2, 8,  '1 tab twice daily with meals',  30),
(2, 9,  '1 tab once daily morning',      30), -- Duplicate generic (Amlodipine) vs Rx #1!
(3, 11, '1 tab daily morning',           30), -- Ripril (Ramipril)
(3, 19, '2 puffs every 6 hours SOS',     30),
(4, 10, '1 tab daily morning',           30), -- Tritace (Ramipril) -> Duplicate generic vs Rx #3!
(5, 8,  '1 tab twice daily',             30),
(5, 3,  '1 cap before breakfast',        14),
(6, 7,  '1 tab once daily for 5 days',   30), -- Azithromycin -> Triggers Allergy Alert for Patient 17!
(7, 7,  '1 tab once daily',               5),
(7, 1,  '1 tab 3 times daily SOS',        5),
(8, 16, '1 tab at bedtime',              30),
(8, 21, '2 puffs SOS',                   30);

-- 8.9 E-Pharmacy Orders & Items (Oct - Dec 2026; Mix of Rx, OTC, & All Payment Methods)
INSERT INTO `Order` (order_id, order_date, order_status, payment_method, delivery_staff_id, admin_id, patient_id, prescription_id) VALUES
(1,  '2026-10-19', 'Delivered',  'bKash',            3, 1, 15, 7),
(2,  '2026-10-27', 'Delivered',  'Cash on Delivery', 4, 1, 18, NULL), -- OTC
(3,  '2026-11-06', 'Delivered',  'Nagad',            3, 2, 17, 5),
(4,  '2026-11-18', 'Delivered',  'Card',             4, 1, 14, NULL), -- OTC refill
(5,  '2026-11-26', 'Delivered',  'bKash',            3, 2, 20, NULL), -- OTC
(6,  '2026-12-08', 'Delivered',  'Card',             4, 1, 14, 1),
(7,  '2026-12-09', 'Delivered',  'bKash',            3, 2, 16, 3),
(8,  '2026-12-10', 'Dispatched', 'Nagad',            4, 1, 20, 8),
(9,  '2026-12-11', 'Verified',   'bKash',            3, 2, 16, 4),
(10, '2026-12-12', 'Dispatched', 'Card',             3, 1, 14, 2),
(11, '2026-12-13', 'Pending',    'Cash on Delivery', NULL, NULL, 19, NULL), -- Unassigned OTC
(12, '2026-12-13', 'Cancelled',  'bKash',            NULL, 1, 15, NULL);

INSERT INTO Order_Items (order_id, medicine_id, quantity, price) VALUES
(1,  7,  1, 264.00), (1,  1, 2,  12.00),
(2,  1,  4,  12.00), (2,  3, 2,  60.00),
(3,  8,  6,  50.00), (3,  3, 2,  60.00),
(4,  4,  3,  80.00), (4,  2, 2,  12.00),
(5,  6,  2,  98.00), (5,  1, 3,  12.00),
(6,  9,  2,  82.43), (6, 18, 1, 225.00),
(7,  11, 3,  80.00), (7, 19, 1, 250.00),
(8,  16, 2, 112.50), (8, 21, 1, 220.00),
(9,  10, 3, 140.40),
(10, 8,  6,  50.00), (10, 9, 2,  82.43),
(11, 5,  2,  70.00), (11, 1, 2,  12.00),
(12, 3,  2,  60.00);

-- 8.10 Home Diagnostic Lab Tests & Bookings (Verified Popular Diagnostic Dhaka Rates)
INSERT INTO Lab_Test (test_id, test_name, category, price) VALUES
(1,  'Complete Blood Count (CBC)',        'Hematology',    400.00),
(2,  'Hemoglobin A1c (HbA1c)',            'Biochemistry', 1500.00),
(3,  'Lipid Profile',                     'Biochemistry', 1400.00),
(4,  'Dengue NS1 Antigen',                'Serology',      300.00),
(5,  'Serum Creatinine',                  'Renal',         400.00),
(6,  'TSH (Thyroid Stimulating Hormone)', 'Endocrinology', 900.00),
(7,  'Fasting Blood Sugar (FBS)',         'Biochemistry',  300.00),
(8,  'Liver Function Test (LFT)',         'Biochemistry', 1000.00),
(9,  'C-Reactive Protein (CRP)',          'Serology',      600.00),
(10, 'Urine R/E (Routine Examination)',   'Pathology',     400.00);

INSERT INTO Lab_Booking (booking_id, booking_date, collection_slot, status, report_url, collector_staff_id, admin_id, patient_id) VALUES
(1,  '2026-10-15', '08:00 AM - 09:00 AM', 'Report_Ready', 'https://cdn.healthsync.bd/labs/lb1.pdf', 6, 1, 14),
(2,  '2026-10-22', '09:00 AM - 10:00 AM', 'Report_Ready', 'https://cdn.healthsync.bd/labs/lb2.pdf', 7, 1, 15),
(3,  '2026-11-04', '07:30 AM - 08:30 AM', 'Report_Ready', 'https://cdn.healthsync.bd/labs/lb3.pdf', 6, 2, 17),
(4,  '2026-11-18', '08:00 AM - 09:00 AM', 'Report_Ready', 'https://cdn.healthsync.bd/labs/lb4.pdf', 6, 2, 16),
(5,  '2026-11-27', '08:30 AM - 09:30 AM', 'Report_Ready', 'https://cdn.healthsync.bd/labs/lb5.pdf', 7, 1, 20),
(6,  '2026-12-03', '08:30 AM - 09:30 AM', 'Report_Ready', 'https://cdn.healthsync.bd/labs/lb6.pdf', 6, 1, 14),
(7,  '2026-12-09', '10:00 AM - 11:00 AM', 'Processing',   NULL,                                     7, 2, 18),
(8,  '2026-12-11', '07:30 AM - 08:30 AM', 'Collected',    NULL,                                     6, 2, 17),
(9,  '2026-12-12', '09:00 AM - 10:00 AM', 'Assigned',     NULL,                                     7, 1, 19),
(10, '2026-12-13', '08:00 AM - 09:00 AM', 'Pending',      NULL,                                     NULL, NULL, 1);

INSERT INTO Lab_Booking_Tests (booking_id, test_id, booked_price) VALUES
(1,  2, 1500.00), (1,  3, 1400.00), (1,  7,  300.00), -- Diabetes + Lipid + FBS
(2,  1,  400.00), (2,  4,  300.00), (2,  9,  600.00), -- Fever panel (CBC + Dengue + CRP)
(3,  2, 1500.00), (3,  6,  900.00), (3,  7,  300.00), -- Diabetes + Thyroid + FBS
(4,  1,  400.00), (4,  3, 1400.00), (4,  5,  400.00), -- General + Lipid + Renal
(5,  1,  400.00), (5,  3, 1400.00), (5,  8, 1000.00), -- General + Lipid + Liver
(6,  2, 1500.00), (6,  3, 1400.00), (6,  5,  400.00), -- Diabetes + Lipid + Renal
(7,  1,  400.00), (7,  4,  300.00), (7,  9,  600.00), -- Fever panel (CBC + Dengue + CRP)
(8,  2, 1500.00), (8,  6,  900.00), (8, 10,  400.00), -- Diabetes + Thyroid + Urine
(9,  1,  400.00), (9,  6,  900.00),
(10, 1,  400.00), (10, 8, 1000.00);

-- ============================================================================
-- Demo login: every seed user's password is demo123 (real bcrypt hash)
-- ============================================================================
UPDATE `User`
SET password_hash = '$2y$10$OyQ1s1aJRjA6cqWxadrcq.bUkmPh..MTXE2ZiZxugYDc7ENJavQs2';