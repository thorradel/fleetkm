-- Desactivation temporaire des clés etrangeres pour eviter les problemes d'ordre d'insertion
SET FOREIGN_KEY_CHECKS = 0;

-- Vidage des tables avant insertion (pour pouvoir re-exécuter le script sans doublons)
DELETE FROM alerts;
DELETE FROM mileage_readings;
DELETE FROM reading_list_vehicles;
DELETE FROM reading_lists;
DELETE FROM vehicles;
DELETE FROM vehicle_models;
DELETE FROM users;
DELETE FROM departments;

SET FOREIGN_KEY_CHECKS = 1;

-- ==========================================
-- 1. DEPARTMENTS (Services d'une grande entreprise)
-- ==========================================
INSERT INTO departments (id, name) VALUES
(1, 'Direction Générale (HQ)'),
(2, 'Logistique, Transport & Approvisionnements'),
(3, 'Maintenance Technique & Flotte'),
(4, 'Ressources Humaines & Services Généraux'),
(5, 'Direction Commerciale & Ventes'),
(6, 'Exploitation Nord'),
(7, 'Exploitation Sud-Ouest'),
(8, 'Exploitation Est');

-- ==========================================
-- 2. USERS (Utilisateurs de la grande entreprise)
-- Tous les utilisateurs ont le mot de passe : password123
-- Le hash ci-dessous correspond à 'password123'
-- ==========================================
INSERT INTO users (id, username, password_hash, role, department_id) VALUES
-- Administrateurs
(1, 'admin1', '$2y$10$e0xVzY6Dbb.Z.0cE5sW64.zHq6qfNq4yT74tQ04Qz9e3.g5OqXz5q', 'admin', 1),
(2, 'admin_global', '$2y$10$e0xVzY6Dbb.Z.0cE5sW64.zHq6qfNq4yT74tQ04Qz9e3.g5OqXz5q', 'admin', 3),
-- Managers de service
(3, 'manager_log', '$2y$10$e0xVzY6Dbb.Z.0cE5sW64.zHq6qfNq4yT74tQ04Qz9e3.g5OqXz5q', 'manager', 2),
(4, 'manager_maint', '$2y$10$e0xVzY6Dbb.Z.0cE5sW64.zHq6qfNq4yT74tQ04Qz9e3.g5OqXz5q', 'manager', 3),
(5, 'manager_sales', '$2y$10$e0xVzY6Dbb.Z.0cE5sW64.zHq6qfNq4yT74tQ04Qz9e3.g5OqXz5q', 'manager', 5),
(6, 'manager_nord', '$2y$10$e0xVzY6Dbb.Z.0cE5sW64.zHq6qfNq4yT74tQ04Qz9e3.g5OqXz5q', 'manager', 6),
-- Agents de terrain (Logistique / Chauffeurs)
(7, 'agent_log1', '$2y$10$e0xVzY6Dbb.Z.0cE5sW64.zHq6qfNq4yT74tQ04Qz9e3.g5OqXz5q', 'agent', 2),
(8, 'agent_log2', '$2y$10$e0xVzY6Dbb.Z.0cE5sW64.zHq6qfNq4yT74tQ04Qz9e3.g5OqXz5q', 'agent', 2),
(9, 'agent_log3', '$2y$10$e0xVzY6Dbb.Z.0cE5sW64.zHq6qfNq4yT74tQ04Qz9e3.g5OqXz5q', 'agent', 2),
-- Agents de terrain (Exploitation Régionale)
(10, 'agent_nord1', '$2y$10$e0xVzY6Dbb.Z.0cE5sW64.zHq6qfNq4yT74tQ04Qz9e3.g5OqXz5q', 'agent', 6),
(11, 'agent_nord2', '$2y$10$e0xVzY6Dbb.Z.0cE5sW64.zHq6qfNq4yT74tQ04Qz9e3.g5OqXz5q', 'agent', 6),
(12, 'agent_sud1', '$2y$10$e0xVzY6Dbb.Z.0cE5sW64.zHq6qfNq4yT74tQ04Qz9e3.g5OqXz5q', 'agent', 7),
(13, 'agent_sud2', '$2y$10$e0xVzY6Dbb.Z.0cE5sW64.zHq6qfNq4yT74tQ04Qz9e3.g5OqXz5q', 'agent', 7),
(14, 'agent_est1', '$2y$10$e0xVzY6Dbb.Z.0cE5sW64.zHq6qfNq4yT74tQ04Qz9e3.g5OqXz5q', 'agent', 8),
-- Agent de Maintenance
(15, 'mecanicien_chef', '$2y$10$e0xVzY6Dbb.Z.0cE5sW64.zHq6qfNq4yT74tQ04Qz9e3.g5OqXz5q', 'agent', 3);

-- ==========================================
-- 3. VEHICLE MODELS (Modèles représentatifs d'un grand parc)
-- ==========================================
INSERT INTO vehicle_models (id, brand, model_name) VALUES
(1, 'Renault', 'Clio 5'),
(2, 'Peugeot', '208 II'),
(3, 'Citroen', 'Berlingo Van'),
(4, 'Toyota', 'Hilux Double Cab'),
(5, 'Iveco', 'Daily 35S16'),
(6, 'Renault', 'Master L2H2'),
(7, 'Peugeot', '3008'),
(8, 'Toyota', 'Yaris Hybrid'),
(9, 'Renault', 'Zoe (Electrique)'),
(10, 'Mercedes', 'Sprinter'),
(11, 'Citroen', 'C4 Business'),
(12, 'Dacia', 'Duster Commercial');

-- ==========================================
-- 4. VEHICLES (Parc automobile - 30 véhicules)
-- ==========================================
INSERT INTO vehicles (id, plate, plate_normalized, model_id, type_vehicule, current_mileage, last_reading_date, status) VALUES
-- Voitures de fonction / Commerciales (Renault Clio / Peugeot 208)
(1, 'AA-123-AA', 'AA123AA', 1, 'voiture', 45200, '2026-07-10 10:00:00', 'active'),
(2, 'BB-456-BB', 'BB456BB', 2, 'voiture', 120500, '2026-07-11 08:30:00', 'active'),
(3, 'FC-902-LK', 'FC902LK', 1, 'voiture', 15800, '2026-07-14 16:30:00', 'active'),
(4, 'EZ-482-PM', 'EZ482PM', 2, 'voiture', 98450, '2026-07-15 08:00:00', 'active'),
(5, 'GH-102-DF', 'GH102DF', 8, 'voiture', 32100, '2026-07-15 17:15:00', 'active'),
(6, 'GH-304-TY', 'GH304TY', 8, 'voiture', 28400, '2026-07-14 11:30:00', 'active'),
(7, 'JK-509-RT', 'JK509RT', 9, 'voiture', 8900, '2026-07-13 14:00:00', 'active'),
(8, 'LM-702-PO', 'LM702PO', 9, 'voiture', 24100, '2026-07-12 10:30:00', 'active'),
(9, 'NB-192-VC', 'NB192VC', 11, 'voiture', 142000, '2026-07-09 09:00:00', 'active'),
(10, 'QS-872-PL', 'QS872PL', 11, 'voiture', 167300, '2026-07-08 14:00:00', 'active'),
(11, 'WX-456-CV', 'WX456CV', 12, 'voiture', 74200, '2026-07-15 15:45:00', 'active'),
(12, 'TR-982-HG', 'TR982HG', 12, 'voiture', 81100, '2026-07-13 09:30:00', 'active'),

-- SUV & Pickups (Toyota Hilux / Dacia Duster)
(13, 'DD-012-DD', 'DD012DD', 4, 'pickup', 154000, '2026-07-09 17:00:00', 'active'),
(14, 'ZA-981-ER', 'ZA981ER', 4, 'pickup', 62300, '2026-07-12 11:15:00', 'active'),
(15, 'RT-403-XC', 'RT403XC', 7, 'voiture', 54900, '2026-07-14 15:00:00', 'active'),
(16, 'PL-871-KM', 'PL871KM', 7, 'voiture', 112000, '2026-07-11 12:00:00', 'maintenance'),

-- Utilitaires Légers (Citroen Berlingo)
(17, 'CC-789-CC', 'CC789CC', 3, 'utility', 87400, '2026-07-12 14:15:00', 'active'),
(18, 'BV-981-OI', 'BV981OI', 3, 'utility', 110900, '2026-07-14 10:20:00', 'active'),
(19, 'FG-409-KL', 'FG409KL', 3, 'utility', 43200, '2026-07-15 11:40:00', 'active'),
(20, 'CV-882-FG', 'CV882FG', 3, 'utility', 156900, '2026-07-01 10:00:00', 'inactive'),

-- Grands Fourgons & Camions (Iveco Daily / Renault Master / Mercedes Sprinter)
(21, 'EE-345-EE', 'EE345EE', 5, 'camion', 210200, '2026-07-13 11:00:00', 'maintenance'),
(22, 'TH-902-OP', 'TH902OP', 5, 'camion', 189400, '2026-07-11 16:30:00', 'active'),
(23, 'FF-678-FF', 'FF678FF', 6, 'utility', 65900, '2026-07-14 09:45:00', 'active'),
(24, 'ER-290-CV', 'ER290CV', 6, 'utility', 134500, '2026-07-12 08:30:00', 'active'),
(25, 'UY-781-QW', 'UY781QW', 10, 'utility', 98100, '2026-07-14 13:10:00', 'active'),
(26, 'IO-992-AZ', 'IO992AZ', 10, 'utility', 265000, '2026-07-10 15:40:00', 'active'),
(27, 'HG-882-TR', 'HG882TR', 10, 'utility', 14500, '2026-07-13 14:50:00', 'active'),

-- Autres types de véhicules (Bus & Utility de réserve)
(28, 'KL-903-YU', 'KL903YU', 5, 'bus', 312000, '2026-07-09 10:15:00', 'active'),
(29, 'CV-109-BN', 'CV109BN', 6, 'camion', 287000, '2026-07-11 11:00:00', 'maintenance'),
(30, 'XC-882-DF', 'XC882DF', 3, 'utility', 198000, '2026-07-05 10:00:00', 'inactive');

-- ==========================================
-- 5. READING LISTS (Listes de Relevés régulières par secteur)
-- ==========================================
INSERT INTO reading_lists (id, title, assigned_to_agent_id, status, created_at) VALUES
(1, 'Tournée Logistique Centre (Quotidien)', 7, 'pending', '2026-07-15 08:00:00'),
(2, 'Contrôle Utilitaires Régionaux', 8, 'completed', '2026-07-14 09:00:00'),
(3, 'Véhicules Flotte HQ - Direction', 9, 'pending', '2026-07-16 08:30:00'),
(4, 'Secteur Nord - Relais Distri', 10, 'pending', '2026-07-15 07:30:00'),
(5, 'Secteur Sud-Ouest - Agences', 12, 'completed', '2026-07-13 08:00:00'),
(6, 'Région Est - Véhicules Techniques', 14, 'pending', '2026-07-16 09:00:00');

-- ==========================================
-- 6. READING LIST VEHICLES (Associations véhicules <=> listes)
-- ==========================================
INSERT INTO reading_list_vehicles (reading_list_id, vehicle_id) VALUES
-- Liste 1 : Tournée Logistique Centre (Véhicules 1, 2, 17, 18)
(1, 1), (1, 2), (1, 17), (1, 18),
-- Liste 2 : Contrôle Utilitaires Régionaux (Véhicules 19, 23, 24, 25)
(2, 19), (2, 23), (2, 24), (2, 25),
-- Liste 3 : Véhicules Flotte HQ (Véhicules 5, 6, 7, 8)
(3, 5), (3, 6), (3, 7), (3, 8),
-- Liste 4 : Secteur Nord (Véhicules 13, 14, 21, 22)
(4, 13), (4, 14), (4, 21), (4, 22),
-- Liste 5 : Secteur Sud-Ouest (Véhicules 3, 4, 15, 16)
(5, 3), (5, 4), (5, 15), (5, 16),
-- Liste 6 : Région Est (Véhicules 9, 10, 26, 27)
(6, 9), (6, 10), (6, 26), (6, 27);

-- ==========================================
-- 7. MILEAGE READINGS (Historique des Relevés - Évolution)
-- ==========================================
INSERT INTO mileage_readings (id, vehicle_id, agent_id, mileage_value, reading_date, photo_path, status) VALUES
-- Véhicule 1 (Clio 5)
(1, 1, 7, 43900, '2026-05-10 10:00:00', NULL, 'validated'),
(2, 1, 7, 44500, '2026-06-10 10:00:00', NULL, 'validated'),
(3, 1, 7, 45200, '2026-07-10 10:00:00', NULL, 'validated'),

-- Véhicule 2 (208)
(4, 2, 7, 115000, '2026-05-11 08:30:00', NULL, 'validated'),
(5, 2, 7, 118200, '2026-06-11 08:30:00', NULL, 'validated'),
(6, 2, 7, 120500, '2026-07-11 08:30:00', NULL, 'validated'),

-- Véhicule 3 (Clio 5)
(7, 3, 12, 10200, '2026-05-14 16:30:00', NULL, 'validated'),
(8, 3, 12, 12400, '2026-06-14 16:30:00', NULL, 'validated'),
(9, 3, 12, 15800, '2026-07-14 16:30:00', NULL, 'validated'),

-- Véhicule 5 (Yaris)
(10, 5, 9, 29000, '2026-05-15 17:15:00', NULL, 'validated'),
(11, 5, 9, 30500, '2026-06-15 17:15:00', NULL, 'validated'),
(12, 5, 9, 32100, '2026-07-15 17:15:00', NULL, 'validated'),

-- Véhicule 13 (Hilux)
(13, 13, 10, 151200, '2026-05-09 17:00:00', NULL, 'validated'),
(14, 13, 10, 152900, '2026-06-09 17:00:00', NULL, 'validated'),
(15, 13, 10, 154000, '2026-07-09 17:00:00', NULL, 'validated'),

-- Véhicule 21 (Iveco - en maintenance)
(16, 21, 10, 207500, '2026-05-13 11:00:00', NULL, 'validated'),
(17, 21, 10, 209100, '2026-06-13 11:00:00', NULL, 'validated'),
(18, 21, 10, 210200, '2026-07-13 11:00:00', NULL, 'validated'),

-- Erreurs / Anomalies de saisie pour tester l'application (Rejetées)
(19, 14, 10, 50000, '2026-07-12 11:15:00', NULL, 'rejected'), -- kilométrage inférieur
(20, 22, 10, 18940, '2026-07-11 16:30:00', NULL, 'rejected');  -- faute de frappe (oublie d'un 0)

-- ==========================================
-- 8. ALERTS (Historique des alertes)
-- ==========================================
INSERT INTO alerts (id, vehicle_id, type_alert, description, created_at, resolved) VALUES
(1, 14, 'incoherence', 'Kilométrage saisi (50000) inférieur au kilométrage précédent (62300) pour le véhicule ZA-981-ER.', '2026-07-12 11:16:00', 0),
(2, 22, 'incoherence', 'Kilométrage anormalement bas saisi (18940) par rapport au kilométrage courant (189400) pour le véhicule TH-902-OP.', '2026-07-11 16:31:00', 0),
(3, 21, 'maintenance', 'Entretien critique dépassé (210 200 km) pour le porteur Iveco Daily (EE-345-EE). Révision requise.', '2026-07-13 11:05:00', 0),
(4, 28, 'maintenance', 'Alerte maintenance automatique : kilométrage de 312 000 km atteint pour le véhicule commercial KL-903-YU.', '2026-07-09 10:20:00', 0),
(5, 9, 'missing_reading', 'Aucun relevé de kilométrage soumis pour le véhicule Citroen C4 (NB-192-VC) depuis plus de 30 jours.', '2026-07-16 00:00:00', 0);
