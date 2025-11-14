<?php
/**
 * Debug LINE Configuration
 * ไฟล์ทดสอบการตั้งค่า LINE
 */

session_start();
define('SYSTEM_ACCESS', true);

echo "<h2>Debug LINE Configuration</h2>";

try {
    echo "<h3>1. Loading Database...</h3>";
    require_once 'config/database.php';
    echo "✅ Database loaded successfully<br>";
    
    echo "<h3>2. Getting Database Instance...</h3>";
    $db = Database::getInstance();
    echo "✅ Database instance created<br>";
    
    echo "<h3>3. Loading LINE Config...</h3>";
    require_once 'line/config.php';
    echo "✅ LINE config loaded successfully<br>";
    
    echo "<h3>4. Checking LINE Constants...</h3>";
    echo "LINE_CHANNEL_ACCESS_TOKEN defined: " . (defined('LINE_CHANNEL_ACCESS_TOKEN') ? 'Yes' : 'No') . "<br>";
    echo "LINE_CHANNEL_SECRET defined: " . (defined('LINE_CHANNEL_SECRET') ? 'Yes' : 'No') . "<br>";
    
    if (defined('LINE_CHANNEL_ACCESS_TOKEN')) {
        echo "Access Token length: " . strlen(LINE_CHANNEL_ACCESS_TOKEN) . "<br>";
    }
    
    echo "<h3>5. Loading LINE API...</h3>";
    require_once 'line/line_api.php';
    echo "✅ LINE API loaded successfully<br>";
    
    echo "<h3>6. Loading Rich Menu...</h3>";
    require_once 'line/rich_menu.php';
    echo "✅ Rich Menu loaded successfully<br>";
    
    echo "<h3>7. Testing Rich Menu Manager...</h3>";
    $richMenuManager = new RichMenuManager();
    echo "✅ Rich Menu Manager created successfully<br>";
    
    echo "<h3>8. Testing getRichMenuList...</h3>";
    $result = $richMenuManager->getRichMenuList();
    echo "Result: <pre>" . print_r($result, true) . "</pre>";
    
} catch (Exception $e) {
    echo "<div style='color: red;'>";
    echo "<h3>❌ Error occurred:</h3>";
    echo "Message: " . $e->getMessage() . "<br>";
    echo "File: " . $e->getFile() . "<br>";
    echo "Line: " . $e->getLine() . "<br>";
    echo "<h4>Stack Trace:</h4>";
    echo "<pre>" . $e->getTraceAsString() . "</pre>";
    echo "</div>";
}
?>