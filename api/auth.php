<?php
// ============================================================
//  ProprioPilot — Auth Controller
// ============================================================
$uri    = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$uri    = preg_replace('#^/api#', '', $uri);
$method = $GLOBALS['request_method'];
$body   = getJsonBody();
$pdo    = getPDO();

// POST /auth/register
if ($method === 'POST' && str_ends_with($uri, '/register')) {
    $required = ['nom','prenom','email','password'];
    foreach ($required as $f) {
        if (empty($body[$f])) jsonError("Champ requis : $f");
    }

    $email = strtolower(trim($body['email']));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) jsonError('Email invalide');
    if (strlen($body['password']) < 8) jsonError('Mot de passe trop court (8 car. min.)');

    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
    $stmt->execute([$email]);
    if ($stmt->fetch()) jsonError('Email déjà utilisé', 409);

    $hash = password_hash($body['password'], PASSWORD_BCRYPT);
    $stmt = $pdo->prepare('INSERT INTO users (nom,prenom,email,password_hash,adresse,cp,ville,telephone) VALUES (?,?,?,?,?,?,?,?)');
    $stmt->execute([
        clean($body['nom']),
        clean($body['prenom']),
        $email,
        $hash,
        clean($body['adresse'] ?? ''),
        clean($body['cp'] ?? ''),
        clean($body['ville'] ?? ''),
        clean($body['telephone'] ?? ''),
    ]);
    $userId = $pdo->lastInsertId();
    $token  = jwtEncode(['user_id' => $userId, 'email' => $email]);
    jsonSuccess(['token' => $token, 'user_id' => $userId], 'Compte créé');
}

// POST /auth/login
if ($method === 'POST' && str_ends_with($uri, '/login')) {
    if (empty($body['email']) || empty($body['password'])) jsonError('Email et mot de passe requis');

    $email = strtolower(trim($body['email']));
    $stmt  = $pdo->prepare('SELECT id, password_hash, nom, prenom FROM users WHERE email = ?');
    $stmt->execute([$email]);
    $user  = $stmt->fetch();

    if (!$user || !password_verify($body['password'], $user['password_hash'])) {
        jsonError('Identifiants incorrects', 401);
    }

    $token = jwtEncode(['user_id' => $user['id'], 'email' => $email]);
    jsonSuccess([
        'token' => $token,
        'user'  => ['id' => $user['id'], 'nom' => $user['nom'], 'prenom' => $user['prenom'], 'email' => $email],
    ]);
}

// GET /auth/me
if ($method === 'GET' && str_ends_with($uri, '/me')) {
    $payload = requireAuth();
    $stmt    = $pdo->prepare('SELECT id,nom,prenom,email,adresse,cp,ville,telephone,created_at FROM users WHERE id = ?');
    $stmt->execute([$payload['user_id']]);
    $user = $stmt->fetch();
    if (!$user) jsonError('Utilisateur introuvable', 404);
    jsonSuccess($user);
}

jsonError('Action auth inconnue', 404);
