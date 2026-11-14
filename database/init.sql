-- =============================================================
-- Script d'initialisation – Base de données NFV
-- Ce script est exécuté automatiquement au premier démarrage
-- du conteneur MariaDB.
-- =============================================================

-- Créer la base de données si elle n'existe pas déjà
CREATE DATABASE IF NOT EXISTS nfv_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE nfv_db;

-- ─── Table des utilisateurs ───────────────────────────────────
CREATE TABLE IF NOT EXISTS users (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    name       VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ─── Données initiales ────────────────────────────────────────
-- Insérer uniquement si la table est vide
INSERT INTO users (name)
SELECT name FROM (
    SELECT 'Oussama' AS name UNION ALL
    SELECT 'Ahmed'           UNION ALL
    SELECT 'Youssef'         UNION ALL
    SELECT 'Fatima'          UNION ALL
    SELECT 'Mariam'
) AS tmp
WHERE NOT EXISTS (SELECT 1 FROM users LIMIT 1);
