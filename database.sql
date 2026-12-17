-- WARNING: Importing this file recreates stadium_db and deletes its existing data.
DROP DATABASE IF EXISTS stadium_db;
CREATE DATABASE stadium_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE stadium_db;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('fan','admin','staff') NOT NULL DEFAULT 'fan',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE teams (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  short_name VARCHAR(12) DEFAULT NULL,
  logo VARCHAR(100) NOT NULL DEFAULT 'default.svg',
  primary_color VARCHAR(16) DEFAULT '#00F5D4',
  city VARCHAR(60) DEFAULT 'Cairo'
) ENGINE=InnoDB;

CREATE TABLE matches (
  id INT AUTO_INCREMENT PRIMARY KEY,
  home_team_id INT NOT NULL,
  away_team_id INT NOT NULL,
  match_date DATE NOT NULL,
  match_time TIME NOT NULL,
  stadium VARCHAR(120) NOT NULL DEFAULT 'Cairo International Stadium',
  round_name VARCHAR(60) NOT NULL DEFAULT 'Egyptian Premier League',
  home_score INT DEFAULT NULL,
  away_score INT DEFAULT NULL,
  status ENUM('upcoming','finished','cancelled') NOT NULL DEFAULT 'upcoming',
  FOREIGN KEY (home_team_id) REFERENCES teams(id),
  FOREIGN KEY (away_team_id) REFERENCES teams(id)
) ENGINE=InnoDB;

CREATE TABLE sections (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  capacity INT NOT NULL
) ENGINE=InnoDB;

CREATE TABLE seats (
  id INT AUTO_INCREMENT PRIMARY KEY,
  section_id INT NOT NULL,
  row_label VARCHAR(5) NOT NULL,
  seat_number INT NOT NULL,
  FOREIGN KEY (section_id) REFERENCES sections(id) ON DELETE CASCADE,
  UNIQUE (section_id, row_label, seat_number)
) ENGINE=InnoDB;

CREATE TABLE prices (
  id INT AUTO_INCREMENT PRIMARY KEY,
  match_id INT NOT NULL,
  section_id INT NOT NULL,
  price DECIMAL(10,2) NOT NULL,
  FOREIGN KEY (match_id) REFERENCES matches(id) ON DELETE CASCADE,
  FOREIGN KEY (section_id) REFERENCES sections(id) ON DELETE CASCADE,
  UNIQUE (match_id, section_id)
) ENGINE=InnoDB;

CREATE TABLE bookings (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  match_id INT NOT NULL,
  total DECIMAL(10,2) NOT NULL,
  status ENUM('confirmed','cancelled') NOT NULL DEFAULT 'confirmed',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (match_id) REFERENCES matches(id)
) ENGINE=InnoDB;

CREATE TABLE tickets (
  id INT AUTO_INCREMENT PRIMARY KEY,
  booking_id INT NOT NULL,
  match_id INT NOT NULL,
  seat_id INT NOT NULL,
  qr_code VARCHAR(64) NOT NULL UNIQUE,
  status ENUM('valid','used','cancelled') NOT NULL DEFAULT 'valid',
  FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
  FOREIGN KEY (match_id) REFERENCES matches(id),
  FOREIGN KEY (seat_id) REFERENCES seats(id),
  UNIQUE KEY uq_match_seat (match_id, seat_id)
) ENGINE=InnoDB;

CREATE TABLE entries (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT NOT NULL,
  section_id INT NOT NULL,
  staff_id INT NOT NULL,
  entered_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
  FOREIGN KEY (section_id) REFERENCES sections(id),
  FOREIGN KEY (staff_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE complaints (
  id INT AUTO_INCREMENT PRIMARY KEY,
  staff_id INT NOT NULL,
  description TEXT NOT NULL,
  status ENUM('open','resolved') NOT NULL DEFAULT 'open',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (staff_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- ===== Egyptian Premier League Clubs =====
INSERT INTO teams (name, short_name, logo, primary_color, city) VALUES
 ('Al Ahly',            'AHL', 'ahly.svg',     '#C8102E', 'Cairo'),
 ('Zamalek',            'ZAM', 'zamalek.svg',  '#E11D48', 'Giza'),
 ('Pyramids FC',        'PYR', 'pyramids.svg', '#0284C7', 'Cairo'),
 ('Al Masry',           'MAS', 'masry.svg',    '#15803D', 'Port Said'),
 ('Ismaily',            'ISM', 'ismaily.svg',  '#EAB308', 'Ismailia'),
 ('Al Ittihad',         'ITT', 'ittihad.svg',  '#16A34A', 'Alexandria'),
 ('Ceramica Cleopatra', 'CER', 'ceramica.svg', '#D97706', 'Cairo'),
 ('ZED FC',             'ZED', 'zed.svg',      '#10B981', 'Giza'),
 ('Modern Sport',       'MOD', 'modern.svg',   '#EA580C', 'Cairo'),
 ('ENPPI',              'ENP', 'enppi.svg',    '#2563EB', 'Cairo'),
 ('Smouha',             'SMO', 'smouha.svg',   '#0EA5E9', 'Alexandria'),
 ('National Bank',      'NBE', 'nbebank.svg',  '#047857', 'Cairo');

-- ===== Finished & Upcoming Matches (Egyptian Premier League 2026/27) =====
INSERT INTO matches (home_team_id, away_team_id, match_date, match_time, stadium, round_name, home_score, away_score, status) VALUES
 (1, 2,  '2026-11-20', '20:00:00', 'Cairo International Stadium',  'Round 1', 2, 1, 'finished'),
 (3, 4,  '2026-11-27', '18:00:00', '30 June Air Defense Stadium',  'Round 1', 3, 1, 'finished'),
 (2, 3,  '2026-12-04', '21:00:00', 'Cairo International Stadium',  'Round 2', 1, 1, 'finished'),
 (1, 5,  '2026-12-06', '19:30:00', 'Cairo International Stadium',  'Round 2', 3, 0, 'finished'),
 (4, 6,  '2026-12-08', '17:00:00', 'Borg El Arab Stadium',         'Round 2', 2, 0, 'finished'),
 (7, 8,  '2026-12-09', '19:00:00', 'Arab Contractors Stadium',     'Round 3', 1, 2, 'finished'),
 (9, 10, '2026-12-10', '16:30:00', 'Cairo International Stadium',  'Round 3', 0, 0, 'finished'),
 (11, 12,'2026-12-11', '19:00:00', 'Alexandria Stadium',           'Round 3', 2, 1, 'finished'),
 (6, 1,  '2026-12-12', '20:00:00', 'Borg El Arab Stadium',         'Round 3', 1, 2, 'finished'),
 (1, 3,  '2026-12-20', '20:00:00', 'Cairo International Stadium',  'Round 4', NULL, NULL, 'upcoming'),
 (2, 4,  '2026-12-22', '19:00:00', 'Cairo International Stadium',  'Round 4', NULL, NULL, 'upcoming'),
 (5, 6,  '2026-12-26', '17:30:00', 'Ismailia Stadium',             'Round 4', NULL, NULL, 'upcoming'),
 (8, 1,  '2026-12-30', '20:00:00', 'Cairo International Stadium',  'Round 5', NULL, NULL, 'upcoming'),
 (7, 2,  '2027-01-03', '19:30:00', 'Arab Contractors Stadium',     'Round 5', NULL, NULL, 'upcoming'),
 (3, 11, '2027-01-08', '18:00:00', '30 June Air Defense Stadium',  'Round 5', NULL, NULL, 'upcoming');

INSERT INTO sections (name, capacity) VALUES
 ('VIP Stand', 20), ('North Stand', 20), ('South Stand', 20);

-- 20 seats per section (rows A & B x 10 seats)
INSERT INTO seats (section_id, row_label, seat_number)
SELECT s.id, r.row_label, n.num
FROM sections s
CROSS JOIN (SELECT 'A' AS row_label UNION SELECT 'B') r
CROSS JOIN (SELECT 1 AS num UNION SELECT 2 UNION SELECT 3 UNION SELECT 4 UNION SELECT 5
            UNION SELECT 6 UNION SELECT 7 UNION SELECT 8 UNION SELECT 9 UNION SELECT 10) n;

-- Section pricing for every match
INSERT INTO prices (match_id, section_id, price)
SELECT m.id, s.id,
  CASE s.name WHEN 'VIP Stand' THEN 500.00 WHEN 'North Stand' THEN 200.00 ELSE 150.00 END
FROM matches m CROSS JOIN sections s;
