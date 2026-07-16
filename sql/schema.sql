CREATE TABLE departments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE
);

CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'manager', 'agent') NOT NULL DEFAULT 'agent',
    department_id INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    remember_token VARCHAR(255) NULL,
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
);


CREATE TABLE vehicle_models (
    id INT AUTO_INCREMENT PRIMARY KEY,
    brand VARCHAR(50) NOT NULL,
    model_name VARCHAR(50) NOT NULL,
    CONSTRAINT unique_model UNIQUE (brand, model_name)
);

CREATE TABLE vehicles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    plate VARCHAR(15) NOT NULL UNIQUE,
    plate_normalized VARCHAR(15) NOT NULL UNIQUE,
    model_id INT NOT NULL,
    department_id INT NULL,
    type_vehicule ENUM('voiture', 'pickup', 'camion', 'bus', 'minibus', 'utility', 'other') DEFAULT 'voiture',
    current_mileage INT NOT NULL DEFAULT 0,
    last_reading_date DATETIME NULL,
    status ENUM('active', 'maintenance', 'inactive') DEFAULT 'active',
    FOREIGN KEY (model_id) REFERENCES vehicle_models(id),
    FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
);

CREATE TABLE reading_lists (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(100) NOT NULL,
    assigned_to_agent_id INT,
    status ENUM('pending', 'completed') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (assigned_to_agent_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE reading_list_vehicles (
    reading_list_id INT NOT NULL,
    vehicle_id INT NOT NULL,
    PRIMARY KEY (reading_list_id, vehicle_id),
    FOREIGN KEY (reading_list_id) REFERENCES reading_lists(id) ON DELETE CASCADE,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE
);

CREATE TABLE mileage_readings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT NOT NULL,
    agent_id INT NOT NULL,
    mileage_value INT NOT NULL,
    reading_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    photo_path VARCHAR(255) NULL,
    status ENUM('pending', 'validated', 'rejected') DEFAULT 'validated',
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
    FOREIGN KEY (agent_id) REFERENCES users(id)
);

CREATE TABLE alerts (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT NOT NULL,
    type_alert ENUM('incoherence', 'missing_reading', 'maintenance') NOT NULL,
    description TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    resolved TINYINT(1) DEFAULT 0,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE
);