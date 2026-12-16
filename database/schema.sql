
CREATE DATABASE IF NOT EXISTS payvora_db
CHARACTER SET utf8mb4
COLLATE utf8mb4_unicode_ci;

USE payvora_db;

-- ==========================================
-- COUNTRIES
-- ==========================================

CREATE TABLE countries (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    iso_code CHAR(2) NOT NULL UNIQUE,
    currency_code CHAR(3) NOT NULL,
    currency_name VARCHAR(100) NOT NULL,
    timezone VARCHAR(100) NOT NULL DEFAULT 'UTC',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO countries
(name, iso_code, currency_code, currency_name, timezone)
VALUES
('Kenya', 'KE', 'KES', 'Kenyan Shilling', 'Africa/Nairobi'),
('Uganda', 'UG', 'UGX', 'Ugandan Shilling', 'Africa/Kampala'),
('Tanzania', 'TZ', 'TZS', 'Tanzanian Shilling', 'Africa/Dar_es_Salaam'),
('Rwanda', 'RW', 'RWF', 'Rwandan Franc', 'Africa/Kigali'),
('Ghana', 'GH', 'GHS', 'Ghanaian Cedi', 'Africa/Accra'),
('Nigeria', 'NG', 'NGN', 'Nigerian Naira', 'Africa/Lagos'),
('South Africa', 'ZA', 'ZAR', 'South African Rand', 'Africa/Johannesburg'),
('United Kingdom', 'GB', 'GBP', 'British Pound', 'Europe/London'),
('United States', 'US', 'USD', 'US Dollar', 'America/New_York');

-- ==========================================
-- COMPANIES
-- ==========================================

CREATE TABLE companies (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    country_id INT UNSIGNED NOT NULL,
    company_name VARCHAR(200) NOT NULL,
    slug VARCHAR(200) NOT NULL UNIQUE,
    registration_number VARCHAR(100) DEFAULT NULL,
    tax_number VARCHAR(100) DEFAULT NULL,
    email VARCHAR(190) NOT NULL,
    phone VARCHAR(50) DEFAULT NULL,
    website VARCHAR(255) DEFAULT NULL,
    address TEXT DEFAULT NULL,
    currency_code CHAR(3) NOT NULL,
    timezone VARCHAR(100) NOT NULL DEFAULT 'UTC',
    logo VARCHAR(255) DEFAULT NULL,
    status ENUM('active', 'suspended', 'pending') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT fk_companies_country
        FOREIGN KEY (country_id)
        REFERENCES countries(id)
) ENGINE=InnoDB;

-- ==========================================
-- USERS
-- ==========================================

CREATE TABLE users (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED DEFAULT NULL,
    name VARCHAR(150) NOT NULL,
    email VARCHAR(190) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,

    role ENUM(
        'platform_admin',
        'company_admin',
        'hr_manager',
        'payroll_manager',
        'employee'
    ) NOT NULL DEFAULT 'employee',

    status ENUM('active', 'inactive', 'suspended')
        NOT NULL DEFAULT 'active',

    email_verified_at DATETIME DEFAULT NULL,
    last_login DATETIME DEFAULT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_users_company (company_id),
    INDEX idx_users_role (role),

    CONSTRAINT fk_users_company
        FOREIGN KEY (company_id)
        REFERENCES companies(id)
        ON DELETE SET NULL
) ENGINE=InnoDB;

-- ==========================================
-- DEPARTMENTS
-- ==========================================

CREATE TABLE departments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    name VARCHAR(150) NOT NULL,
    description TEXT DEFAULT NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY unique_department (company_id, name),

    CONSTRAINT fk_departments_company
        FOREIGN KEY (company_id)
        REFERENCES companies(id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

-- ==========================================
-- POSITIONS
-- ==========================================

CREATE TABLE positions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT DEFAULT NULL,
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY unique_position (company_id, title),

    CONSTRAINT fk_positions_company
        FOREIGN KEY (company_id)
        REFERENCES companies(id)
        ON DELETE CASCADE
) ENGINE=InnoDB;

-- ==========================================
-- EMPLOYEES
-- ==========================================

CREATE TABLE employees (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    user_id BIGINT UNSIGNED DEFAULT NULL,
    department_id BIGINT UNSIGNED DEFAULT NULL,
    position_id BIGINT UNSIGNED DEFAULT NULL,
    country_id INT UNSIGNED NOT NULL,

    employee_number VARCHAR(100) NOT NULL,
    first_name VARCHAR(100) NOT NULL,
    middle_name VARCHAR(100) DEFAULT NULL,
    last_name VARCHAR(100) NOT NULL,

    work_email VARCHAR(190) DEFAULT NULL,
    personal_email VARCHAR(190) DEFAULT NULL,
    phone VARCHAR(50) DEFAULT NULL,

    gender ENUM('male', 'female', 'other', 'prefer_not_to_say')
        DEFAULT NULL,

    date_of_birth DATE DEFAULT NULL,
    hire_date DATE NOT NULL,
    employment_status ENUM(
        'active',
        'on_leave',
        'terminated',
        'resigned'
    ) NOT NULL DEFAULT 'active',

    address TEXT DEFAULT NULL,
    emergency_contact_name VARCHAR(150) DEFAULT NULL,
    emergency_contact_phone VARCHAR(50) DEFAULT NULL,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY unique_employee_number (company_id, employee_number),
    INDEX idx_employees_company (company_id),
    INDEX idx_employees_department (department_id),

    CONSTRAINT fk_employees_company
        FOREIGN KEY (company_id)
        REFERENCES companies(id),

    CONSTRAINT fk_employees_user
        FOREIGN KEY (user_id)
        REFERENCES users(id)
        ON DELETE SET NULL,

    CONSTRAINT fk_employees_department
        FOREIGN KEY (department_id)
        REFERENCES departments(id)
        ON DELETE SET NULL,

    CONSTRAINT fk_employees_position
        FOREIGN KEY (position_id)
        REFERENCES positions(id)
        ON DELETE SET NULL,

    CONSTRAINT fk_employees_country
        FOREIGN KEY (country_id)
        REFERENCES countries(id)
) ENGINE=InnoDB;

-- ==========================================
-- EMPLOYMENT CONTRACTS
-- ==========================================

CREATE TABLE employment_contracts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    company_id BIGINT UNSIGNED NOT NULL,
    employee_id BIGINT UNSIGNED NOT NULL,

    contract_type ENUM(
        'permanent',
        'fixed_term',
        'part_time',
        'contract',
        'internship',
        'casual'
    ) NOT NULL DEFAULT 'permanent',

    basic_salary DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    currency_code CHAR(3) NOT NULL,

    pay_frequency ENUM(
        'hourly',
        'weekly',
        'biweekly',
        'monthly',
        'annually'
    ) NOT NULL DEFAULT 'monthly',

    start_date DATE NOT NULL,
    end_date DATE DEFAULT NULL,
    status ENUM('active', 'expired', 'terminated')
        NOT NULL DEFAULT 'active',

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_contracts_employee (employee_id),
    INDEX idx_contracts_company (company_id),

    CONSTRAINT fk_contracts_company
        FOREIGN KEY (company_id)
        REFERENCES companies(id),

    CONSTRAINT fk_contracts_employee
        FOREIGN KEY (employee_id)
        REFERENCES employees(id)
) ENGINE=InnoDB;
