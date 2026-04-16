<?php
session_start();
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

require_once '../includes/db.php';

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$input = json_decode(file_get_contents('php://input'), true) ?? [];

switch ($action) {
    case 'login':
        $identifier = $input['identifier'] ?? '';
        $password = $input['password'] ?? '';
        
        if (empty($identifier) || empty($password)) {
            echo json_encode(['success' => false, 'message' => 'All fields are required']);
            exit;
        }
        
        $db = getDB();
        $identifier = $db->real_escape_string($identifier);
        $result = $db->query("SELECT * FROM users WHERE username='$identifier' OR email='$identifier' LIMIT 1");
        
        if ($result->num_rows === 0) {
            echo json_encode(['success' => false, 'message' => 'Invalid credentials']);
            exit;
        }
        
        $user = $result->fetch_assoc();
        if (!password_verify($password, $user['password'])) {
            echo json_encode(['success' => false, 'message' => 'Invalid credentials']);
            exit;
        }
        
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        
        unset($user['password']);
        echo json_encode(['success' => true, 'user' => $user]);
        $db->close();
        break;

    case 'register':
        $username = trim($input['username'] ?? '');
        $email = trim($input['email'] ?? '');
        $password = $input['password'] ?? '';
        $role = $input['role'] ?? 'staff';
        
        if (empty($username) || empty($email) || empty($password)) {
            echo json_encode(['success' => false, 'message' => 'All fields are required']);
            exit;
        }
        
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['success' => false, 'message' => 'Invalid email address']);
            exit;
        }
        
        if (strlen($password) < 6) {
            echo json_encode(['success' => false, 'message' => 'Password must be at least 6 characters']);
            exit;
        }
        
        $db = getDB();
        $username = $db->real_escape_string($username);
        $email = $db->real_escape_string($email);
        $hashed = password_hash($password, PASSWORD_BCRYPT);
        $avatars = ['🚀','⚡','🔥','💎','🌟','🎯','🛡️','⚙️'];
        $avatar = $avatars[array_rand($avatars)];
        $role = in_array($role, ['admin','manager','staff']) ? $role : 'staff';
        
        $check = $db->query("SELECT id FROM users WHERE username='$username' OR email='$email'");
        if ($check->num_rows > 0) {
            echo json_encode(['success' => false, 'message' => 'Username or email already exists']);
            $db->close();
            exit;
        }
        
        $stmt = $db->prepare("INSERT INTO users (username, email, password, role, avatar) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param('sssss', $username, $email, $hashed, $role, $avatar);
        
        if ($stmt->execute()) {
            $userId = $db->insert_id;
            $_SESSION['user_id'] = $userId;
            $_SESSION['username'] = $username;
            $_SESSION['role'] = $role;
            echo json_encode(['success' => true, 'message' => 'Account created successfully', 'user' => ['id' => $userId, 'username' => $username, 'email' => $email, 'role' => $role, 'avatar' => $avatar]]);
        } else {
            echo json_encode(['success' => false, 'message' => 'Registration failed']);
        }
        $db->close();
        break;

    case 'logout':
        session_destroy();
        echo json_encode(['success' => true]);
        break;

    case 'check':
        if (isset($_SESSION['user_id'])) {
            $db = getDB();
            $id = (int)$_SESSION['user_id'];
            $result = $db->query("SELECT id, username, email, role, avatar FROM users WHERE id=$id");
            if ($result->num_rows > 0) {
                echo json_encode(['success' => true, 'user' => $result->fetch_assoc()]);
            } else {
                echo json_encode(['success' => false]);
            }
            $db->close();
        } else {
            echo json_encode(['success' => false]);
        }
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
?>
