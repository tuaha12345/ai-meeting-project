<?php
ini_set('display_errors', 0);
error_reporting(0);

require_once '../config/db.php';
header('Content-Type: application/json');

$raw = file_get_contents("php://input");
file_put_contents("../logs/get-available-slots.log", $raw . PHP_EOL, FILE_APPEND);

$input = json_decode($raw, true);

// tool call extract (supports both toolCallList and toolCalls)
$toolCall = null;
if (isset($input['message']['toolCallList'][0])) $toolCall = $input['message']['toolCallList'][0];
if (!$toolCall && isset($input['message']['toolCalls'][0])) $toolCall = $input['message']['toolCalls'][0];

if (!$toolCall) {
  echo json_encode(["results" => []]);
  exit;
}

$toolCallId = $toolCall['id'] ?? null;

// Fetch slots
$stmt = $pdo->query("
  SELECT id, start_at 
  FROM slots 
  WHERE is_booked = 0 
  ORDER BY start_at ASC 
  LIMIT 5
");
$slots = $stmt->fetchAll(PDO::FETCH_ASSOC);

$out = [];
foreach ($slots as $slot) {
  $out[] = [
    "slotId" => (int)$slot['id'],
    "time" => date("F j, Y g:i A", strtotime($slot['start_at']))
  ];
}

echo json_encode([
  "results" => [
    [
      "toolCallId" => $toolCallId,
      "result" => $out
    ]
  ]
]);