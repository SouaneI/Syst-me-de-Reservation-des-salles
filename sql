-- Base de données pour le système de réservation de salles
CREATE DATABASE IF NOT EXISTS room_reservation_system CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

USE room_reservation_system;

-- Table des utilisateurs
CREATE TABLE IF NOT EXISTS users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    first_name VARCHAR(50) NOT NULL,
    last_name VARCHAR(50) NOT NULL,
    role ENUM('client', 'admin') DEFAULT 'client',
    status ENUM('active', 'inactive') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Table des salles
CREATE TABLE IF NOT EXISTS rooms (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    floor VARCHAR(50),
    capacity INT NOT NULL,
    status ENUM(
        'active',
        'inactive',
        'maintenance'
    ) DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Table des équipements
CREATE TABLE IF NOT EXISTS equipment (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    status ENUM(
        'active',
        'inactive',
        'maintenance'
    ) DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Table de liaison salle-équipement
CREATE TABLE IF NOT EXISTS room_equipment (
    id INT PRIMARY KEY AUTO_INCREMENT,
    room_id INT NOT NULL,
    equipment_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (room_id) REFERENCES rooms (id) ON DELETE CASCADE,
    FOREIGN KEY (equipment_id) REFERENCES equipment (id) ON DELETE CASCADE,
    UNIQUE KEY unique_room_equipment (room_id, equipment_id)
);

-- Table des réservations
CREATE TABLE IF NOT EXISTS reservations (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    room_id INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    description TEXT,
    reservation_date DATE NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    participants TEXT,
    status ENUM(
        'pending',
        'confirmed',
        'cancelled'
    ) DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    FOREIGN KEY (room_id) REFERENCES rooms (id) ON DELETE CASCADE
);

-- Ajouter les colonnes manquantes à la table reservations si elles n'existent pas
ALTER TABLE reservations
ADD COLUMN IF NOT EXISTS confirmed_at DATETIME DEFAULT NULL,
ADD COLUMN IF NOT EXISTS confirmed_by INT DEFAULT NULL,
ADD COLUMN IF NOT EXISTS cancelled_at DATETIME DEFAULT NULL,
ADD COLUMN IF NOT EXISTS cancelled_by INT DEFAULT NULL,
ADD COLUMN IF NOT EXISTS cancel_reason TEXT DEFAULT NULL;

-- Créer la table notifications si elle n'existe pas
CREATE TABLE IF NOT EXISTS notifications (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    type ENUM(
        'info',
        'success',
        'warning',
        'error'
    ) DEFAULT 'info',
    is_read BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
);

-- Insérer quelques équipements de base
INSERT IGNORE INTO
    equipment (name, description)
VALUES (
        'Projecteur',
        'Projecteur haute définition'
    ),
    (
        'Écran',
        'Écran de projection'
    ),
    (
        'Tableau blanc',
        'Tableau blanc effaçable'
    ),
    (
        'Système audio',
        'Système de sonorisation'
    ),
    (
        'WiFi',
        'Connexion WiFi haut débit'
    ),
    (
        'Climatisation',
        'Système de climatisation'
    ),
    (
        'Téléphone',
        'Téléphone de conférence'
    ),
    (
        'Ordinateur',
        'Ordinateur fixe'
    );

-- Créer un utilisateur admin par défaut (mot de passe: admin123)
INSERT IGNORE INTO
    users (
        username,
        email,
        password,
        first_name,
        last_name,
        role,
        status
    )
VALUES (
        'admin',
        'admin@roomreserve.com',
        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
        'Admin',
        'System',
        'admin',
        'active'
    );

-- Données de test : salles
INSERT INTO
    rooms (
        name,
        description,
        floor,
        capacity
    )
VALUES (
        'Salle de conférence A',
        'Grande salle de conférence avec vue',
        'Rez-de-chaussée',
        20
    ),
    (
        'Salle de réunion B',
        'Salle de réunion équipée',
        '1er étage',
        8
    ),
    (
        'Salle de formation',
        'Salle de formation modulable',
        '2ème étage',
        15
    ),
    (
        'Salle de direction',
        'Salle de direction privée',
        '1er étage',
        6
    ),
    (
        'Salle de conférence C',
        'Salle de conférence moderne',
        'Rez-de-chaussée',
        25
    ),
    (
        'Salle de réunion D',
        'Petite salle de réunion',
        '2ème étage',
        10
    );

-- Données de test : liaisons salle/équipement
INSERT INTO
    room_equipment (room_id, equipment_id)
VALUES (1, 1),
    (1, 2),
    (1, 5),
    (2, 2),
    (2, 4),
    (3, 1),
    (3, 2),
    (3, 6),
    (4, 3),
    (4, 4),
    (5, 1),
    (5, 5),
    (6, 2);
-- Créer un utilisateur admin par défaut (mot de passe: admin123)
INSERT IGNORE INTO
    users (
        username,
        email,
        password,
        first_name,
        last_name,
        role,
        status
    )
VALUES (
        'admin',
        'admin@roomreserve.com',
        '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
        'Admin',
        'System',
        'admin',
        'active'
    );

-- Mettre à jour les réservations existantes pour avoir un statut par défaut
UPDATE reservations
SET
    status = 'confirmed'
WHERE
    status IS NULL
    OR status = '';

-- Ajouter des index pour améliorer les performances
CREATE INDEX IF NOT EXISTS idx_reservations_status ON reservations (status);

CREATE INDEX IF NOT EXISTS idx_reservations_date ON reservations (reservation_date);

CREATE INDEX IF NOT EXISTS idx_reservations_user ON reservations (user_id);

CREATE INDEX IF NOT EXISTS idx_reservations_room ON reservations (room_id);

CREATE INDEX IF NOT EXISTS idx_users_role ON users (role);

CREATE INDEX IF NOT EXISTS idx_users_status ON users (status);

CREATE INDEX IF NOT EXISTS idx_rooms_status ON rooms (status);

CREATE INDEX IF NOT EXISTS idx_notifications_user ON notifications (user_id);

CREATE INDEX IF NOT EXISTS idx_notifications_read ON notifications (is_read);