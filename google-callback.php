<?php
session_start();
require_once __DIR__ . '/config/db.php';

if (isset($_POST['idtoken'])) {
    $id_token = $_POST['idtoken'];
    $url = "https://oauth2.googleapis.com/tokeninfo?id_token=" . urlencode($id_token);
    $response = @file_get_contents($url);

    if ($response === false) {
        echo json_encode(['success' => false, 'message' => 'Failed to connect to Google']);
        exit;
    }

    $payload = json_decode($response, true);

    if (isset($payload['email'])) {
        $email = $payload['email'];
        $name = $payload['name'] ?? explode('@', $email)[0];

        $stmt = $pdo->prepare("SELECT id, name, email, role FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user) {
            $ins = $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, '', 'fan')");
            $ins->execute([$name, $email]);
            $user = [
                'id'    => (int)$pdo->lastInsertId(),
                'name'  => $name,
                'email' => $email,
                'role'  => 'fan',
            ];
        }

        session_regenerate_id(true);
        $_SESSION['user_id']   = $user['id'];
        $_SESSION['name']      = $user['name'];
        $_SESSION['user_name'] = $user['name'];
        $_SESSION['role']      = $user['role'];

        echo json_encode(['success' => true]);
        exit;
    }
}

echo json_encode(['success' => false, 'message' => 'Invalid Token']);
