<?php
// Define system access constant
define('SYSTEM_ACCESS', true);

echo "Starting test..." . PHP_EOL;

try {
    require_once 'config/database.php';
    echo "Database config loaded" . PHP_EOL;
    
    require_once 'line/rich_menu.php';
    echo "Rich menu class loaded" . PHP_EOL;
    
    $db = Database::getInstance();
    echo "Database instance created" . PHP_EOL;
    
    $richMenu = new RichMenuManager();
    echo "RichMenuManager instance created" . PHP_EOL;
    
    // Test creating a user
    $testUserId = 'U' . time() . 'test';
    echo "Test User ID: " . $testUserId . PHP_EOL;
    
    // Check if line_users table exists
    $tables = $db->select("SHOW TABLES LIKE 'line_users'");
    if (empty($tables)) {
        echo "❌ line_users table does not exist" . PHP_EOL;
        return;
    }
    echo "✅ line_users table exists" . PHP_EOL;
    
    // Try direct SQL insert to debug
    try {
        $sql = "INSERT INTO line_users (line_user_id, display_name, status, is_verified, created_at) VALUES (?, ?, ?, ?, ?)";
        $stmt = $db->query($sql, [$testUserId, 'Test User', 'active', 0, date('Y-m-d H:i:s')]);
        
        if ($stmt) {
            echo "✅ User created successfully with direct SQL" . PHP_EOL;
            
            // First, let's check what Rich Menus exist
            echo "Checking existing Rich Menus..." . PHP_EOL;
            $richMenuList = $richMenu->getRichMenuList();
            echo "Rich Menu List: " . print_r($richMenuList, true) . PHP_EOL;
            
            // Test Rich Menu assignment
            echo "Testing Rich Menu assignment..." . PHP_EOL;
            $result = $richMenu->autoAssignRichMenu($testUserId);
            echo "Rich Menu Result: " . print_r($result, true) . PHP_EOL;
            
            // Let's also test with a real LINE user ID format
            echo "Testing with a real-looking LINE user ID..." . PHP_EOL;
            $realUserId = 'U490f0175d322d2d8748e0bb296907906'; // From the error logs
            $result2 = $richMenu->autoAssignRichMenu($realUserId);
            echo "Real User ID Result: " . print_r($result2, true) . PHP_EOL;
            
        } else {
            echo "❌ Failed to create user with direct SQL" . PHP_EOL;
        }
    } catch (Exception $e) {
        echo "❌ SQL Error: " . $e->getMessage() . PHP_EOL;
    }
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . PHP_EOL;
    echo "Stack trace: " . $e->getTraceAsString() . PHP_EOL;
}

echo "Test completed." . PHP_EOL;
?>