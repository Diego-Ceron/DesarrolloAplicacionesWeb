-- Base de datos de MediCitas, se importa desde phpMyAdmin

SET NAMES utf8mb4;

DROP DATABASE IF EXISTS medicitas;
CREATE DATABASE medicitas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE medicitas;

-- Integrante 4: catálogos de especialidades y doctores
CREATE TABLE specialties (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(80)  NOT NULL UNIQUE,
  description VARCHAR(255) NOT NULL DEFAULT '',
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE doctors (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(100) NOT NULL,
  license      VARCHAR(8)   NOT NULL UNIQUE,
  specialty_id INT NOT NULL,
  phone        CHAR(10)     NOT NULL,
  created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_doctor_specialty FOREIGN KEY (specialty_id)
    REFERENCES specialties(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- day: 0 = lunes ... 6 = domingo
CREATE TABLE availability (
  doctor_id  INT NOT NULL,
  day        TINYINT NOT NULL,
  works      TINYINT(1) NOT NULL DEFAULT 0,
  start_time TIME NOT NULL DEFAULT '09:00:00',
  end_time   TIME NOT NULL DEFAULT '14:00:00',
  PRIMARY KEY (doctor_id, day),
  CONSTRAINT fk_availability_doctor FOREIGN KEY (doctor_id)
    REFERENCES doctors(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Integrante 3: pacientes, cuentas y archivos
CREATE TABLE patients (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  first_name VARCHAR(60)  NOT NULL,
  last_name  VARCHAR(60)  NOT NULL,
  phone      CHAR(10)     NOT NULL,
  birth_date DATE         NOT NULL,
  email      VARCHAR(100) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE INDEX idx_patients_last_name ON patients(last_name);

CREATE TABLE users (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(100) NOT NULL,
  username      VARCHAR(100) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role          ENUM('admin','reception','doctor','patient') NOT NULL,
  doctor_id     INT NULL UNIQUE,
  patient_id    INT NULL UNIQUE,
  active        TINYINT(1) NOT NULL DEFAULT 1,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_user_doctor  FOREIGN KEY (doctor_id)  REFERENCES doctors(id)  ON DELETE CASCADE,
  CONSTRAINT fk_user_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Los archivos físicos se guardan en back/archivos_subidos/ con un nombre aleatorio.
CREATE TABLE files (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  patient_id    INT NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_name   CHAR(32)     NOT NULL UNIQUE,
  mime_type     VARCHAR(50)  NOT NULL,
  size          INT NOT NULL,
  uploaded_by   INT NULL,
  created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_file_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_file_user    FOREIGN KEY (uploaded_by) REFERENCES users(id)  ON DELETE SET NULL
) ENGINE=InnoDB;

-- Integrante 2: citas, historial, vista, procedimiento y trigger
CREATE TABLE appointments (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  patient_id INT NOT NULL,
  doctor_id  INT NOT NULL,
  date       DATE NOT NULL,
  time       TIME NOT NULL,
  reason     VARCHAR(250) NOT NULL,
  status     ENUM('pending','arrived','attended','missed','cancelled') NOT NULL DEFAULT 'pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_appointment_patient FOREIGN KEY (patient_id) REFERENCES patients(id) ON DELETE CASCADE,
  CONSTRAINT fk_appointment_doctor  FOREIGN KEY (doctor_id)  REFERENCES doctors(id)  ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Índices para las búsquedas más comunes: citas de un doctor en un día y citas de un paciente
CREATE INDEX idx_appointments_doctor_date  ON appointments(doctor_id, date, time);
CREATE INDEX idx_appointments_patient_date ON appointments(patient_id, date);

-- Historial de cambios de estado (lo llena el trigger, PHP no escribe aquí)
CREATE TABLE appointment_history (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  appointment_id INT NOT NULL,
  old_status     ENUM('pending','arrived','attended','missed','cancelled') NOT NULL,
  new_status     ENUM('pending','arrived','attended','missed','cancelled') NOT NULL,
  changed_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_history_appointment FOREIGN KEY (appointment_id) REFERENCES appointments(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Vista: junta la cita con el nombre del paciente, del doctor y de la especialidad
CREATE VIEW vw_appointments AS
SELECT a.id, a.patient_id, a.doctor_id, a.date, a.time, a.reason, a.status,
       CONCAT(p.first_name, ' ', p.last_name) AS patient_name,
       p.phone AS patient_phone,
       d.name  AS doctor_name,
       s.name  AS specialty_name
FROM appointments a
JOIN patients p    ON p.id = a.patient_id
JOIN doctors d     ON d.id = a.doctor_id
JOIN specialties s ON s.id = d.specialty_id;

DELIMITER $$

-- Procedimiento: horas ocupadas de un doctor en una fecha (las canceladas no cuentan)
CREATE PROCEDURE sp_doctor_busy_times(IN p_doctor_id INT, IN p_date DATE)
BEGIN
  SELECT id, TIME_FORMAT(time, '%H:%i') AS time
  FROM appointments
  WHERE doctor_id = p_doctor_id AND date = p_date AND status <> 'cancelled'
  ORDER BY time;
END$$

-- Trigger: cada vez que cambia el estado de una cita se anota en el historial
CREATE TRIGGER trg_appointment_status
AFTER UPDATE ON appointments
FOR EACH ROW
BEGIN
  IF OLD.status <> NEW.status THEN
    INSERT INTO appointment_history (appointment_id, old_status, new_status)
    VALUES (OLD.id, OLD.status, NEW.status);
  END IF;
END$$

DELIMITER ;

-- Integrante 1: usuario de la aplicación con permisos mínimos (no usar root)
CREATE USER IF NOT EXISTS 'medicitas_app'@'localhost' IDENTIFIED BY 'Medicitas2026!';
GRANT SELECT, INSERT, UPDATE, DELETE, EXECUTE ON medicitas.* TO 'medicitas_app'@'localhost';
FLUSH PRIVILEGES;

-- Integrante 1: datos de prueba (contraseñas: admin123, recep123, doctor123, paciente123)
INSERT INTO specialties (name, description) VALUES
  ('Medicina general', 'Consulta y seguimiento de padecimientos comunes.'),
  ('Pediatría',        'Atención médica de bebés, niños y adolescentes.'),
  ('Cardiología',      'Diagnóstico y tratamiento del corazón.'),
  ('Dermatología',     'Cuidado de la piel, el cabello y las uñas.');

INSERT INTO doctors (name, license, specialty_id, phone) VALUES
  ('Laura Méndez Ríos',    '7845123', 1, '5512345678'),
  ('Jorge Castillo Peña',  '8523641', 2, '5523456789'),
  ('Ana Sofía Herrera',    '9632587', 3, '5534567890'),
  ('Ricardo Pacheco Díaz', '7412589', 3, '5545678901');

-- Lunes a viernes de 9:00 a 14:00 para todos
INSERT INTO availability (doctor_id, day, works, start_time, end_time)
SELECT d.id, n.day, IF(n.day < 5, 1, 0), '09:00:00', '14:00:00'
FROM doctors d
CROSS JOIN (SELECT 0 AS day UNION SELECT 1 UNION SELECT 2 UNION SELECT 3
            UNION SELECT 4 UNION SELECT 5 UNION SELECT 6) n;

INSERT INTO patients (first_name, last_name, phone, birth_date, email) VALUES
  ('Carlos',   'Ramírez López', '5511122233', '1985-03-14', 'carlos@correo.com'),
  ('Fernanda', 'Gómez Torres',  '5522233344', '1992-07-22', 'fer@correo.com'),
  ('Luis',     'Martínez Vega', '5533344455', '1978-11-05', 'luis@correo.com');

INSERT INTO users (name, username, password_hash, role, doctor_id, patient_id) VALUES
  ('Administrador',     'admin',     '$2y$10$d0kge8iS5HBovO1eklfGFuIkXlvcc96nYI3wbThppfbd2JRL02Ihi', 'admin',     NULL, NULL),
  ('Recepción',         'recepcion', '$2y$10$ufQnuM34KR9dAUDqAtX1g.xEqIQv/vCX6gBQ4CxWaLSNI7K.193wK', 'reception', NULL, NULL),
  ('Dra. Laura Méndez', 'dr.mendez', '$2y$10$nClZwdOyQiOBAdo9qe/zWe6ZvjDhwObGe8HuU.GxqgF14sFzHAz1G', 'doctor',    1,    NULL),
  ('Carlos Ramírez',    'carlos@correo.com', '$2y$10$JOT3v5jAUPab7UHQfqIewutppmxIKp3IVFqGpBzH6TCpUvOn8TnoG', 'patient', NULL, 1);

INSERT INTO appointments (patient_id, doctor_id, date, time, reason, status) VALUES
  (1, 1, CURDATE() - INTERVAL 7 DAY, '09:00', 'Revisión general', 'attended'),
  (1, 1, CURDATE() + INTERVAL 2 DAY, '10:00', 'Resultados de laboratorio', 'pending'),
  (3, 3, CURDATE(),                  '11:00', 'Seguimiento de hipertensión', 'pending'),
  (2, 2, CURDATE() + INTERVAL 3 DAY, '12:00', 'Consulta de rutina', 'pending');
