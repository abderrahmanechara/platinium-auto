-- Pack integration : galerie puis paiements des supplements. Aucun effacement de donnees.
USE platinium_auto;

CREATE TABLE IF NOT EXISTS photos_vehicules (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    vehicule_id INT UNSIGNED NOT NULL,
    chemin VARCHAR(255) NOT NULL UNIQUE,
    legende VARCHAR(255) NULL,
    ordre INT UNSIGNED NOT NULL DEFAULT 0,
    date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT fk_photos_vehicules_vehicule
        FOREIGN KEY (vehicule_id) REFERENCES vehicules(id)
        ON DELETE RESTRICT,

    INDEX idx_photos_vehicules_ordre (vehicule_id, ordre, id)
) ENGINE = InnoDB;

USE platinium_auto;
CREATE TABLE IF NOT EXISTS paiements_supplements (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT UNSIGNED NOT NULL,
    reference_interne VARCHAR(100) NOT NULL UNIQUE,
    montant DECIMAL(12,2) NOT NULL,
    statut ENUM('en_attente','reussi','echoue','annule') NOT NULL DEFAULT 'en_attente',
    mode_test BOOLEAN NOT NULL DEFAULT TRUE,
    date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_paiement DATETIME NULL,
    reservation_reglee INT UNSIGNED GENERATED ALWAYS AS
        (CASE WHEN statut = 'reussi' THEN reservation_id ELSE NULL END) STORED,
    CONSTRAINT fk_supplements_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE RESTRICT,
    CONSTRAINT uq_supplements_reglee UNIQUE (reservation_reglee),
    CONSTRAINT chk_supplements_montant CHECK (montant > 0),
    CONSTRAINT chk_supplements_simulation CHECK (mode_test = 1),
    CONSTRAINT chk_supplements_date CHECK
        ((statut = 'reussi' AND date_paiement IS NOT NULL) OR (statut <> 'reussi' AND date_paiement IS NULL)),
    INDEX idx_supplements_reservation (reservation_id, id)
) ENGINE = InnoDB;

-- Donnees de demonstration : ajouts uniquement, sans ecraser les voitures existantes.
-- Données fictives de démonstration. Exécuter après 04_galerie_vehicules.sql.
SET NAMES utf8mb4;
USE platinium_auto;
START TRANSACTION;
INSERT INTO categories (nom) SELECT 'SUV' WHERE NOT EXISTS (SELECT 1 FROM categories WHERE nom = 'SUV');
INSERT INTO categories (nom) SELECT 'Berline' WHERE NOT EXISTS (SELECT 1 FROM categories WHERE nom = 'Berline');
INSERT INTO categories (nom) SELECT 'Coupé' WHERE NOT EXISTS (SELECT 1 FROM categories WHERE nom = 'Coupé');
INSERT INTO categories (nom) SELECT 'Break' WHERE NOT EXISTS (SELECT 1 FROM categories WHERE nom = 'Break');
INSERT INTO categories (nom) SELECT 'Cabriolet' WHERE NOT EXISTS (SELECT 1 FROM categories WHERE nom = 'Cabriolet');

-- Mercedes-AMG Classe G 63
INSERT INTO vehicules (categorie_id, marque, modele, immatriculation, transmission, carburant, nombre_places, kilometrage, prix_24h, prix_12h, photo, description, actif)
SELECT c.id, 'Mercedes-AMG', 'Classe G 63', 'DEMO-G63', 'automatique', 'essence', 5, 20000, 3200, 1800, 'assets/images/vehicules/800174a1dc3cf49646719e4417aea2e91ee7e0ba.jpg', 'Un SUV au caractère affirmé, pour profiter d’une conduite confortable et d’une présence remarquable. Année : 2021. Couleur : noir. Véhicule de démonstration ; photo illustrative générée par IA.', 1 FROM categories c
WHERE c.nom = 'SUV' AND NOT EXISTS (SELECT 1 FROM vehicules WHERE immatriculation = 'DEMO-G63');
INSERT INTO photos_vehicules (vehicule_id, chemin, legende, ordre)
SELECT v.id, 'assets/images/vehicules/800174a1dc3cf49646719e4417aea2e91ee7e0ba.jpg', 'Mercedes-AMG Classe G 63 — vue extérieure', 0
FROM vehicules v WHERE v.immatriculation = 'DEMO-G63' AND v.photo = 'assets/images/vehicules/800174a1dc3cf49646719e4417aea2e91ee7e0ba.jpg'
AND NOT EXISTS (SELECT 1 FROM photos_vehicules WHERE chemin = 'assets/images/vehicules/800174a1dc3cf49646719e4417aea2e91ee7e0ba.jpg');

-- Mercedes-Benz Classe E 220 d
INSERT INTO vehicules (categorie_id, marque, modele, immatriculation, transmission, carburant, nombre_places, kilometrage, prix_24h, prix_12h, photo, description, actif)
SELECT c.id, 'Mercedes-Benz', 'Classe E 220 d', 'DEMO-E220', 'automatique', 'diesel', 5, 32000, 1000, 600, 'assets/images/vehicules/2e9706fbaf5afbadd880fea70bc1432bcda50b88.jpg', 'Une berline élégante et accueillante, adaptée aux déplacements professionnels et aux longs trajets. Année : 2021. Couleur : argent. Véhicule de démonstration ; photo illustrative générée par IA.', 1 FROM categories c
WHERE c.nom = 'Berline' AND NOT EXISTS (SELECT 1 FROM vehicules WHERE immatriculation = 'DEMO-E220');
INSERT INTO photos_vehicules (vehicule_id, chemin, legende, ordre)
SELECT v.id, 'assets/images/vehicules/2e9706fbaf5afbadd880fea70bc1432bcda50b88.jpg', 'Mercedes-Benz Classe E 220 d — vue extérieure', 0
FROM vehicules v WHERE v.immatriculation = 'DEMO-E220' AND v.photo = 'assets/images/vehicules/2e9706fbaf5afbadd880fea70bc1432bcda50b88.jpg'
AND NOT EXISTS (SELECT 1 FROM photos_vehicules WHERE chemin = 'assets/images/vehicules/2e9706fbaf5afbadd880fea70bc1432bcda50b88.jpg');

-- Mercedes-Benz GLC 300
INSERT INTO vehicules (categorie_id, marque, modele, immatriculation, transmission, carburant, nombre_places, kilometrage, prix_24h, prix_12h, photo, description, actif)
SELECT c.id, 'Mercedes-Benz', 'GLC 300', 'DEMO-GLC', 'automatique', 'essence', 5, 26000, 1400, 800, 'assets/images/vehicules/acd69036432587f5f787e77d966c2c24e67a6a5b.jpg', 'Un SUV polyvalent qui associe une silhouette élégante et un habitacle confortable pour vos escapades. Année : 2021. Couleur : blanc. Véhicule de démonstration ; photo illustrative générée par IA.', 1 FROM categories c
WHERE c.nom = 'SUV' AND NOT EXISTS (SELECT 1 FROM vehicules WHERE immatriculation = 'DEMO-GLC');
INSERT INTO photos_vehicules (vehicule_id, chemin, legende, ordre)
SELECT v.id, 'assets/images/vehicules/acd69036432587f5f787e77d966c2c24e67a6a5b.jpg', 'Mercedes-Benz GLC 300 — vue extérieure', 0
FROM vehicules v WHERE v.immatriculation = 'DEMO-GLC' AND v.photo = 'assets/images/vehicules/acd69036432587f5f787e77d966c2c24e67a6a5b.jpg'
AND NOT EXISTS (SELECT 1 FROM photos_vehicules WHERE chemin = 'assets/images/vehicules/acd69036432587f5f787e77d966c2c24e67a6a5b.jpg');

-- Porsche 911 Carrera
INSERT INTO vehicules (categorie_id, marque, modele, immatriculation, transmission, carburant, nombre_places, kilometrage, prix_24h, prix_12h, photo, description, actif)
SELECT c.id, 'Porsche', '911 Carrera', 'DEMO-911', 'automatique', 'essence', 4, 18000, 3000, 1700, 'assets/images/vehicules/ebbb519a13b7070f6496795cd881d45c178e34cd.jpg', 'Un coupé sportif emblématique pour une occasion spéciale. Configuration 2+2 : les places arrière sont petites. Année : 2022. Couleur : rouge. Véhicule de démonstration ; photo illustrative générée par IA.', 1 FROM categories c
WHERE c.nom = 'Coupé' AND NOT EXISTS (SELECT 1 FROM vehicules WHERE immatriculation = 'DEMO-911');
INSERT INTO photos_vehicules (vehicule_id, chemin, legende, ordre)
SELECT v.id, 'assets/images/vehicules/ebbb519a13b7070f6496795cd881d45c178e34cd.jpg', 'Porsche 911 Carrera — vue extérieure', 0
FROM vehicules v WHERE v.immatriculation = 'DEMO-911' AND v.photo = 'assets/images/vehicules/ebbb519a13b7070f6496795cd881d45c178e34cd.jpg'
AND NOT EXISTS (SELECT 1 FROM photos_vehicules WHERE chemin = 'assets/images/vehicules/ebbb519a13b7070f6496795cd881d45c178e34cd.jpg');

-- Porsche Cayenne Turbo S E-Hybrid
INSERT INTO vehicules (categorie_id, marque, modele, immatriculation, transmission, carburant, nombre_places, kilometrage, prix_24h, prix_12h, photo, description, actif)
SELECT c.id, 'Porsche', 'Cayenne Turbo S E-Hybrid', 'DEMO-CAYENNE', 'automatique', 'hybride', 5, 24000, 2800, 1600, 'assets/images/vehicules/0664af824d07a4861f0c5559a63da59d3d830129.jpg', 'Un SUV hybride rechargeable qui combine une présentation raffinée et une personnalité sportive. Année : 2021. Couleur : bleu foncé. Véhicule de démonstration ; photo illustrative générée par IA.', 1 FROM categories c
WHERE c.nom = 'SUV' AND NOT EXISTS (SELECT 1 FROM vehicules WHERE immatriculation = 'DEMO-CAYENNE');
INSERT INTO photos_vehicules (vehicule_id, chemin, legende, ordre)
SELECT v.id, 'assets/images/vehicules/0664af824d07a4861f0c5559a63da59d3d830129.jpg', 'Porsche Cayenne Turbo S E-Hybrid — vue extérieure', 0
FROM vehicules v WHERE v.immatriculation = 'DEMO-CAYENNE' AND v.photo = 'assets/images/vehicules/0664af824d07a4861f0c5559a63da59d3d830129.jpg'
AND NOT EXISTS (SELECT 1 FROM photos_vehicules WHERE chemin = 'assets/images/vehicules/0664af824d07a4861f0c5559a63da59d3d830129.jpg');

-- Audi A7 Sportback 40 TDI
INSERT INTO vehicules (categorie_id, marque, modele, immatriculation, transmission, carburant, nombre_places, kilometrage, prix_24h, prix_12h, photo, description, actif)
SELECT c.id, 'Audi', 'A7 Sportback 40 TDI', 'DEMO-A7', 'automatique', 'diesel', 5, 30000, 1400, 800, 'assets/images/vehicules/796d060475fcf369ce48e76e0142593aebd4b0d2.jpg', 'Une grande berline à la ligne de coupé et au hayon pratique, pour voyager avec élégance. Année : 2021. Couleur : gris graphite. Véhicule de démonstration ; photo illustrative générée par IA.', 1 FROM categories c
WHERE c.nom = 'Berline' AND NOT EXISTS (SELECT 1 FROM vehicules WHERE immatriculation = 'DEMO-A7');
INSERT INTO photos_vehicules (vehicule_id, chemin, legende, ordre)
SELECT v.id, 'assets/images/vehicules/796d060475fcf369ce48e76e0142593aebd4b0d2.jpg', 'Audi A7 Sportback 40 TDI — vue extérieure', 0
FROM vehicules v WHERE v.immatriculation = 'DEMO-A7' AND v.photo = 'assets/images/vehicules/796d060475fcf369ce48e76e0142593aebd4b0d2.jpg'
AND NOT EXISTS (SELECT 1 FROM photos_vehicules WHERE chemin = 'assets/images/vehicules/796d060475fcf369ce48e76e0142593aebd4b0d2.jpg');

-- Audi RS 6 Avant
INSERT INTO vehicules (categorie_id, marque, modele, immatriculation, transmission, carburant, nombre_places, kilometrage, prix_24h, prix_12h, photo, description, actif)
SELECT c.id, 'Audi', 'RS 6 Avant', 'DEMO-RS6', 'automatique', 'essence', 5, 22000, 2600, 1500, 'assets/images/vehicules/911f3199e37cc571973b17ec13eed39956566391.jpg', 'Un break sportif qui offre de la place pour les passagers et les bagages dans un style affirmé. Année : 2021. Couleur : gris. Véhicule de démonstration ; photo illustrative générée par IA.', 1 FROM categories c
WHERE c.nom = 'Break' AND NOT EXISTS (SELECT 1 FROM vehicules WHERE immatriculation = 'DEMO-RS6');
INSERT INTO photos_vehicules (vehicule_id, chemin, legende, ordre)
SELECT v.id, 'assets/images/vehicules/911f3199e37cc571973b17ec13eed39956566391.jpg', 'Audi RS 6 Avant — vue extérieure', 0
FROM vehicules v WHERE v.immatriculation = 'DEMO-RS6' AND v.photo = 'assets/images/vehicules/911f3199e37cc571973b17ec13eed39956566391.jpg'
AND NOT EXISTS (SELECT 1 FROM photos_vehicules WHERE chemin = 'assets/images/vehicules/911f3199e37cc571973b17ec13eed39956566391.jpg');

-- Audi RS Q8
INSERT INTO vehicules (categorie_id, marque, modele, immatriculation, transmission, carburant, nombre_places, kilometrage, prix_24h, prix_12h, photo, description, actif)
SELECT c.id, 'Audi', 'RS Q8', 'DEMO-RSQ8', 'automatique', 'essence', 5, 20000, 3000, 1700, 'assets/images/vehicules/1c4f285fa04b1c1053fa80836e85c7538b80471b.jpg', 'Un grand SUV sportif à la silhouette imposante, pour des voyages confortables et des occasions particulières. Année : 2021. Couleur : noir. Véhicule de démonstration ; photo illustrative générée par IA.', 1 FROM categories c
WHERE c.nom = 'SUV' AND NOT EXISTS (SELECT 1 FROM vehicules WHERE immatriculation = 'DEMO-RSQ8');
INSERT INTO photos_vehicules (vehicule_id, chemin, legende, ordre)
SELECT v.id, 'assets/images/vehicules/1c4f285fa04b1c1053fa80836e85c7538b80471b.jpg', 'Audi RS Q8 — vue extérieure', 0
FROM vehicules v WHERE v.immatriculation = 'DEMO-RSQ8' AND v.photo = 'assets/images/vehicules/1c4f285fa04b1c1053fa80836e85c7538b80471b.jpg'
AND NOT EXISTS (SELECT 1 FROM photos_vehicules WHERE chemin = 'assets/images/vehicules/1c4f285fa04b1c1053fa80836e85c7538b80471b.jpg');

-- BMW M2 Competition
INSERT INTO vehicules (categorie_id, marque, modele, immatriculation, transmission, carburant, nombre_places, kilometrage, prix_24h, prix_12h, photo, description, actif)
SELECT c.id, 'BMW', 'M2 Competition', 'DEMO-M2', 'automatique', 'essence', 4, 28000, 1800, 1000, 'assets/images/vehicules/7abdcdeb2222e0468efcf0722bb277587e1952d7.jpg', 'Un coupé compact au tempérament sportif pour les amateurs de conduite et de belles routes. Année : 2020. Couleur : bleu. Véhicule de démonstration ; photo illustrative générée par IA.', 1 FROM categories c
WHERE c.nom = 'Coupé' AND NOT EXISTS (SELECT 1 FROM vehicules WHERE immatriculation = 'DEMO-M2');
INSERT INTO photos_vehicules (vehicule_id, chemin, legende, ordre)
SELECT v.id, 'assets/images/vehicules/7abdcdeb2222e0468efcf0722bb277587e1952d7.jpg', 'BMW M2 Competition — vue extérieure', 0
FROM vehicules v WHERE v.immatriculation = 'DEMO-M2' AND v.photo = 'assets/images/vehicules/7abdcdeb2222e0468efcf0722bb277587e1952d7.jpg'
AND NOT EXISTS (SELECT 1 FROM photos_vehicules WHERE chemin = 'assets/images/vehicules/7abdcdeb2222e0468efcf0722bb277587e1952d7.jpg');

-- BMW Z4 sDrive30i
INSERT INTO vehicules (categorie_id, marque, modele, immatriculation, transmission, carburant, nombre_places, kilometrage, prix_24h, prix_12h, photo, description, actif)
SELECT c.id, 'BMW', 'Z4 sDrive30i', 'DEMO-Z4', 'automatique', 'essence', 2, 16000, 1600, 900, 'assets/images/vehicules/0e8536683db469806440d343ee5026631c96eaac.jpg', 'Un roadster à deux places pour profiter d’un trajet à ciel ouvert et d’une escapade à deux. Année : 2021. Couleur : blanc. Véhicule de démonstration ; photo illustrative générée par IA.', 1 FROM categories c
WHERE c.nom = 'Cabriolet' AND NOT EXISTS (SELECT 1 FROM vehicules WHERE immatriculation = 'DEMO-Z4');
INSERT INTO photos_vehicules (vehicule_id, chemin, legende, ordre)
SELECT v.id, 'assets/images/vehicules/0e8536683db469806440d343ee5026631c96eaac.jpg', 'BMW Z4 sDrive30i — vue extérieure', 0
FROM vehicules v WHERE v.immatriculation = 'DEMO-Z4' AND v.photo = 'assets/images/vehicules/0e8536683db469806440d343ee5026631c96eaac.jpg'
AND NOT EXISTS (SELECT 1 FROM photos_vehicules WHERE chemin = 'assets/images/vehicules/0e8536683db469806440d343ee5026631c96eaac.jpg');
COMMIT;
SELECT v.id, v.marque, v.modele, c.nom AS categorie, v.prix_24h, v.prix_12h, v.photo
FROM vehicules v JOIN categories c ON c.id = v.categorie_id
WHERE v.immatriculation IN ('DEMO-G63', 'DEMO-E220', 'DEMO-GLC', 'DEMO-911', 'DEMO-CAYENNE', 'DEMO-A7', 'DEMO-RS6', 'DEMO-RSQ8', 'DEMO-M2', 'DEMO-Z4') ORDER BY v.id;
