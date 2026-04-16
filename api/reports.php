<?php
session_start();
header('Content-Type: application/json');
require_once '../includes/db.php';

$action = $_GET['action'] ?? '';
$db = getDB();

switch ($action) {
    case 'inventory_summary':
        $result = $db->query("SELECT c.name as category, c.color, c.icon,
            COUNT(i.id) as total_items,
            SUM(i.quantity) as total_qty,
            SUM(i.quantity * i.cost) as total_cost,
            SUM(i.quantity * i.price) as total_value,
            SUM(i.quantity * (i.price - i.cost)) as gross_profit,
            COUNT(CASE WHEN i.quantity <= i.min_stock THEN 1 END) as low_stock_items,
            COUNT(CASE WHEN i.quantity = 0 THEN 1 END) as out_of_stock
            FROM categories c LEFT JOIN items i ON i.category_id=c.id AND i.status='active'
            GROUP BY c.id ORDER BY total_value DESC");
        $data = [];
        while ($row = $result->fetch_assoc()) $data[] = $row;
        
        $totals = $db->query("SELECT COUNT(*) as items, SUM(quantity) as qty, 
            SUM(quantity*cost) as cost, SUM(quantity*price) as value 
            FROM items WHERE status='active'")->fetch_assoc();
        
        echo json_encode(['success' => true, 'data' => $data, 'totals' => $totals]);
        break;

    case 'movement_report':
        $from = $db->real_escape_string($_GET['from'] ?? date('Y-m-01'));
        $to = $db->real_escape_string($_GET['to'] ?? date('Y-m-d'));
        
        $result = $db->query("SELECT sm.type, COUNT(*) as count, SUM(sm.quantity) as total_qty,
            DATE(sm.created_at) as date
            FROM stock_movements sm 
            WHERE DATE(sm.created_at) BETWEEN '$from' AND '$to'
            GROUP BY DATE(sm.created_at), sm.type ORDER BY date ASC");
        $movements = [];
        while ($row = $result->fetch_assoc()) $movements[] = $row;
        
        $summary = $db->query("SELECT type, COUNT(*) as count, SUM(quantity) as total 
            FROM stock_movements WHERE DATE(created_at) BETWEEN '$from' AND '$to' GROUP BY type")->fetch_all(MYSQLI_ASSOC);
        
        echo json_encode(['success' => true, 'movements' => $movements, 'summary' => $summary]);
        break;

    case 'valuation':
        $result = $db->query("SELECT i.name, i.sku, i.quantity, i.cost, i.price,
            (i.quantity * i.cost) as total_cost,
            (i.quantity * i.price) as total_value,
            ((i.price - i.cost) / NULLIF(i.cost,0) * 100) as margin_pct,
            c.name as category, c.color
            FROM items i LEFT JOIN categories c ON i.category_id=c.id
            WHERE i.status='active' AND i.quantity > 0
            ORDER BY total_value DESC");
        $items = [];
        while ($row = $result->fetch_assoc()) $items[] = $row;
        echo json_encode(['success' => true, 'items' => $items]);
        break;

    case 'top_movements':
        $result = $db->query("SELECT i.name, i.sku, c.name as category,
            SUM(CASE WHEN sm.type='in' THEN sm.quantity ELSE 0 END) as total_in,
            SUM(CASE WHEN sm.type='out' THEN sm.quantity ELSE 0 END) as total_out,
            COUNT(sm.id) as movement_count
            FROM stock_movements sm JOIN items i ON sm.item_id=i.id
            LEFT JOIN categories c ON i.category_id=c.id
            WHERE sm.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
            GROUP BY i.id ORDER BY movement_count DESC LIMIT 10");
        $items = [];
        while ($row = $result->fetch_assoc()) $items[] = $row;
        echo json_encode(['success' => true, 'items' => $items]);
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
$db->close();
?>
