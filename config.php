<?php
// ===== config.php =====
if (session_status() === PHP_SESSION_NONE) { session_start(); }

// Base URL for assets/uploads
if (!defined('BASE_URL')) {
    $proto = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host  = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir   = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
    define('BASE_URL', $proto . '://' . $host . $dir);
}

// Error reporting (disable in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Timezone
date_default_timezone_set('Asia/Kolkata');

// Database
define('DB_PATH', __DIR__ . '/dk_associates.db');

// Upload directories
define('UPLOAD_DIR', 'uploads/');
define('PHOTO_DIR', UPLOAD_DIR . 'photos/');
define('DOCUMENT_DIR', UPLOAD_DIR . 'documents/');
define('QR_DIR', UPLOAD_DIR . 'qr/');

// Create directories if not exist
foreach ([UPLOAD_DIR, PHOTO_DIR, DOCUMENT_DIR, QR_DIR] as $dir) {
    if (!file_exists($dir)) {
        mkdir($dir, 0755, true);
    }
}

// Security
define('SESSION_TIMEOUT', 3600); // 1 hour
define('RATE_LIMIT', 60); // requests per minute
define('MAX_LOGIN_ATTEMPTS', 5);
define('LOCKOUT_TIME', 900); // 15 minutes

// Email (configure these)
define('SMTP_HOST', '');
define('SMTP_PORT', 587);
define('SMTP_USER', '');
define('SMTP_PASS', '');
define('FROM_EMAIL', 'noreply@hidk.in');
define('FROM_NAME', 'D K Associates');

// Redis (optional for session/cache)
define('REDIS_HOST', 'localhost');
define('REDIS_PORT', 6379);

// Function to log activities
function logActivity($action, $details = '') {
    global $db;
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
    $user_id = $_SESSION['admin_id'] ?? 0;
    
    $stmt = $db->prepare("INSERT INTO activity_log (user_id, action, details, ip_address, user_agent) 
                          VALUES (?, ?, ?, ?, ?)");
    $stmt->bindValue(1, $user_id);
    $stmt->bindValue(2, $action);
    $stmt->bindValue(3, $details);
    $stmt->bindValue(4, $ip);
    $stmt->bindValue(5, $user_agent);
    $stmt->execute();
}

// Function to send notification
function sendNotification($user_id, $type, $title, $message, $action_url = '') {
    global $db;
    $stmt = $db->prepare("INSERT INTO notifications (user_id, type, title, message, action_url) 
                          VALUES (?, ?, ?, ?, ?)");
    $stmt->bindValue(1, $user_id);
    $stmt->bindValue(2, $type);
    $stmt->bindValue(3, $title);
    $stmt->bindValue(4, $message);
    $stmt->bindValue(5, $action_url);
    $stmt->execute();
}

// Function to check rate limit
function checkRateLimit($key, $limit = RATE_LIMIT, $period = 60) {
    $cache_file = sys_get_temp_dir() . '/ratelimit_' . md5($key);
    $data = [];
    
    if (file_exists($cache_file)) {
        $data = json_decode(file_get_contents($cache_file), true);
        $data = array_filter($data, function($time) use ($period) {
            return $time > time() - $period;
        });
    }
    
    if (count($data) >= $limit) {
        return false;
    }
    
    $data[] = time();
    file_put_contents($cache_file, json_encode($data));
    return true;
}

// Function to ensure database has all required columns
function ensureDatabaseSchema($db) {
    try {
        $db->exec("BEGIN IMMEDIATE TRANSACTION");
        $res = $db->query("PRAGMA table_info(admin_users)");
    $cols = [];
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) { $cols[] = $row['name']; }
    
    $required_admin = [
        'is_online' => 'INTEGER DEFAULT 0',
        'last_activity' => 'DATETIME',
        'device_id' => 'TEXT',
        'monthly_salary' => 'REAL DEFAULT 0',
        'daily_rate' => 'REAL DEFAULT 0',
        'salary_basic' => 'REAL DEFAULT 0',
        'salary_allowance' => 'REAL DEFAULT 0',
        'salary_deductions' => 'REAL DEFAULT 0',
        'bank_name' => 'TEXT',
        'account_number' => 'TEXT',
        'ifsc_code' => 'TEXT',
        'upi_id' => 'TEXT',
        'offer_letter' => 'TEXT',
        'joining_letter' => 'TEXT',
        'id_proof' => 'TEXT',
        'banking_details' => 'TEXT'
    ];
    
    foreach ($required_admin as $col => $type) {
        if (!in_array($col, $cols)) {
            $db->exec("ALTER TABLE admin_users ADD COLUMN $col $type");
        }
    }
    
    $res = $db->query("PRAGMA table_info(chat_messages)");
    $cols = [];
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) { $cols[] = $row['name']; }
    
    $required_chat = [
        'device_id' => 'TEXT',
        'chat_stage' => 'TEXT',
        'chat_data' => 'TEXT',
        'is_queued' => 'INTEGER DEFAULT 0'
    ];
    
    foreach ($required_chat as $col => $type) {
        if (!in_array($col, $cols)) {
            $db->exec("ALTER TABLE chat_messages ADD COLUMN $col $type");
        }
    }
    
    $db->exec("CREATE TABLE IF NOT EXISTS chat_queue (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        session_id TEXT,
        device_id TEXT,
        message TEXT,
        chat_data TEXT,
        chat_stage TEXT,
        assigned_to INTEGER DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");
    
    $db->exec("CREATE TABLE IF NOT EXISTS login_attempts (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        ip_address TEXT,
        device_id TEXT,
        username TEXT,
        attempt_time DATETIME DEFAULT CURRENT_TIMESTAMP,
        success INTEGER DEFAULT 0
    )");
    
    $db->exec("CREATE TABLE IF NOT EXISTS activity_log (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        action TEXT,
        details TEXT,
        ip_address TEXT,
        user_agent TEXT,
        device_id TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");
    
    $db->exec("CREATE TABLE IF NOT EXISTS notifications (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER,
        type TEXT,
        title TEXT,
        message TEXT,
        is_read INTEGER DEFAULT 0,
        action_url TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");
    
    $db->exec("CREATE TABLE IF NOT EXISTS open_positions (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        title TEXT,
        location TEXT,
        type TEXT,
        salary TEXT,
        urgent INTEGER DEFAULT 0,
        description TEXT,
        requirements TEXT,
        is_active INTEGER DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");
    
    $db->exec("CREATE TABLE IF NOT EXISTS team_members (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT,
        position TEXT,
        bio TEXT,
        photo_url TEXT,
        display_order INTEGER DEFAULT 0,
        is_active INTEGER DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");

    $db->exec("CREATE TABLE IF NOT EXISTS pending_changes (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        table_name TEXT NOT NULL,
        record_id INTEGER NOT NULL,
        field_changes TEXT NOT NULL,
        requested_by INTEGER NOT NULL,
        status TEXT DEFAULT 'pending',
        reviewed_by INTEGER,
        reviewed_at DATETIME,
        review_note TEXT,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");

    $db->exec("CREATE TABLE IF NOT EXISTS daily_reports (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        user_id INTEGER NOT NULL,
        report_date DATE NOT NULL,
        content TEXT NOT NULL,
        tasks_completed TEXT,
        blockers TEXT,
        mood INTEGER DEFAULT 3,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(user_id, report_date)
    )");

    $res = $db->query("PRAGMA table_info(admin_users)");
    $cols = [];
    while ($row = $res->fetchArray(SQLITE3_ASSOC)) { $cols[] = $row['name']; }

    $geo_cols = [
        'geo_override_lat'    => 'REAL',
        'geo_override_lng'    => 'REAL',
        'geo_override_radius' => 'INTEGER',
        'reporting_head'      => 'INTEGER DEFAULT 0',
        'care_permission'     => 'INTEGER DEFAULT 0',
        'tech_permission'     => 'INTEGER DEFAULT 0',
        'admin_permission'    => 'INTEGER DEFAULT 0',
        'supervisor'          => 'INTEGER DEFAULT 0',
        'reporting_office'    => 'TEXT',
        'failed_login_count'  => 'INTEGER DEFAULT 0',
        'last_failed_login'   => 'DATETIME',
    ];
    foreach ($geo_cols as $col => $type) {
        if (!in_array($col, $cols)) {
            $db->exec("ALTER TABLE admin_users ADD COLUMN $col $type");
        }
    }

    $existing = $db->querySingle("SELECT COUNT(*) FROM site_settings WHERE setting_key LIKE 'geofence%'");
    if ($existing == 0) {
        $defaults = [
            ['geofence_enabled', '0', 'boolean'],
            ['geofence_lat',     '24.5374', 'text'],
            ['geofence_lng',     '81.2978', 'text'],
            ['geofence_radius',  '500', 'number'],
            ['geofence_address', 'Head Office, Rewa, MP', 'text'],
        ];
        foreach ($defaults as $d) {
            $db->exec("INSERT OR IGNORE INTO site_settings (setting_key, setting_value, setting_type) VALUES ('{$d[0]}', '{$d[1]}', '{$d[2]}')");
        }
    }
    $db->exec("COMMIT TRANSACTION");
} catch (Exception $e) {
    if (isset($db)) $db->exec("ROLLBACK TRANSACTION");
}
}

// Initialize Database Connection
try {
    // We use \SQLite3 to ensure we hit the global PHP class regardless of namespaces
    $db = new \SQLite3(DB_PATH);
    $db->busyTimeout(5000);
    $db->exec("PRAGMA journal_mode = WAL");
    ensureDatabaseSchema($db);
} catch (Exception $e) {
    die("Fatal Error: Could not connect to SQLite database. " . $e->getMessage());
}