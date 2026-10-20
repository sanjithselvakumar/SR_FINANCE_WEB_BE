<?php
// api/get/app.php - Retrieve latest Android App (APK) details or download file

require_once __DIR__ . '/../../config/cors.php';
require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../modules/post.php';

$uploadDir = __DIR__ . '/../../uploads/apk/';
$metadataFile = $uploadDir . 'metadata.json';
$defaultApkPath = $uploadDir . 'sr_finance_app.apk';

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

// Download request handling
if ((isset($_GET['download']) && $_GET['download'] == '1') || strpos($_SERVER['REQUEST_URI'] ?? '', 'download') !== false) {
    $apkPath = null;
    $downloadName = 'SR_Finance.apk';

    if (file_exists($metadataFile)) {
        $meta = json_decode(file_get_contents($metadataFile), true);
        if (!empty($meta['filePath']) && file_exists($uploadDir . $meta['filePath'])) {
            $apkPath = $uploadDir . $meta['filePath'];
            $downloadName = $meta['fileName'] ?? 'SR_Finance.apk';
        } elseif (file_exists($defaultApkPath)) {
            $apkPath = $defaultApkPath;
            $downloadName = $meta['fileName'] ?? 'SR_Finance.apk';
        }
    } elseif (file_exists($defaultApkPath)) {
        $apkPath = $defaultApkPath;
    }

    if (!$apkPath) {
        try {
            $stmt = $pdo->query("SELECT * FROM app_releases ORDER BY id DESC LIMIT 1");
            $dbRow = $stmt->fetch();
            if ($dbRow && !empty($dbRow['file_path']) && file_exists($uploadDir . $dbRow['file_path'])) {
                $apkPath = $uploadDir . $dbRow['file_path'];
                $downloadName = $dbRow['file_name'] ?? 'SR_Finance.apk';
            }
        } catch (Exception $e) {
            // DB fallback failed
        }
    }

    if ($apkPath && file_exists($apkPath)) {
        if (!headers_sent()) {
            header('Content-Description: File Transfer');
            header('Content-Type: application/vnd.android.package-archive');
            header('Content-Disposition: attachment; filename="' . basename($downloadName) . '"');
            header('Expires: 0');
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
            header('Pragma: public');
            header('Content-Length: ' . filesize($apkPath));
        }
        ob_clean();
        flush();
        readfile($apkPath);
        exit;
    } else {
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'No APK file has been uploaded yet.']);
        exit;
    }
}

// Normal info retrieval
$appData = null;

// Try database first
try {
    $stmt = $pdo->query("SELECT * FROM app_releases ORDER BY id DESC LIMIT 1");
    $dbRow = $stmt->fetch();
    if ($dbRow) {
        $realPath = $uploadDir . ($dbRow['file_path'] ?? 'sr_finance_app.apk');
        if (file_exists($realPath)) {
            $realSize = filesize($realPath);
            $appData = [
                'id' => (int)$dbRow['id'],
                'fileName' => $dbRow['file_name'],
                'fileSize' => $realSize,
                'fileSizeFormatted' => format_apk_bytes($realSize),
                'version' => $dbRow['version_name'] ?: '1.0.0',
                'versionCode' => (int)($dbRow['version_code'] ?: 1),
                'releaseNotes' => $dbRow['release_notes'] ?? '',
                'uploadedAt' => $dbRow['created_at'],
                'downloadUrl' => '/api/v1/app?download=1',
                'hasApp' => true
            ];
        }
    }
} catch (Exception $e) {
    // Database fallback
}

// Fallback to metadata.json file if not in DB
if (!$appData && file_exists($metadataFile)) {
    $meta = json_decode(file_get_contents($metadataFile), true);
    if ($meta && !empty($meta['fileName'])) {
        $filePath = $uploadDir . ($meta['filePath'] ?? 'sr_finance_app.apk');
        if (file_exists($filePath)) {
            $size = filesize($filePath);
            $appData = [
                'id' => 1,
                'fileName' => $meta['fileName'],
                'fileSize' => $size,
                'fileSizeFormatted' => format_apk_bytes($size),
                'version' => $meta['version'] ?? '1.0.0',
                'versionCode' => $meta['versionCode'] ?? 1,
                'releaseNotes' => $meta['releaseNotes'] ?? '',
                'uploadedAt' => $meta['uploadedAt'] ?? date('Y-m-d H:i:s'),
                'downloadUrl' => '/api/v1/app?download=1',
                'hasApp' => true
            ];
        }
    }
}

// Fallback to disk check if default APK file exists
if (!$appData && file_exists($defaultApkPath)) {
    $size = filesize($defaultApkPath);
    $appData = [
        'id' => 1,
        'fileName' => 'SR_Finance_v1.0.apk',
        'fileSize' => $size,
        'fileSizeFormatted' => format_apk_bytes($size),
        'version' => '1.0.0',
        'versionCode' => 1,
        'releaseNotes' => 'Android APK application build',
        'uploadedAt' => date('Y-m-d H:i:s', filemtime($defaultApkPath)),
        'downloadUrl' => '/api/v1/app?download=1',
        'hasApp' => true
    ];
}

// Empty state
if (!$appData) {
    $appData = [
        'hasApp' => false,
        'fileName' => null,
        'fileSize' => 0,
        'fileSizeFormatted' => '0 MB',
        'version' => '1.0.0',
        'uploadedAt' => null,
        'downloadUrl' => null
    ];
}

json_response(true, 'App information retrieved', $appData);
