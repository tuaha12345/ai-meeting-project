<?php
ini_set('display_errors', 0);
error_reporting(0);

require_once '../config/db.php';
header('Content-Type: application/json');

$raw = file_get_contents("php://input");
file_put_contents("../logs/book-meeting.log", $raw . PHP_EOL, FILE_APPEND);

$input = json_decode($raw, true);

// tool call extract
$toolCall = null;
if (isset($input['message']['toolCallList'][0])) $toolCall = $input['message']['toolCallList'][0];
if (!$toolCall && isset($input['message']['toolCalls'][0])) $toolCall = $input['message']['toolCalls'][0];

if (!$toolCall) {
  echo json_encode(["results" => []]);
  exit;
}

$toolCallId = $toolCall['id'] ?? null;

// arguments can be object already
$args = $toolCall['function']['arguments'] ?? [];
if (is_string($args)) $args = json_decode($args, true);

$slotId = (int)($args['slotId'] ?? 0);

// For Dashboard "Talk to Assistant" tests: default userId=1
$call = $input['message']['call'] ?? [];
$userId = $call['assistantOverrides']['variableValues']['userId'] ?? 1;
$userId = (int)$userId;

if (!$slotId || !$userId) {
  $result = ["success" => false, "message" => "Missing slotId or userId"];
} else {

  $pdo->beginTransaction();

  $stmt = $pdo->prepare("SELECT id FROM slots WHERE id = ? AND is_booked = 0 FOR UPDATE");
  $stmt->execute([$slotId]);

  if ($stmt->fetch()) {

    $pdo->prepare("UPDATE slots SET is_booked = 1, booked_by_user_id = ? WHERE id = ?")
        ->execute([$userId, $slotId]);

    $pdo->prepare("INSERT INTO meetings (user_id, slot_id) VALUES (?, ?)")
        ->execute([$userId, $slotId]);

    $pdo->commit();

    $result = ["success" => true];

  } else {
    $pdo->rollBack();
    $result = ["success" => false, "message" => "Slot already booked"];
  }
}

echo json_encode([
  "results" => [
    [
      "toolCallId" => $toolCallId,
      "result" => $result
    ]
  ]
]);