USE medicitas;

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