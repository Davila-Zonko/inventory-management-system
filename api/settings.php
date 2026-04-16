<?php
session_start();
header('Content-Type: application/json');
require_once '../includes/db.php';

$action = $_GET['action'] ?? '';
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$db = getDB();

switch ($action) {
    case 'get':
        $result = $db->query("SELECT setting_key, setting_value, setting_group FROM settings ORDER BY setting_group, setting_key");
        $settings = [];
        while ($row = $result->fetch_assoc()) {
            $settings[$row['setting_key']] = ['value' => $row['setting_value'], 'group' => $row['setting_group']];
        }
        echo json_encode(['success' => true, 'settings' => $settings]);
        break;

    case 'update':
        $updated = 0;
        foreach ($input as $key => $value) {
            $k = $db->real_escape_string($key);
            $v = $db->real_escape_string($value);
            $db->query("UPDATE settings SET setting_value='$v' WHERE setting_key='$k'");
            $updated += $db->affected_rows;
        }
        echo json_encode(['success' => true, 'message' => "Settings saved ($updated updated)"]);
        break;

    case 'get_categories':
        $result = $db->query("SELECT * FROM categories ORDER BY name");
        $cats = [];
        while ($row = $result->fetch_assoc()) $cats[] = $row;
        echo json_encode(['success' => true, 'categories' => $cats]);
        break;

    case 'add_category':
        $name = $db->real_escape_string(trim($input['name'] ?? ''));
        $color = $db->real_escape_string($input['color'] ?? '#6366f1');
        $icon = $db->real_escape_string($input['icon'] ?? '📁');
        if (empty($name)) { echo json_encode(['success' => false, 'message' => 'Name required']); break; }
        $db->query("INSERT INTO categories (name, color, icon) VALUES ('$name', '$color', '$icon')");
        echo json_encode(['success' => true, 'id' => $db->insert_id]);
        break;

    case 'delete_category':
        $id = (int)($input['id'] ?? 0);
        $db->query("UPDATE items SET category_id=NULL WHERE category_id=$id");
        $db->query("DELETE FROM categories WHERE id=$id");
        echo json_encode(['success' => true]);
        break;

    case 'get_users':
        $result = $db->query("SELECT id, username, email, role, avatar, created_at FROM users ORDER BY created_at DESC");
        $users = [];
        while ($row = $result->fetch_assoc()) $users[] = $row;
        echo json_encode(['success' => true, 'users' => $users]);
        break;

    case 'update_user':
        $id = (int)($input['id'] ?? 0);
        $role = in_array($input['role'] ?? '', ['admin','manager','staff']) ? $input['role'] : 'staff';
        $db->query("UPDATE users SET role='$role' WHERE id=$id");
        echo json_encode(['success' => true]);
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
$db->close();
?>
