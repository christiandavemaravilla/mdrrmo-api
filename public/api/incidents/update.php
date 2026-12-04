<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, PATCH, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (!in_array($_SERVER['REQUEST_METHOD'], ['POST', 'PATCH'], true)) {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

// Parse JSON body first, falling back to $_POST
$rawBody = file_get_contents('php://input');
$data = [];
if (is_string($rawBody) && trim($rawBody) !== '') {
    $decoded = json_decode($rawBody, true);
    if (is_array($decoded)) {
        $data = $decoded;
    }
}
if (empty($data) && !empty($_POST)) {
    $data = $_POST;
}

$rawId = $data['incident_id'] ?? $data['id'] ?? null;
$incidentId = filter_var($rawId, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($incidentId === false) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Valid incident_id is required.']);
    exit;
}

$allowedStatuses = ['reported', 'under_assessment', 'dispatched', 'resolved'];
$status = strtolower(str_replace([' ', '-'], '_', trim((string)($data['status'] ?? ''))));
if (!in_array($status, $allowedStatuses, true)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid incident status.']);
    exit;
}

$assignedUnit = isset($data['assigned_unit']) && trim((string)$data['assigned_unit']) !== ''
    ? mb_substr(trim((string)$data['assigned_unit']), 0, 120)
    : null;

$dispatchNotes = isset($data['dispatch_notes']) && trim((string)$data['dispatch_notes']) !== ''
    ? mb_substr(trim((string)$data['dispatch_notes']), 0, 2000)
    : null;

try {
    // Replace with your Render database connection helper/credentials
    $dsn = getenv('DATABASE_URL') ?: 'pgsql:host=localhost;port=5432;dbname=mdrrmo';
    $dbUser = getenv('DB_USER') ?: 'postgres';
    $dbPass = getenv('DB_PASS') ?: '';

    // If DATABASE_URL is a postgres:// URI, parse it into a PDO DSN
    if (str_starts_with($dsn, 'postgres://') || str_starts_with($dsn, 'postgresql://')) {
        $parts = parse_url($dsn);
        $host = $parts['host'] ?? 'localhost';
        $port = $parts['port'] ?? 5432;
        $dbname = ltrim($parts['path'] ?? '', '/');
        $dsn = "pgsql:host={$host};port={$port};dbname={$dbname}";
        $dbUser = $parts['user'] ?? $dbUser;
        $dbPass = $parts['pass'] ?? $dbPass;
    }

    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    // Check existing record so we can preserve values when optional fields are null
    $checkStmt = $pdo->prepare('SELECT * FROM incidents WHERE incident_id = :id LIMIT 1');
    $checkStmt->execute([':id' => $incidentId]);
    $existing = $checkStmt->fetch();

    if (!$existing) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Incident not found.']);
        exit;
    }

    $finalUnit = $assignedUnit ?? $existing['assigned_unit'];
    $finalNotes = $dispatchNotes ?? $existing['dispatch_notes'];

    // Update using CURRENT_TIMESTAMP (works on both PostgreSQL and MySQL)
    $updateStmt = $pdo->prepare(
        'UPDATE incidents
         SET status = :status,
             assigned_unit = :assigned_unit,
             dispatch_notes = :dispatch_notes,
             updated_at = CURRENT_TIMESTAMP
         WHERE incident_id = :id'
    );
    $updateStmt->execute([
        ':status' => $status,
        ':assigned_unit' => $finalUnit,
        ':dispatch_notes' => $finalNotes,
        ':id' => $incidentId,
    ]);

    // Optional: insert into a dispatch_logs table if your schema has one
    // $logStmt = $pdo->prepare(
    //     'INSERT INTO dispatch_logs (incident_id, previous_status, new_status, assigned_unit, notes)
    //      VALUES (:incident_id, :prev_status, :new_status, :assigned_unit, :notes)'
    // );
    // $logStmt->execute([
    //     ':incident_id' => $incidentId,
    //     ':prev_status' => $existing['status'],
    //     ':new_status' => $status,
    //     ':assigned_unit' => $finalUnit,
    //     ':notes' => $dispatchNotes ?? ("Status changed from {$existing['status']} to {$status}."),
    // ]);

    $fetchStmt = $pdo->prepare('SELECT * FROM incidents WHERE incident_id = :id LIMIT 1');
    $fetchStmt->execute([':id' => $incidentId]);
    $updatedIncident = $fetchStmt->fetch();

    echo json_encode([
        'success' => true,
        'message' => 'Incident updated successfully.',
        'incident' => $updatedIncident,
    ]);
} catch (Throwable $e) {
    error_log('update.php error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to update incident on server.',
    ]);
}