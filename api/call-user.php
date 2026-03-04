<?php
require_once '../config/db.php';
require_once '../config/config.php';

header('Content-Type: application/json');

// Read JSON body (if sent as raw JSON)
$input = json_decode(file_get_contents("php://input"), true);

// Support both form-data and JSON
$userId = $_POST['user_id'] ?? $input['user_id'] ?? null;

if (!$userId) {
    echo json_encode([
        "success" => false,
        "error" => "Missing user_id"
    ]);
    exit;
}

// Validate numeric ID
if (!is_numeric($userId)) {
    echo json_encode([
        "success" => false,
        "error" => "Invalid user_id"
    ]);
    exit;
}

try {

    // Fetch user
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        echo json_encode([
            "success" => false,
            "error" => "User not found"
        ]);
        exit;
    }

    // Validate phone number
    if (empty($user['phone_e164'])) {
        echo json_encode([
            "success" => false,
            "error" => "User has no valid phone number"
        ]);
        exit;
    }

    // Prepare Vapi call data
    $data = [
        "assistantId" => VAPI_ASSISTANT_ID,
        "phoneNumberId" => VAPI_PHONE_NUMBER_ID,
        "customer" => [
            "number" => $user['phone_e164']
        ],
        "assistantOverrides" => [
            "variableValues" => [
                "userId"    => (string)$user['id'],
                "userName"  => $user['name'],
                "userPhone" => $user['phone_e164']
            ]
        ]
    ];

    // Initialize cURL
    $ch = curl_init("https://api.vapi.ai/call");

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            "Authorization: Bearer " . VAPI_API_KEY,
            "Content-Type: application/json"
        ],
        CURLOPT_POSTFIELDS => json_encode($data),
        CURLOPT_TIMEOUT => 30
    ]);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if (curl_errno($ch)) {
        $error = curl_error($ch);
        curl_close($ch);

        echo json_encode([
            "success" => false,
            "error" => "cURL Error: " . $error
        ]);
        exit;
    }

    curl_close($ch);

    // Log response
    file_put_contents(
        "../logs/vapi-call.log",
        date("Y-m-d H:i:s") . " - " . $response . PHP_EOL,
        FILE_APPEND
    );

    // Decode Vapi response
    $decodedResponse = json_decode($response, true);

    if ($httpCode >= 200 && $httpCode < 300) {
        echo json_encode([
            "success" => true,
            "message" => "Call initiated successfully",
            "vapi_response" => $decodedResponse
        ]);
    } else {
        echo json_encode([
            "success" => false,
            "error" => "Vapi API error",
            "status_code" => $httpCode,
            "vapi_response" => $decodedResponse
        ]);
    }

} catch (Exception $e) {

    echo json_encode([
        "success" => false,
        "error" => $e->getMessage()
    ]);
}