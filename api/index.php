<?php

declare(strict_types=1);

use App\AllatService;
use App\Auth;
use App\Db;
use App\ImageService;
require __DIR__ . '/vendor/autoload.php';

$config = require __DIR__ . '/config.php';
Auth::startSession($config['session_name']);

$app = Flight::app();
$app->set('flight.content_length', false);

$db = Db::connect($config['db']);
$allatok = new AllatService($db, $config['upload_url'], $config['upload_dir']);

$app->before('start', function () {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if (preg_match('#^https?://localhost(:\d+)?$#i', $origin)) {
        header('Access-Control-Allow-Origin: ' . $origin);
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Headers: Content-Type');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
});

$requireAuth = function () {
    if (!Auth::isLoggedIn()) {
        Flight::json(['hiba' => 'Bejelentkezés szükséges.'], 401);
        exit;
    }
};

$readJson = function (): array {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw ?: '{}', true);

    return is_array($data) ? $data : [];
};

Flight::route('GET /session', function () {
    Flight::json([
        'bejelentkezve' => Auth::isLoggedIn(),
        'nev' => $_SESSION['felhasznalo_nev'] ?? null,
    ]);
});

Flight::route('POST /belepes', function () use ($readJson, $db) {
    $body = $readJson();
    $nev = trim((string) ($body['nev'] ?? ''));
    $jelszo = (string) ($body['jelszo'] ?? '');
    if ($nev === '' || $jelszo === '') {
        Flight::json(['hiba' => 'Név és jelszó kötelező.'], 400);

        return;
    }
    if (!Auth::login($db, $nev, $jelszo)) {
        Flight::json(['hiba' => 'Hibás belépési adatok.'], 401);

        return;
    }
    Flight::json(['ok' => true, 'nev' => $nev]);
});

Flight::route('POST /kilepes', function () {
    Auth::logout();
    Flight::json(['ok' => true]);
});

Flight::route('GET /menhely', function () use ($db) {
    $row = $db->query('SELECT * FROM menhely ORDER BY id ASC LIMIT 1')->fetch();
    if (!$row) {
        Flight::json(['hiba' => 'Nincs menhely adat.'], 404);

        return;
    }
    unset($row['id']);
    Flight::json($row);
});

Flight::route('PUT /menhely', function () use ($requireAuth, $readJson, $db) {
    $requireAuth();
    $body = $readJson();
    $st = $db->prepare(
        'UPDATE menhely SET nev=?, iranyitoszam=?, varos=?, utca=?, hazszam=?, email=?, telefon=? WHERE id = (SELECT id FROM (SELECT id FROM menhely LIMIT 1) t)'
    );
    $st->execute([
        trim((string) ($body['nev'] ?? '')),
        trim((string) ($body['iranyitoszam'] ?? '')),
        trim((string) ($body['varos'] ?? '')),
        trim((string) ($body['utca'] ?? '')),
        trim((string) ($body['hazszam'] ?? '')),
        trim((string) ($body['email'] ?? '')),
        trim((string) ($body['telefon'] ?? '')),
    ]);
    Flight::json(['ok' => true]);
});

Flight::route('GET /allatok', function () use ($allatok) {
    Flight::json([
        'darab' => count($lista = $allatok->list($_GET)),
        'allatok' => $lista,
    ]);
});

Flight::route('GET /allatok/@id', function ($id) use ($allatok) {
    $row = $allatok->get((int) $id);
    if (!$row) {
        Flight::json(['hiba' => 'Nem található.'], 404);

        return;
    }
    Flight::json($row);
});

Flight::route('POST /allatok', function () use ($requireAuth, $readJson, $allatok) {
    $requireAuth();
    $body = $readJson();
    if (trim((string) ($body['nev'] ?? '')) === '') {
        Flight::json(['hiba' => 'A név kötelező.'], 400);

        return;
    }
    Flight::json($allatok->create($body), 201);
});

Flight::route('PUT /allatok/@id', function ($id) use ($requireAuth, $readJson, $allatok) {
    $requireAuth();
    $row = $allatok->update((int) $id, $readJson());
    if (!$row) {
        Flight::json(['hiba' => 'Nem található.'], 404);

        return;
    }
    Flight::json($row);
});

Flight::route('DELETE /allatok/@id', function ($id) use ($requireAuth, $allatok) {
    $requireAuth();
    if (!$allatok->delete((int) $id)) {
        Flight::json(['hiba' => 'Nem található.'], 404);

        return;
    }
    Flight::json(['ok' => true]);
});

Flight::route('POST /allatok/@id/kepek', function ($id) use ($requireAuth, $allatok, $config) {
    $requireAuth();
  $aid = (int) $id;
    if (!$allatok->get($aid)) {
        Flight::json(['hiba' => 'Nem található állat.'], 404);

        return;
    }
    if (empty($_FILES['kep'])) {
        Flight::json(['hiba' => 'Hiányzik a kep mező.'], 400);

        return;
    }
    try {
        $nev = ImageService::validateAndSave($_FILES['kep'], $config['upload_dir']);
        $kep = $allatok->addKep($aid, $nev);
        Flight::json($kep, 201);
    } catch (\Throwable $e) {
        Flight::json(['hiba' => $e->getMessage()], 400);
    }
});

Flight::route('PUT /allatok/@id/kepek/sorrend', function ($id) use ($requireAuth, $readJson, $allatok) {
    $requireAuth();
    $aid = (int) $id;
    if (!$allatok->get($aid)) {
        Flight::json(['hiba' => 'Nem található.'], 404);

        return;
    }
    $body = $readJson();
    $lista = $body['sorrend'] ?? null;
    if (!is_array($lista)) {
        Flight::json(['hiba' => 'sorrend tömb szükséges.'], 400);

        return;
    }
    try {
        $allatok->reorderKepek($aid, $lista);
        Flight::json($allatok->get($aid));
    } catch (\Throwable $e) {
        Flight::json(['hiba' => $e->getMessage()], 400);
    }
});

Flight::route('DELETE /kepek/@id', function ($id) use ($requireAuth, $allatok, $config) {
    $requireAuth();
    if (!$allatok->deleteKep((int) $id, $config['upload_dir'])) {
        Flight::json(['hiba' => 'Nem található.'], 404);

        return;
    }
    Flight::json(['ok' => true]);
});

Flight::start();