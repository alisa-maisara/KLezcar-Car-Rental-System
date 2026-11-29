-- =====================================================================
-- KLezcar Car Rental Management System (student coursework project)
-- Oracle Database schema + FICTIONAL sample data
--
-- All names, emails, phone numbers, NRIC and licence numbers below are
-- made up. Do not put real personal data in this file.
-- Passwords are plain text in this coursework version (see README).
--
-- Run as your own Oracle user, for example in SQL*Plus, SQL Developer
-- or SQLcl:   @klezcar.sql
-- Data types are reconstructed from the project ERD and PHP code.
-- =====================================================================

-- Optional: drop old tables first (child tables first)
-- DROP TABLE RECEIPT CASCADE CONSTRAINTS;
-- DROP TABLE RENTALDETAIL CASCADE CONSTRAINTS;
-- DROP TABLE RENTAL CASCADE CONSTRAINTS;
-- DROP TABLE CAR CASCADE CONSTRAINTS;
-- DROP TABLE CUSTOMER CASCADE CONSTRAINTS;
-- DROP TABLE STAFF CASCADE CONSTRAINTS;
-- DROP TABLE BRANCH CASCADE CONSTRAINTS;
-- DROP TABLE TIERDISCOUNTS CASCADE CONSTRAINTS;
-- DROP TABLE USERS CASCADE CONSTRAINTS;

-- ---------------------------------------------------------------------
-- TABLES
-- ---------------------------------------------------------------------
CREATE TABLE USERS (
    UserID        VARCHAR2(10)  PRIMARY KEY,
    UserName      VARCHAR2(100) NOT NULL,
    UserEmail     VARCHAR2(100) NOT NULL,
    Password      VARCHAR2(100) NOT NULL,
    PhoneNum      VARCHAR2(20),
    UserCategory  VARCHAR2(20)  NOT NULL
        CHECK (UserCategory IN ('Customer', 'Staff'))
);

CREATE TABLE TIERDISCOUNTS (
    TierName            VARCHAR2(20) PRIMARY KEY,
    DiscountPercentage  NUMBER(5,2)  NOT NULL
);

CREATE TABLE BRANCH (
    BranchID    VARCHAR2(10)  PRIMARY KEY,
    BranchName  VARCHAR2(100) NOT NULL,
    Address     VARCHAR2(200),
    City        VARCHAR2(50),
    PostalCode  VARCHAR2(10),
    State       VARCHAR2(50),
    ManagerID   VARCHAR2(10),
    CONSTRAINT fk_branch_manager FOREIGN KEY (ManagerID) REFERENCES USERS(UserID)
);

CREATE TABLE STAFF (
    UserID          VARCHAR2(10) PRIMARY KEY,
    Position        VARCHAR2(30),
    SupervisorID    VARCHAR2(10),
    BranchID        VARCHAR2(10),
    Status          VARCHAR2(20),   -- NULL = inactive (soft delete), see details_employee.php
    TerminationDate DATE,
    CONSTRAINT fk_staff_user       FOREIGN KEY (UserID)       REFERENCES USERS(UserID),
    CONSTRAINT fk_staff_supervisor FOREIGN KEY (SupervisorID) REFERENCES STAFF(UserID),
    CONSTRAINT fk_staff_branch     FOREIGN KEY (BranchID)     REFERENCES BRANCH(BranchID)
);

CREATE TABLE CUSTOMER (
    UserID         VARCHAR2(10) PRIMARY KEY,
    NRIC           VARCHAR2(20),
    DriverLicense  VARCHAR2(30),
    Selfie         VARCHAR2(255),
    RewardPoint    NUMBER(8,2) DEFAULT 0,
    TierName       VARCHAR2(20) DEFAULT 'Bronze',
    CONSTRAINT fk_customer_user FOREIGN KEY (UserID)   REFERENCES USERS(UserID),
    CONSTRAINT fk_customer_tier FOREIGN KEY (TierName) REFERENCES TIERDISCOUNTS(TierName)
);

CREATE TABLE CAR (
    CarID               VARCHAR2(10)  PRIMARY KEY,
    CarName             VARCHAR2(100) NOT NULL,
    CarType             VARCHAR2(30),
    CarPic              VARCHAR2(255),
    CarRegistrationNum  VARCHAR2(20),
    Capacity            NUMBER(2),
    HourlyRate          NUMBER(8,2),
    DailyRate           NUMBER(8,2),
    BranchID            VARCHAR2(10),
    CONSTRAINT fk_car_branch FOREIGN KEY (BranchID) REFERENCES BRANCH(BranchID)
);

CREATE TABLE RENTAL (
    RentID      NUMBER PRIMARY KEY,
    RentDate    DATE,
    RentType    VARCHAR2(10) CHECK (RentType IN ('Hourly', 'Daily')),
    StartDate   DATE,
    ReturnDate  DATE,
    StartHour   NUMBER(2),
    ReturnHour  NUMBER(2),
    StaffID     VARCHAR2(10),
    CustomerID  VARCHAR2(10),
    BranchID    VARCHAR2(10),
    CONSTRAINT fk_rental_staff    FOREIGN KEY (StaffID)    REFERENCES STAFF(UserID),
    CONSTRAINT fk_rental_customer FOREIGN KEY (CustomerID) REFERENCES CUSTOMER(UserID),
    CONSTRAINT fk_rental_branch   FOREIGN KEY (BranchID)   REFERENCES BRANCH(BranchID)
);

CREATE TABLE RENTALDETAIL (
    RentID    NUMBER,
    CarID     VARCHAR2(10),
    Rate      NUMBER(8,2),
    Quantity  NUMBER(4),
    CONSTRAINT pk_rentaldetail PRIMARY KEY (RentID, CarID),
    CONSTRAINT fk_rd_rental FOREIGN KEY (RentID) REFERENCES RENTAL(RentID),
    CONSTRAINT fk_rd_car    FOREIGN KEY (CarID)  REFERENCES CAR(CarID)
);

CREATE TABLE RECEIPT (
    ReceiptID           VARCHAR2(10) PRIMARY KEY,
    ReceiptDate         DATE,
    ReceiptTotalAmount  NUMBER(10,2),
    PaymentMethod       VARCHAR2(30),
    BankName            VARCHAR2(50),
    RentID              NUMBER,
    CONSTRAINT fk_receipt_rental FOREIGN KEY (RentID) REFERENCES RENTAL(RentID)
);

-- ---------------------------------------------------------------------
-- SAMPLE DATA (fictional)
-- ---------------------------------------------------------------------

-- Reward tiers (the app gives Silver from 50 points and Gold from 100).
-- The discount percentages are example values: change them to match your system.
INSERT INTO TIERDISCOUNTS VALUES ('Bronze', 0);
INSERT INTO TIERDISCOUNTS VALUES ('Silver', 5);
INSERT INTO TIERDISCOUNTS VALUES ('Gold', 10);

-- Staff accounts (users first, then branches, then staff rows)
INSERT INTO USERS VALUES ('STF001', 'Sample Manager A', 'manager.a@example.com', 'password123', '0100000001', 'Staff');
INSERT INTO USERS VALUES ('STF002', 'Sample Manager B', 'manager.b@example.com', 'password123', '0100000002', 'Staff');
INSERT INTO USERS VALUES ('STF003', 'Sample Staff A',   'staff.a@example.com',   'password123', '0100000003', 'Staff');
INSERT INTO USERS VALUES ('STF004', 'Sample Staff B',   'staff.b@example.com',   'password123', '0100000004', 'Staff');

INSERT INTO BRANCH VALUES ('BR001', 'Sample Branch North', '1 Sample Street', 'Sample City A', '10000', 'Sample State', 'STF001');
INSERT INTO BRANCH VALUES ('BR002', 'Sample Branch South', '2 Example Road',  'Sample City B', '20000', 'Sample State', 'STF002');

INSERT INTO STAFF VALUES ('STF001', 'Manager', NULL,     'BR001', 'Active', NULL);
INSERT INTO STAFF VALUES ('STF002', 'Manager', NULL,     'BR002', 'Active', NULL);
INSERT INTO STAFF VALUES ('STF003', 'Staff',   'STF001', 'BR001', 'Active', NULL);
INSERT INTO STAFF VALUES ('STF004', 'Staff',   'STF002', 'BR002', 'Active', NULL);

-- Customers (all values are made up)
INSERT INTO USERS VALUES ('CUS001', 'Sample Customer 1', 'customer1@example.com', 'password123', '0110000001', 'Customer');
INSERT INTO USERS VALUES ('CUS002', 'Sample Customer 2', 'customer2@example.com', 'password123', '0110000002', 'Customer');
INSERT INTO USERS VALUES ('CUS003', 'Sample Customer 3', 'customer3@example.com', 'password123', '0110000003', 'Customer');

INSERT INTO CUSTOMER VALUES ('CUS001', '000000-00-0001', 'SAMPLE-DL-001', 'uploads/selfies/sample.jpg', 120, 'Gold');
INSERT INTO CUSTOMER VALUES ('CUS002', '000000-00-0002', 'SAMPLE-DL-002', 'uploads/selfies/sample.jpg', 60,  'Silver');
INSERT INTO CUSTOMER VALUES ('CUS003', '000000-00-0003', 'SAMPLE-DL-003', 'uploads/selfies/sample.jpg', 10,  'Bronze');

-- Cars (registration numbers are fake)
INSERT INTO CAR VALUES ('CAR001', 'Sample Hatchback', 'Hatchback', 'images/axia1.jpeg',  'SAMPLE001', 5, 8,  90,  'BR001');
INSERT INTO CAR VALUES ('CAR002', 'Sample Sedan',     'Sedan',     'images/bezza1.jpeg', 'SAMPLE002', 5, 10, 110, 'BR001');
INSERT INTO CAR VALUES ('CAR003', 'Sample MPV',       'MPV',       'images/alza1.jpeg',  'SAMPLE003', 7, 14, 160, 'BR002');

-- Rentals, rental details and receipts
INSERT INTO RENTAL VALUES (1, TO_DATE('2025-05-30','YYYY-MM-DD'), 'Hourly', TO_DATE('2025-05-31','YYYY-MM-DD'), TO_DATE('2025-05-31','YYYY-MM-DD'), 9, 12, 'STF003', 'CUS001', 'BR001');
INSERT INTO RENTAL VALUES (2, TO_DATE('2025-06-02','YYYY-MM-DD'), 'Daily',  TO_DATE('2025-06-03','YYYY-MM-DD'), TO_DATE('2025-06-05','YYYY-MM-DD'), 10, 10, 'STF003', 'CUS002', 'BR001');
INSERT INTO RENTAL VALUES (3, TO_DATE('2025-06-10','YYYY-MM-DD'), 'Daily',  TO_DATE('2025-06-11','YYYY-MM-DD'), TO_DATE('2025-06-12','YYYY-MM-DD'), 8, 8,   'STF004', 'CUS003', 'BR002');

INSERT INTO RENTALDETAIL VALUES (1, 'CAR001', 8,   3);
INSERT INTO RENTALDETAIL VALUES (2, 'CAR002', 110, 2);
INSERT INTO RENTALDETAIL VALUES (3, 'CAR003', 160, 1);

INSERT INTO RECEIPT VALUES ('REC001', TO_DATE('2025-05-30','YYYY-MM-DD'), 21.60,  'Cash',           NULL,            1);
INSERT INTO RECEIPT VALUES ('REC002', TO_DATE('2025-06-02','YYYY-MM-DD'), 209.00, 'Online Banking', 'Sample Bank',   2);
INSERT INTO RECEIPT VALUES ('REC003', TO_DATE('2025-06-10','YYYY-MM-DD'), 160.00, 'Credit Card',    NULL,            3);

COMMIT;
