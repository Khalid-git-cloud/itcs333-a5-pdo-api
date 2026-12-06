<?php
declare(strict_types=1);

/**
 * ITCS333 A5 starter — implement the products CRUD API per README contract.
 * Use db() from src/db.php and PREPARED STATEMENTS for all queries.
 */

header('Content-Type: application/json');

require_once __DIR__ . '/../../src/db.php';

$pdo = db();
$method = $_SERVER['REQUEST_METHOD'];

function sendJson(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload);
    exit;
}

function parsePositiveId(?string $rawId): ?int
{
    if ($rawId === null || $rawId === '') {
        return null;
    }
    if (filter_var($rawId, FILTER_VALIDATE_INT) === false) {
        return null;
    }
    $id = (int)$rawId;
    return $id > 0 ? $id : null;
}

function normalizeProductRow(array $row): array
{
    return [
        'id' => (int)$row['id'],
        'name' => (string)$row['name'],
        'price' => (float)$row['price'],
        'stock' => (int)$row['stock'],
    ];
}

function readJsonBody(): ?array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return null;
    }
    return $decoded;
}

function validateProductInput(array $data, bool $isCreate): array
{
    $errors = [];

    if ($isCreate || array_key_exists('name', $data)) {
        $name = $data['name'] ?? null;
        if (!is_string($name)) {
            $errors['name'] = 'name is required and must be a string';
        } else {
            $trimmed = trim($name);
            $len = mb_strlen($trimmed);
            if ($len < 1 || $len > 100) {
                $errors['name'] = 'name must be between 1 and 100 characters';
            }
        }
    }

    if ($isCreate || array_key_exists('price', $data)) {
        $price = $data['price'] ?? null;
        if (!is_int($price) && !is_float($price)) {
            $errors['price'] = 'price is required and must be a number';
        } elseif (is_float($price) && (is_nan($price) || is_infinite($price))) {
            $errors['price'] = 'price must be a finite number';
        } elseif ($price < 0) {
            $errors['price'] = 'price must be greater than or equal to 0';
        }
    }

    if ($isCreate || array_key_exists('stock', $data)) {
        $stock = $data['stock'] ?? ($isCreate ? 0 : null);
        if (!is_int($stock)) {
            $errors['stock'] = 'stock must be an integer';
        } elseif ($stock < 0) {
            $errors['stock'] = 'stock must be greater than or equal to 0';
        }
    }

    return $errors;
}

function findProductById(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT id, name, price, stock FROM products WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row === false ? null : normalizeProductRow($row);
}

try {
    if ($method === 'GET') {
        if (isset($_GET['id'])) {
            $id = parsePositiveId((string)$_GET['id']);
            if ($id === null) {
                sendJson(404, ['error' => 'not found']);
            }
            $product = findProductById($pdo, $id);
            if ($product === null) {
                sendJson(404, ['error' => 'not found']);
            }
            sendJson(200, $product);
        }

        $stmt = $pdo->prepare('SELECT id, name, price, stock FROM products ORDER BY id ASC');
        $stmt->execute();
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $products = array_map('normalizeProductRow', $rows);
        sendJson(200, $products);
    }

    if ($method === 'POST') {
        $input = readJsonBody();
        if ($input === null) {
            sendJson(422, ['error' => 'validation', 'fields' => ['body' => 'invalid JSON']]);
        }

        $errors = validateProductInput($input, true);
        if (!empty($errors)) {
            sendJson(422, ['error' => 'validation', 'fields' => $errors]);
        }

        $name = trim((string)$input['name']);
        $price = (float)$input['price'];
        $stock = array_key_exists('stock', $input) ? (int)$input['stock'] : 0;

        $stmt = $pdo->prepare(
            'INSERT INTO products (name, price, stock) VALUES (:name, :price, :stock)'
        );
        $stmt->execute([
            ':name' => $name,
            ':price' => $price,
            ':stock' => $stock,
        ]);

        $newId = (int)$pdo->lastInsertId();
        $created = findProductById($pdo, $newId);
        sendJson(201, $created ?? [
            'id' => $newId,
            'name' => $name,
            'price' => $price,
            'stock' => $stock,
        ]);
    }

    if ($method === 'PUT') {
        $id = isset($_GET['id']) ? parsePositiveId((string)$_GET['id']) : null;
        if ($id === null) {
            sendJson(404, ['error' => 'not found']);
        }

        $existing = findProductById($pdo, $id);
        if ($existing === null) {
            sendJson(404, ['error' => 'not found']);
        }

        $input = readJsonBody();
        if ($input === null) {
            sendJson(422, ['error' => 'validation', 'fields' => ['body' => 'invalid JSON']]);
        }

        $errors = validateProductInput($input, false);
        if (!empty($errors)) {
            sendJson(422, ['error' => 'validation', 'fields' => $errors]);
        }

        $name = array_key_exists('name', $input) ? trim((string)$input['name']) : $existing['name'];
        $price = array_key_exists('price', $input) ? (float)$input['price'] : $existing['price'];
        $stock = array_key_exists('stock', $input) ? (int)$input['stock'] : $existing['stock'];

        $stmt = $pdo->prepare(
            'UPDATE products SET name = :name, price = :price, stock = :stock WHERE id = :id'
        );
        $stmt->execute([
            ':name' => $name,
            ':price' => $price,
            ':stock' => $stock,
            ':id' => $id,
        ]);

        $updated = findProductById($pdo, $id);
        sendJson(200, $updated ?? [
            'id' => $id,
            'name' => $name,
            'price' => $price,
            'stock' => $stock,
        ]);
    }

    if ($method === 'DELETE') {
        $id = isset($_GET['id']) ? parsePositiveId((string)$_GET['id']) : null;
        if ($id === null) {
            sendJson(404, ['error' => 'not found']);
        }

        $existing = findProductById($pdo, $id);
        if ($existing === null) {
            sendJson(404, ['error' => 'not found']);
        }

        $stmt = $pdo->prepare('DELETE FROM products WHERE id = :id');
        $stmt->execute([':id' => $id]);

        sendJson(200, ['deleted' => true]);
    }

    sendJson(405, ['error' => 'method not allowed']);
} catch (Throwable $e) {
    sendJson(500, ['error' => 'internal server error']);
}