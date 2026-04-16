<?php
session_start();
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

require_once '../includes/db.php';

$action = $_GET['action'] ?? '';
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$db = getDB();

switch ($action) {
    case 'movement':
        $item_id = (int)($input['item_id'] ?? 0);
        $type = in_array($input['type'] ?? '', ['in','out','adjustment']) ? $input['type'] : 'in';
        $quantity = abs((int)($input['quantity'] ?? 0));
        $reference = $db->real_escape_string($input['reference'] ?? '');
        $notes = $db->real_escape_string($input['notes'] ?? '');
        $user_id = $_SESSION['user_id'] ?? 'NULL';

        if (!$item_id || !$quantity) { echo json_encode(['success' => false, 'message' => 'Invalid data']); break; }

        $result = $db->query("SELECT id, quantity FROM items WHERE id=$item_id");
        if ($result->num_rows === 0) { echo json_encode(['success' => false, 'message' => 'Item not found']); break; }
        
        $item = $result->fetch_assoc();
        $before = (int)$item['quantity'];
        
        if ($type === 'in') $after = $before + $quantity;
        elseif ($type === 'out') {
            if ($before < $quantity) { echo json_encode(['success' => false, 'message' => 'Insufficient stock. Available: ' . $before]); break; }
            $after = $before - $quantity;
        } else {
            $after = $quantity; // adjustment sets absolute value
        }

        $db->query("UPDATE items SET quantity=$after WHERE id=$item_id");
        $db->query("INSERT INTO stock_movements (item_id,user_id,type,quantity,quantity_before,quantity_after,reference,notes) 
            VALUES ($item_id,$user_id,'$type',$quantity,$before,$after,'$reference','$notes')");
        
        echo json_encode(['success' => true, 'message' => 'Stock updated', 'quantity_before' => $before, 'quantity_after' => $after]);
        break;

    case 'history':
        $item_id = (int)($_GET['item_id'] ?? 0);
        $limit = min(100, (int)($_GET['limit'] ?? 50));
        $where = $item_id ? "WHERE sm.item_id=$item_id" : "WHERE 1=1";
        
        $result = $db->query("SELECT sm.*, i.name as item_name, i.sku, u.username 
            FROM stock_movements sm 
            JOIN items i ON sm.item_id=i.id 
            LEFT JOIN users u ON sm.user_id=u.id 
            $where ORDER BY sm.created_at DESC LIMIT $limit");
        $movements = [];
        while ($row = $result->fetch_assoc()) $movements[] = $row;
        echo json_encode(['success' => true, 'movements' => $movements]);
        break;

    case 'low_stock':
        $result = $db->query("SELECT i.*, c.name as category_name, c.color as category_color, c.icon as category_icon 
            FROM items i LEFT JOIN categories c ON i.category_id=c.id 
            WHERE i.quantity <= i.min_stock AND i.status='active' 
            ORDER BY (i.quantity/i.min_stock) ASC");
        $items = [];
        while ($row = $result->fetch_assoc()) $items[] = $row;
        echo json_encode(['success' => true, 'items' => $items]);
        break;

    case 'dashboard_stats':
        $stats = [];
        
        $r = $db->query("SELECT COUNT(*) as c FROM items WHERE status='active'");
        $stats['total_items'] = (int)$r->fetch_assoc()['c'];
        
        $r = $db->query("SELECT SUM(quantity * price) as v FROM items WHERE status='active'");
        $stats['total_value'] = round((float)$r->fetch_assoc()['v'], 2);
        
        $r = $db->query("SELECT COUNT(*) as c FROM items WHERE quantity <= min_stock AND status='active'");
        $stats['low_stock_count'] = (int)$r->fetch_assoc()['c'];
        
        $r = $db->query("SELECT COUNT(*) as c FROM items WHERE quantity = 0 AND status='active'");
        $stats['out_of_stock'] = (int)$r->fetch_assoc()['c'];
        
        $r = $db->query("SELECT COUNT(*) as c FROM categories");
        $stats['total_categories'] = (int)$r->fetch_assoc()['c'];
        
        // Recent movements (last 7 days)
        $r = $db->query("SELECT DATE(created_at) as date, type, SUM(quantity) as total 
            FROM stock_movements WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) 
            GROUP BY DATE(created_at), type ORDER BY date ASC");
        $stats['recent_movements'] = [];
        while ($row = $r->fetch_assoc()) $stats['recent_movements'][] = $row;
        
        // Top items by value
        $r = $db->query("SELECT name, sku, quantity, price, (quantity*price) as total_value 
            FROM items WHERE status='active' ORDER BY total_value DESC LIMIT 5");
        $stats['top_items'] = [];
        while ($row = $r->fetch_assoc()) $stats['top_items'][] = $row;
        
        // Category distribution
        $r = $db->query("SELECT c.name, c.color, c.icon, COUNT(i.id) as count, COALESCE(SUM(i.quantity),0) as total_qty
            FROM categories c LEFT JOIN items i ON i.category_id=c.id AND i.status='active'
            GROUP BY c.id ORDER BY count DESC");
        $stats['category_dist'] = [];
        while ($row = $r->fetch_assoc()) $stats['category_dist'][] = $row;
        
        echo json_encode(['success' => true, 'stats' => $stats]);
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
$db->close();
?>
