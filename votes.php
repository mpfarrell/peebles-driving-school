<?php
header('Content-Type: application/json; charset=utf-8');

$filePath = __DIR__ . '/data/votes.json';
$dirPath = dirname($filePath);
if (!is_dir($dirPath)) {
    mkdir($dirPath, 0755, true);
}
if (!file_exists($filePath)) {
    file_put_contents($filePath, json_encode(['test_day_poll' => []], JSON_PRETTY_PRINT), LOCK_EX);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $raw = file_get_contents($filePath);
    echo $raw ?: json_encode(['test_day_poll' => []]);
    exit;
}

if ($method === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);
    $pollKey = preg_replace('/[^a-zA-Z0-9_-]/', '', $input['poll'] ?? 'test_day_poll');
    $option = trim((string)($input['option'] ?? ''));

    if ($option === '' || mb_strlen($option) > 120) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid vote option']);
        exit;
    }

    $fp = fopen($filePath, 'c+');
    if (!$fp || !flock($fp, LOCK_EX)) {
        http_response_code(500);
        echo json_encode(['error' => 'Could not lock votes file']);
        exit;
    }

    $size = filesize($filePath);
    $content = $size > 0 ? fread($fp, $size) : '';
    $data = json_decode($content, true);
    if (!is_array($data)) {
        $data = ['test_day_poll' => []];
    }
    if (!isset($data[$pollKey]) || !is_array($data[$pollKey])) {
        $data[$pollKey] = [];
    }

    $data[$pollKey][$option] = (int)($data[$pollKey][$option] ?? 0) + 1;

    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);

    echo json_encode(['ok' => true, 'votes' => $data[$pollKey]]);
    exit;
}

http_response_code(405);
echo json_encode(['error' => 'Method not allowed']);