<?php
// ============================================================
//  ProprioPilot — Configuration
//  Renommer ce fichier en config.php et remplir vos valeurs
// ============================================================

define('DB_HOST', 'localhost');
define('DB_NAME', 'votre_bdd');       // Nom de la BDD dans cPanel
define('DB_USER', 'votre_user');      // Utilisateur MySQL cPanel
define('DB_PASS', 'votre_mot_de_passe');
define('DB_CHARSET', 'utf8mb4');

// Clé secrète JWT — générer une longue chaîne aléatoire
define('JWT_SECRET', 'CHANGER_CETTE_CLE_SECRETE_32_CHARS_MIN');
define('JWT_EXPIRY', 86400 * 7); // 7 jours en secondes

// URL de base de l'application (sans slash final)
define('APP_URL', 'https://votre-domaine.com');
define('APP_NAME', 'ProprioPilot');

// Dossier de stockage des documents uploadés (chemin absolu)
// Sur o2switch : /home/VOTRE_LOGIN/propriopilot_uploads
define('UPLOAD_DIR', __DIR__ . '/../../propriopilot_uploads');
define('UPLOAD_MAX_MB', 10);

// Environnement : 'production' ou 'development'
define('APP_ENV', 'production');
