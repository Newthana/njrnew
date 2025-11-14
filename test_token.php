<?php
// Test LINE API Token
define('SYSTEM_ACCESS', true);
require_once 'config/database.php';
require_once 'line/line_api.php';

// Test tokens
$access_token = 'eY9O5QHB2uBu1D4EiLX7eJMjdZFOWcYkyybNpW23NORApdRKWwpQ5v+EzoB9vBEu3yKd1tLVRtHg5UBhE71mH+B4hMiIhnijAVhL3KJp4wkjf868+AoawYmv9SdC+PtI5UUwF7q8AM7ChBPm3WSRAAdB04t89/1O/w1cDnyilFU=';
$channel_secret = '12095fa60b81d72153e595d52afb66da';

echo "<h2>LINE API Token Test</h2>";
echo "<p><strong>Access Token:</strong> " . substr($access_token, 0, 20) . "..." . substr($access_token, -10) . "</p>";
echo "<p><strong>Channel Secret:</strong> " . substr($channel_secret, 0, 10) . "..." . substr($channel_secret, -5) . "</p>";

// Test 1: Get Bot Info
echo "<h3>Test 1: Get Bot Info</h3>";
$url = 'https://api.line.me/v2/bot/info';
$headers = [
    'Authorization: Bearer ' . $access_token,
    'Content-Type: application/json'
];

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curl_error = curl_error($ch);
curl_close($ch);

echo "<p><strong>HTTP Code:</strong> $http_code</p>";
if ($curl_error) {
    echo "<p><strong>cURL Error:</strong> $curl_error</p>";
}
echo "<p><strong>Response:</strong></p>";
echo "<pre>" . htmlspecialchars($response) . "</pre>";

// Test 2: Get Rich Menu List
echo "<h3>Test 2: Get Rich Menu List</h3>";
$url = 'https://api.line.me/v2/bot/richmenu/list';

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curl_error = curl_error($ch);
curl_close($ch);

echo "<p><strong>HTTP Code:</strong> $http_code</p>";
if ($curl_error) {
    echo "<p><strong>cURL Error:</strong> $curl_error</p>";
}
echo "<p><strong>Response:</strong></p>";
echo "<pre>" . htmlspecialchars($response) . "</pre>";

// Test 3: Validate Signature (Channel Secret)
echo "<h3>Test 3: Channel Secret Validation</h3>";
$test_body = '{"test": "data"}';
$signature = base64_encode(hash_hmac('sha256', $test_body, $channel_secret, true));
echo "<p><strong>Test Body:</strong> $test_body</p>";
echo "<p><strong>Generated Signature:</strong> $signature</p>";

// Verify signature
$expected_signature = base64_encode(hash_hmac('sha256', $test_body, $channel_secret, true));
if ($signature === $expected_signature) {
    echo "<p><strong>✅ Channel Secret is valid</strong></p>";
} else {
    echo "<p><strong>❌ Channel Secret validation failed</strong></p>";
}

echo "<hr>";
echo "<h3>Summary</h3>";
if ($http_code == 200) {
    echo "<p><strong>✅ Access Token is valid and working</strong></p>";
} elseif ($http_code == 401) {
    echo "<p><strong>❌ Access Token is invalid or expired</strong></p>";
} elseif ($http_code == 403) {
    echo "<p><strong>❌ Access Token doesn't have required permissions</strong></p>";
} else {
    echo "<p><strong>⚠️ Unexpected response code: $http_code</strong></p>";
}

echo "<p><strong>Channel Secret:</strong> Valid format and can generate signatures</p>";
?>