<?php
session_start();
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

require_once '../includes/db.php';

$action = $_GET['action'] ?? '';
$input = json_decode(file_get_contents('php://input'), true) ?? [];
$db = getDB();

switch ($action) {
    case 'list':
        $search = $db->real_escape_string($_GET['search'] ?? '');
        $category = (int)($_GET['category'] ?? 0);
        $status = $db->real_escape_string($_GET['status'] ?? '');
        $sort = in_array($_GET['sort'] ?? '', ['name','quantity','price','updated_at']) ? $_GET['sort'] : 'updated_at';
        $order = ($_GET['order'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';
        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = 20;
        $offset = ($page - 1) * $limit;

        $where = "WHERE 1=1";
        if ($search) $where .= " AND (i.name LIKE '%$search%' OR i.sku LIKE '%$search%' OR i.supplier LIKE '%$search%')";
        if ($category) $where .= " AND i.category_id=$category";
        if ($status) $where .= " AND i.status='$status'";

        $countResult = $db->query("SELECT COUNT(*) as total FROM items i $where");
        $total = $countResult->fetch_assoc()['total'];

        $result = $db->query("SELECT i.*, c.name as category_name, c.color as category_color, c.icon as category_icon 
            FROM items i LEFT JOIN categories c ON i.category_id=c.id 
            $where ORDER BY i.$sort $order LIMIT $limit OFFSET $offset");

        $items = [];
        while ($row = $result->fetch_assoc()) $items[] = $row;
        
        echo json_encode(['success' => true, 'items' => $items, 'total' => (int)$total, 'page' => $page, 'pages' => ceil($total/$limit)]);
        break;

    case 'get':
        $id = (int)($_GET['id'] ?? 0);
        $result = $db->query("SELECT i.*, c.name as category_name, c.color as category_color 
            FROM items i LEFT JOIN categories c ON i.category_id=c.id WHERE i.id=$id");
        if ($result->num_rows === 0) { echo json_encode(['success' => false, 'message' => 'Item not found']); break; }
        echo json_encode(['success' => true, 'item' => $result->fetch_assoc()]);
        break;

    case 'create':
        $name = $db->real_escape_string(trim($input['name'] ?? ''));
        $sku = $db->real_escape_string(trim($input['sku'] ?? ''));
        $category_id = (int)($input['category_id'] ?? 0);
        $description = $db->real_escape_string($input['description'] ?? '');
        $quantity = (int)($input['quantity'] ?? 0);
        $min_stock = (int)($input['min_stock'] ?? 10);
        $price = (float)($input['price'] ?? 0);
        $cost = (float)($input['cost'] ?? 0);
        $unit = $db->real_escape_string($input['unit'] ?? 'pcs');
        $location = $db->real_escape_string($input['location'] ?? '');
        $supplier = $db->real_escape_string($input['supplier'] ?? '');
        $status = in_array($input['status'] ?? '', ['active','inactive','discontinued']) ? $input['status'] : 'active';

        if (empty($name) || empty($sku)) { echo json_encode(['success' => false, 'message' => 'Name and SKU are required']); break; }
        
        $check = $db->query("SELECT id FROM items WHERE sku='$sku'");
        if ($check->num_rows > 0) { echo json_encode(['success' => false, 'message' => 'SKU already exists']); break; }

        $catVal = $category_id ? $category_id : 'NULL';
        $db->query("INSERT INTO items (name,sku,category_id,description,quantity,min_stock,price,cost,unit,location,supplier,status) 
            VALUES ('$name','$sku',$catVal,'$description',$quantity,$min_stock,$price,$cost,'$unit','$location','$supplier','$status')");
        
        $newId = $db->insert_id;
        if ($quantity > 0) {
            $userId = $_SESSION['user_id'] ?? 'NULL';
            $db->query("INSERT INTO stock_movements (item_id,user_id,type,quantity,quantity_before,quantity_after,reference,notes) 
                VALUES ($newId,$userId,'in',$quantity,0,$quantity,'INITIAL','Initial stock entry')");
        }
        echo json_encode(['success' => true, 'id' => $newId, 'message' => 'Item created successfully']);
        break;

    case 'update':
        $id = (int)($input['id'] ?? 0);
        $name = $db->real_escape_string(trim($input['name'] ?? ''));
        $sku = $db->real_escape_string(trim($input['sku'] ?? ''));
        $category_id = (int)($input['category_id'] ?? 0);
        $description = $db->real_escape_string($input['description'] ?? '');
        $min_stock = (int)($input['min_stock'] ?? 10);
        $price = (float)($input['price'] ?? 0);
        $cost = (float)($input['cost'] ?? 0);
        $unit = $db->real_escape_string($input['unit'] ?? 'pcs');
        $location = $db->real_escape_string($input['location'] ?? '');
        $supplier = $db->real_escape_string($input['supplier'] ?? '');
        $status = in_array($input['status'] ?? '', ['active','inactive','discontinued']) ? $input['status'] : 'active';

        if (empty($name) || empty($sku) || !$id) { echo json_encode(['success' => false, 'message' => 'Invalid data']); break; }
        
        $check = $db->query("SELECT id FROM items WHERE sku='$sku' AND id!=$id");
        if ($check->num_rows > 0) { echo json_encode(['success' => false, 'message' => 'SKU already in use']); break; }

        $catVal = $category_id ? $category_id : 'NULL';
        $db->query("UPDATE items SET name='$name',sku='$sku',category_id=$catVal,description='$description',
            min_stock=$min_stock,price=$price,cost=$cost,unit='$unit',location='$location',supplier='$supplier',status='$status' WHERE id=$id");
        echo json_encode(['success' => true, 'message' => 'Item updated successfully']);
        break;

    case 'delete':
        $id = (int)($input['id'] ?? 0);
        $db->query("DELETE FROM items WHERE id=$id");
        echo json_encode(['success' => true, 'message' => 'Item deleted']);
        break;

    case 'categories':
        $result = $db->query("SELECT c.*, COUNT(i.id) as item_count FROM categories c LEFT JOIN items i ON i.category_id=c.id GROUP BY c.id ORDER BY c.name");
        $cats = [];
        while ($row = $result->fetch_assoc()) $cats[] = $row;
        echo json_encode(['success' => true, 'categories' => $cats]);
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
}
$db->close();
?>
