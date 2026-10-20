<?php
// api/post/app.php - Upload, manage or delete Android App (APK) file (Admin only)

// Expand limits dynamically for APK files
ini_set('upload_max_filesize', '100M');
ini_set('post_max_size', '100M');
ini_set('memory_limit', '256M');
ini_set('max_execution_time', '300');

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$user = require_auth($pdo);
require_admin($user);

$uploadDir = __DIR__ . '/../../uploads/apk/';
if (!is_dir($uploadDir)) {
    @mkdir($uploadDir, 0777, true);
}
$metadataFile = $uploadDir . 'metadata.json';

// Ensure table exists in database
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `app_releases` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `version_name` VARCHAR(50) DEFAULT '1.0.0',
            `version_code` INT DEFAULT 1,
            `file_name` VARCHAR(255) NOT NULL,
            `file_path` VARCHAR(255) NOT NULL,
            `file_size` BIGINT NOT NULL,
            `uploaded_by` INT NULL,
            `release_notes` TEXT NULL,
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
} catch (Exception $e) {
    // Ignore schema check error
}

function format_apk_bytes($bytes, $precision = 1) {
    $units = ['B', 'KB', 'MB', 'GB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, $precision) . ' ' . $units[$pow];
}

$input = get_json_input();
$action = $input['action'] ?? $_POST['action'] ?? 'upload';

// ----------------------------------------------------
// 1. DELETE ACTION
// ----------------------------------------------------
if ($action === 'delete') {
    $files = glob($uploadDir . '*');
    if ($files) {
        foreach ($files as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    try {
        $pdo->exec("DELETE FROM app_releases");
    } catch (Exception $e) {}

    json_response(true, 'APK file removed successfully', [
        'hasApp' => false,
        'fileName' => null,
        'fileSize' => 0,
        'fileSizeFormatted' => '0 MB',
        'version' => '1.0.0',
        'uploadedAt' => null,
        'downloadUrl' => null
    ]);
}

// ----------------------------------------------------
// 2. UPLOAD ACTION
// ----------------------------------------------------
if (empty($_FILES['apk_file'])) {
    json_response(false, 'No APK file uploaded. Please select a .apk file.', null, 422);
}

$file = $_FILES['apk_file'];

if ($file['error'] !== UPLOAD_ERR_OK) {
    $errCode = $file['error'];
    $msg = 'File upload error (Code: ' . $errCode . ')';
    if ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
        $msg = 'The APK file is larger than the server allows. Maximum allowed size is 40MB.';
    } elseif ($errCode === UPLOAD_ERR_NO_FILE) {
        $msg = 'No file was selected for upload.';
    }
    json_response(false, $msg, null, 422);
}

$originalName = basename($file['name']);
$fileExt = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

// Enforce .apk extension
if ($fileExt !== 'apk') {
    json_response(false, 'Invalid file extension. Only Android APK (.apk) packages are permitted.', null, 422);
}

// Read version if provided or extract from filename
$versionName = trim($_POST['version'] ?? '');
if ($versionName === '') {
    if (preg_match('/v?(\d+\.\d+(\.\d+)?)/i', $originalName, $matches)) {
        $versionName = $matches[1];
    } else {
        $versionName = '1.0.0';
    }
}

$versionCode = isset($_POST['versionCode']) ? (int)$_POST['versionCode'] : 1;
$releaseNotes = trim($_POST['releaseNotes'] ?? 'Updated Android APK build');

// Destination path
$targetFileName = 'sr_finance_app.apk';
$targetFilePath = $uploadDir . $targetFileName;

if (!move_uploaded_file($file['tmp_name'], $targetFilePath)) {
    json_response(false, 'Failed to save the APK file on server storage.', null, 500);
}

$fileSize = filesize($targetFilePath);
$uploadedAt = date('Y-m-d H:i:s');

// Save metadata file for resilient file-system persistence
$metadata = [
    'fileName' => $originalName,
    'filePath' => $targetFileName,
    'fileSize' => $fileSize,
    'version' => $versionName,
    'versionCode' => $versionCode,
    'releaseNotes' => $releaseNotes,
    'uploadedAt' => $uploadedAt,
    'uploadedBy' => $user['id'] ?? 1
];
@file_put_contents($metadataFile, json_encode($metadata, JSON_PRETTY_PRINT));

// Save to Database
try {
    $stmt = $pdo->prepare("
        INSERT INTO app_releases (version_name, version_code, file_name, file_path, file_size, uploaded_by, release_notes, created_at)
        VALUES (:version_name, :version_code, :file_name, :file_path, :file_size, :uploaded_by, :release_notes, :created_at)
    ");
    $stmt->execute([
        'version_name' => $versionName,
        'version_code' => $versionCode,
        'file_name' => $originalName,
        'file_path' => $targetFileName,
        'file_size' => $fileSize,
        'uploaded_by' => $user['id'] ?? 1,
        'release_notes' => $releaseNotes,
        'created_at' => $uploadedAt
    ]);
} catch (Exception $e) {
    // Continue even if database insert fails
}

$responsePayload = [
    'hasApp' => true,
    'fileName' => $originalName,
    'fileSize' => $fileSize,
    'fileSizeFormatted' => format_apk_bytes($fileSize),
    'version' => $versionName,
    'versionCode' => $versionCode,
    'releaseNotes' => $releaseNotes,
    'uploadedAt' => $uploadedAt,
    'downloadUrl' => '/api/v1/app?download=1'
];

json_response(true, 'App APK uploaded successfully!', $responsePayload);
