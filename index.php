<?php

// Force all errors to be displayed
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Log errors to file
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/php_errors.log');

// Create a debug log function
function debug_log($msg) {
    error_log(date('Y-m-d H:i:s') . ' - ' . $msg . PHP_EOL, 3, __DIR__ . '/debug.log');
}

debug_log('Page loaded with tab: ' . ($_GET['tab'] ?? 'none'));

// Enable error reporting for debugging (remove in production)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// ===== DATABASE CONNECTION =====
try {
    // Check if config.php exists
    if (!file_exists('config.php')) {
        throw new Exception('config.php file not found. Please create it with DB_PATH constant.');
    }
    
    require_once 'config.php';
    
    // Check if DB_PATH is defined
    if (!defined('DB_PATH')) {
        throw new Exception('DB_PATH constant not defined in config.php');
    }
    
    // Check if data directory exists, create if not
    $dataDir = dirname(DB_PATH);
    if (!file_exists($dataDir)) {
        if (!mkdir($dataDir, 0755, true)) {
            throw new Exception('Failed to create data directory');
        }
    }
    
    // Check if directory is writable
    if (!is_writable($dataDir)) {
        throw new Exception('Data directory is not writable');
    }
    
    $db = new SQLite3(DB_PATH);
    $db->enableExceptions(true);
    $db->busyTimeout(5000);
    $db->exec("PRAGMA journal_mode = WAL");

    $db->exec("BEGIN IMMEDIATE TRANSACTION");
    // Create tables if they don't exist
    $tables = [
        'applications' => "CREATE TABLE IF NOT EXISTS applications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            form_type TEXT,
            name TEXT,
            father_husband_name TEXT,
            dob TEXT,
            gender TEXT,
            marital_status TEXT,
            phone TEXT,
            email TEXT,
            current_address TEXT,
            permanent_address TEXT,
            qualification TEXT,
            experience TEXT,
            post_applied TEXT,
            computer_skills TEXT,
            availability TEXT,
            communication_skills TEXT,
            business_name TEXT,
            work_locality TEXT,
            skill_description TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )",
        
        'service_enquiries' => "CREATE TABLE IF NOT EXISTS service_enquiries (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT,
            phone TEXT,
            email TEXT,
            service_date TEXT,
            service_category TEXT,
            service_description TEXT,
            address TEXT,
            status TEXT DEFAULT 'pending',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )",
        
        'general_contacts' => "CREATE TABLE IF NOT EXISTS general_contacts (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT,
            email TEXT,
            phone TEXT,
            subject TEXT,
            message TEXT,
            status TEXT DEFAULT 'pending',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )",
        
        'open_positions' => "CREATE TABLE IF NOT EXISTS open_positions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT,
            location TEXT,
            type TEXT,
            salary TEXT,
            description TEXT,
            requirements TEXT,
            urgent INTEGER DEFAULT 0,
            is_active INTEGER DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )",
        
        'chat_messages' => "CREATE TABLE IF NOT EXISTS chat_messages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            session_id TEXT,
            sender_type TEXT,
            sender_name TEXT,
            message TEXT,
            receiver_type TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )",
        
        'team_members' => "CREATE TABLE IF NOT EXISTS team_members (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT,
            position TEXT,
            bio TEXT,
            photo_url TEXT,
            display_order INTEGER DEFAULT 0,
            is_active INTEGER DEFAULT 1,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )",
        
        'site_settings' => "CREATE TABLE IF NOT EXISTS site_settings (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            setting_key TEXT UNIQUE,
            setting_value TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )",
        
        'chat_sessions' => "CREATE TABLE IF NOT EXISTS chat_sessions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            session_id TEXT UNIQUE,
            guest_name TEXT,
            guest_email TEXT,
            guest_phone TEXT,
            contact_reason TEXT,
            device_id TEXT,
            status TEXT DEFAULT 'active',
            assigned_to INTEGER DEFAULT 0,
            last_activity DATETIME,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )",
        
        'chat_queue' => "CREATE TABLE IF NOT EXISTS chat_queue (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            session_id TEXT,
            agent_id INTEGER DEFAULT 0,
            status TEXT DEFAULT 'waiting',
            assigned_at DATETIME,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )",
        
        'admin_users' => "CREATE TABLE IF NOT EXISTS admin_users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            username TEXT UNIQUE,
            password_hash TEXT,
            full_name TEXT,
            email TEXT,
            role TEXT DEFAULT 'staff',
            care_permission INTEGER DEFAULT 0,
            is_active INTEGER DEFAULT 1,
            last_login DATETIME,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        )"
    ];
    
    foreach ($tables as $tableName => $createSql) {
        $db->exec($createSql);
    }
    
    // Insert default settings if not exists
    $defaultSettings = [
        ['site_logo', '🏢'],
        ['site_favicon', 'https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/icons/building.svg'],
        ['site_title', 'D K Associates'],
        ['site_tagline', 'Workforce for Everyday Help'],
        ['company_phone', '07662-455311'],
        ['company_whatsapp', '+919329578335'],
        ['company_email', 'care@hidk.in'],
        ['company_address', '2nd Floor, Utopia Tower, Above Shriram Finance, Near College Chowk Flyover, Rewa, MP - 486001'],
        ['company_hours', '7 Days: 10:00 AM - 6:30 PM'],
        ['founded_year', '2025']
    ];
    
    foreach ($defaultSettings as $setting) {
        $stmt = $db->prepare("INSERT OR IGNORE INTO site_settings (setting_key, setting_value) VALUES (?, ?)");
        $stmt->bindValue(1, $setting[0]);
        $stmt->bindValue(2, $setting[1]);
        $stmt->execute();
    }
    
    // Insert sample team members if none exist
    $count = $db->querySingle("SELECT COUNT(*) FROM team_members");
    if ($count == 0) {
        $sampleTeam = [
            ['Rajesh Kumar', 'Founder & CEO', '20+ years in workforce management', 'https://via.placeholder.com/300x250?text=Rajesh', 1],
            ['Priya Sharma', 'Operations Director', 'Expert in service delivery', 'https://via.placeholder.com/300x250?text=Priya', 2],
            ['Amit Patel', 'Client Relations Head', 'Ensuring customer satisfaction', 'https://via.placeholder.com/300x250?text=Amit', 3]
        ];
        
        foreach ($sampleTeam as $member) {
            $stmt = $db->prepare("INSERT INTO team_members (name, position, bio, photo_url, display_order, is_active) VALUES (?, ?, ?, ?, ?, 1)");
            $stmt->bindValue(1, $member[0]);
            $stmt->bindValue(2, $member[1]);
            $stmt->bindValue(3, $member[2]);
            $stmt->bindValue(4, $member[3]);
            $stmt->bindValue(5, $member[4]);
            $stmt->execute();
        }
    }
    
    // Insert sample job positions if none exist
    $count = $db->querySingle("SELECT COUNT(*) FROM open_positions");
    if ($count == 0) {
        $sampleJobs = [
            ['Electrician', 'Rewa', 'Full-time', '₹15,000 - ₹25,000', 'Electrical repairs and maintenance', 'Experience in residential/commercial wiring', 1],
            ['Home Tutor', 'Rewa', 'Part-time', '₹8,000 - ₹15,000', 'Teach students from classes 1-10', 'Graduate with teaching experience', 0],
            ['Driver', 'Rewa', 'Full-time', '₹12,000 - ₹18,000', 'Personal/cab driver needed', 'Valid license, 3+ years experience', 0]
        ];
        
        foreach ($sampleJobs as $job) {
            $stmt = $db->prepare("INSERT INTO open_positions (title, location, type, salary, description, requirements, urgent, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)");
            $stmt->bindValue(1, $job[0]);
            $stmt->bindValue(2, $job[1]);
            $stmt->bindValue(3, $job[2]);
            $stmt->bindValue(4, $job[3]);
            $stmt->bindValue(5, $job[4]);
            $stmt->bindValue(6, $job[5]);
            $stmt->bindValue(7, $job[6]);
            $stmt->execute();
        }
    }
    
    $db->exec("COMMIT TRANSACTION");
    
} catch (Exception $e) {
    die("Database setup failed: " . $e->getMessage() . "<br>Please check your installation.");
}

// Start session safely
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ===== HELPER FUNCTIONS =====
function getImageUrl($logo, $default = '') {
    if (filter_var($logo, FILTER_VALIDATE_URL) || (strpos($logo, '/') === 0 && file_exists($_SERVER['DOCUMENT_ROOT'] . $logo))) {
        return $logo;
    }
    return '';
}

if (!function_exists('sendNotification')) {
    function sendNotification($userId, $type, $title, $message) {
        // For now, just return true
        return true;
    }
}

function validatePhone($phone) { 
    return preg_match('/^[0-9]{10}$/', $phone); 
}

function validateName($name) { 
    return preg_match('/^[a-zA-Z\s\.\-]{2,100}$/', $name); 
}

function validateEmail($email) { 
    return filter_var($email, FILTER_VALIDATE_EMAIL); 
}

function getSetting($db, $key, $default = '') {
    try {
        $stmt = $db->prepare("SELECT setting_value FROM site_settings WHERE setting_key = ?");
        $stmt->bindValue(1, $key);
        $result = $stmt->execute();
        $row = $result->fetchArray(SQLITE3_ASSOC);
        return $row ? $row['setting_value'] : $default;
    } catch (Exception $e) {
        return $default;
    }
}

// Get site settings
$site_logo = getSetting($db, 'site_logo', '🏢');
$site_favicon = getSetting($db, 'site_favicon', 'https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/icons/building.svg');
$site_title = getSetting($db, 'site_title', 'D K Associates');
$site_tagline = getSetting($db, 'site_tagline', 'Workforce for Everyday Help');
$company_phone = getSetting($db, 'company_phone', '07662-455311');
$company_whatsapp = getSetting($db, 'company_whatsapp', '+919329578335');
$company_email = getSetting($db, 'company_email', 'care@hidk.in');
$company_address = getSetting($db, 'company_address', '2nd Floor, Utopia Tower, Above Shriram Finance, Near College Chowk Flyover, Rewa, MP - 486001');
$company_hours = getSetting($db, 'company_hours', '7 Days: 10:00 AM - 6:30 PM');
$founded_year = getSetting($db, 'founded_year', '2025');

// Visitor Counter Class
class VisitorCounter {
    private $dataFile = 'data/visitor_data.json';
    private $onlineFile = 'data/online_users.json';
    private $onlineTimeout = 300;
    private $ip;

    public function __construct() {
        $this->ip = $this->getVisitorIP();
        $this->initializeFiles();
    }

    private function getVisitorIP() {
        $ip = '';
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) $ip = $_SERVER['HTTP_CLIENT_IP'];
        elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) $ip = $_SERVER['HTTP_X_FORWARDED_FOR'];
        else $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        return $ip;
    }

    private function initializeFiles() {
        $defaultData = ['total' => 0, 'today' => 0, 'total_visits' => 0, 'today_visits' => 0, 'date' => date('Y-m-d'), 'unique_ips' => []];
        
        if (!file_exists($this->dataFile)) {
            file_put_contents($this->dataFile, json_encode($defaultData));
        }
        
        if (!file_exists($this->onlineFile)) {
            file_put_contents($this->onlineFile, json_encode(['users' => []]));
        }
    }

    public function updateCounters() {
        if (!file_exists($this->dataFile)) return;
        
        $data = json_decode(file_get_contents($this->dataFile), true);
        $today = date('Y-m-d');

        if ($data['date'] !== $today) {
            $data['today'] = 0;
            $data['today_visits'] = 0;
            $data['date'] = $today;
            $data['unique_ips'] = [];
        }

        $data['total_visits']++;
        $data['today_visits']++;

        if (!in_array($this->ip, $data['unique_ips'])) {
            $data['unique_ips'][] = $this->ip;
            $data['today']++;
            $data['total']++;
        }

        file_put_contents($this->dataFile, json_encode($data));
        $this->updateOnlineUsers();
    }

    private function updateOnlineUsers() {
        if (!file_exists($this->onlineFile)) return;
        
        $data = json_decode(file_get_contents($this->onlineFile), true);
        $currentTime = time();
        $validUsers = [];

        foreach ($data['users'] as $user) {
            if (($currentTime - $user['last_seen']) < $this->onlineTimeout) {
                $validUsers[] = $user;
            }
        }

        $userFound = false;
        foreach ($validUsers as &$user) {
            if ($user['ip'] === $this->ip) {
                $user['last_seen'] = $currentTime;
                $userFound = true;
                break;
            }
        }

        if (!$userFound) {
            $validUsers[] = [
                'ip' => $this->ip, 
                'last_seen' => $currentTime, 
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown'
            ];
        }

        $data['users'] = $validUsers;
        file_put_contents($this->onlineFile, json_encode($data));
    }

    public function getCounterData() {
        $data = ['total' => 0, 'today' => 0, 'total_visits' => 0, 'today_visits' => 0];
        $onlineCount = 0;
        
        if (file_exists($this->dataFile)) {
            $data = json_decode(file_get_contents($this->dataFile), true);
        }
        
        if (file_exists($this->onlineFile)) {
            $onlineData = json_decode(file_get_contents($this->onlineFile), true);
            $currentTime = time();
            
            foreach ($onlineData['users'] as $user) {
                if (($currentTime - $user['last_seen']) < $this->onlineTimeout) $onlineCount++;
            }
        }

        return [
            'total' => number_format($data['total']),
            'today' => number_format($data['today']),
            'online' => number_format($onlineCount),
            'total_visits' => number_format($data['total_visits']),
            'today_visits' => number_format($data['today_visits'])
        ];
    }
}

// Initialize visitor counter
$visitorCounter = new VisitorCounter();
$visitorCounter->updateCounters();
$counterData = $visitorCounter->getCounterData();

// CSRF token
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Device ID for chat
if (!isset($_SESSION['device_id'])) {
    if (isset($_COOKIE['device_id'])) {
        $_SESSION['device_id'] = $_COOKIE['device_id'];
    } else {
        $_SESSION['device_id'] = bin2hex(random_bytes(16));
        setcookie('device_id', $_SESSION['device_id'], time() + 86400, '/', '', true, true);
    }
}

// Form variables
$form_submitted = false;
$form_success = false;
$form_message = '';
$form_type = '';

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['csrf_token']) && $_POST['csrf_token'] === $_SESSION['csrf_token']) {
    $form_submitted = true;
    $form_type = $_POST['form_type'] ?? '';

    try {
        if ($form_type === 'permanent') {
            // Job application
            $name = htmlspecialchars(trim($_POST['name'] ?? ''), ENT_QUOTES, 'UTF-8');
            $phone = htmlspecialchars(trim($_POST['phone'] ?? ''), ENT_QUOTES, 'UTF-8');
            $post_applied = htmlspecialchars(trim($_POST['post_applied'] ?? ''), ENT_QUOTES, 'UTF-8');
            
            if (empty($name) || empty($phone) || empty($post_applied)) {
                $form_message = "Please fill in all required fields.";
            } elseif (!validatePhone($phone)) {
                $form_message = "Please enter a valid 10-digit phone number.";
            } else {
                $form_success = true;
                $form_message = "Application submitted successfully! We'll contact you soon.";
            }
            
        } elseif ($form_type === 'skilled') {
            // Skilled worker registration
            $name = htmlspecialchars(trim($_POST['name'] ?? ''), ENT_QUOTES, 'UTF-8');
            $phone = htmlspecialchars(trim($_POST['phone'] ?? ''), ENT_QUOTES, 'UTF-8');
            
            if (empty($name) || empty($phone)) {
                $form_message = "Please fill in all required fields.";
            } elseif (!validatePhone($phone)) {
                $form_message = "Please enter a valid 10-digit phone number.";
            } else {
                $form_success = true;
                $form_message = "Registration submitted successfully! We'll help grow your business.";
            }
            
        } elseif ($form_type === 'placement') {
            // Placement help
            $name = htmlspecialchars(trim($_POST['name'] ?? ''), ENT_QUOTES, 'UTF-8');
            $phone = htmlspecialchars(trim($_POST['phone'] ?? ''), ENT_QUOTES, 'UTF-8');
            $email = htmlspecialchars(trim($_POST['email'] ?? ''), ENT_QUOTES, 'UTF-8');
            
            if (empty($name) || empty($phone) || empty($email)) {
                $form_message = "Please fill in all required fields.";
            } elseif (!validatePhone($phone)) {
                $form_message = "Please enter a valid 10-digit phone number.";
            } elseif (!validateEmail($email)) {
                $form_message = "Please enter a valid email address.";
            } else {
                $form_success = true;
                $form_message = "Placement request submitted successfully!";
            }
            
        } elseif (isset($_POST['service_enquiry'])) {
            $name = htmlspecialchars(trim($_POST['name'] ?? ''), ENT_QUOTES, 'UTF-8');
            $phone = htmlspecialchars(trim($_POST['phone'] ?? ''), ENT_QUOTES, 'UTF-8');
            
            if (empty($name)) {
                $form_message = "Please enter your name.";
            } elseif (!validatePhone($phone)) {
                $form_message = "Please enter a valid 10-digit phone number.";
            } else {
                $form_success = true;
                $form_message = "Service enquiry submitted! We'll contact you within 15 minutes.";
            }
            
        } elseif (isset($_POST['general_contact'])) {
            $name = htmlspecialchars(trim($_POST['name'] ?? ''), ENT_QUOTES, 'UTF-8');
            $email = htmlspecialchars(trim($_POST['email'] ?? ''), ENT_QUOTES, 'UTF-8');
            
            if (empty($name)) {
                $form_message = "Please enter your name.";
            } elseif (!validateEmail($email)) {
                $form_message = "Please enter a valid email address.";
            } else {
                $form_success = true;
                $form_message = "Message sent! We'll respond within 24 hours.";
            }
        }
        
    } catch (Exception $e) {
        $form_message = "Error: " . $e->getMessage();
    }

    // Regenerate CSRF token
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$activeTab = $_GET['tab'] ?? 'home';
$currentYear = date("Y");
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($site_title); ?> - <?php echo htmlspecialchars($site_tagline); ?></title>
    <link rel="icon" type="image/png" href="<?php echo htmlspecialchars($site_favicon); ?>">

    <!-- Bootstrap 5 & Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    <!-- AOS Animation -->
    <link href="https://unpkg.com/aos@2.3.1/dist/aos.css" rel="stylesheet">

    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: linear-gradient(145deg, #f6f9fc 0%, #eef2f6 100%);
            min-height: 100vh;
            color: #1e293b;
            overflow-x: hidden;
            width: 100%;
        }

        :root {
            --primary: #0f3b5e;
            --primary-light: #1a4b73;
            --primary-dark: #0a2c45;
            --secondary: #e67e22;
            --secondary-light: #f39c12;
            --accent: #2ecc71;
            --text-dark: #1e293b;
            --text-light: #64748b;
            --bg-light: #ffffff;
            --bg-offwhite: #f8fafc;
            --shadow-sm: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-md: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
            --shadow-lg: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
            --gradient-primary: linear-gradient(135deg, var(--primary) 0%, var(--primary-light) 100%);
            --gradient-secondary: linear-gradient(135deg, var(--secondary) 0%, var(--secondary-light) 100%);
            --gradient-accent: linear-gradient(135deg, #3498db 0%, #2ecc71 100%);
            --gradient-gold: linear-gradient(135deg, #f1c40f 0%, #e67e22 100%);
            --gradient-sunset: linear-gradient(135deg, #e74c3c 0%, #f39c12 100%);
        }
        
        .container {
            width: 100%;
            max-width: 1320px;
            margin: 0 auto;
            padding: 0 15px;
            box-sizing: border-box;
        }

        .navbar-custom {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            box-shadow: var(--shadow-sm);
            padding: 1rem 0;
            transition: all 0.3s ease;
        }

        .navbar-custom.scrolled {
            padding: 0.5rem 0;
            background: rgba(255, 255, 255, 0.98);
        }

        .navbar-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
        }
        
        .row {
            display: flex;
            flex-wrap: wrap;
            margin-right: -15px;
            margin-left: -15px;
        }

        .col-md-6, .col-md-4, .col-md-3, .col-12 {
            position: relative;
            width: 100%;
            padding-right: 15px;
            padding-left: 15px;
            box-sizing: border-box;
        }

        @media (min-width: 768px) {
            .col-md-3 { flex: 0 0 25%; max-width: 25%; }
            .col-md-4 { flex: 0 0 33.333333%; max-width: 33.333333%; }
            .col-md-6 { flex: 0 0 50%; max-width: 50%; }
        }

        .col-12 { flex: 0 0 100%; max-width: 100%; }

        .logo-container {
            width: 50px;
            height: 50px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--gradient-primary);
            border-radius: 12px;
            color: white;
            font-size: 1.8rem;
        }

        .logo-container img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            border-radius: 8px;
        }

        .brand-text {
            font-weight: 800;
            font-size: 1.8rem;
            background: var(--gradient-primary);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            letter-spacing: -0.5px;
            line-height: 1.2;
        }

        .brand-tagline {
            font-size: 0.75rem;
            color: var(--text-light);
            letter-spacing: 1px;
            text-transform: uppercase;
            margin-top: -5px;
            -webkit-text-fill-color: initial;
        }

        .nav-link-custom {
            font-weight: 600;
            color: var(--text-dark) !important;
            padding: 0.5rem 1rem !important;
            margin: 0 0.2rem;
            border-radius: 8px;
            transition: all 0.3s ease;
            position: relative;
        }

        .nav-link-custom:hover,
        .nav-link-custom.active {
            background: var(--gradient-primary);
            color: white !important;
            transform: translateY(-2px);
        }

        .nav-link-custom i {
            margin-right: 6px;
            font-size: 1.1rem;
        }

        .counter-badge {
            background: var(--gradient-gold);
            color: white;
            padding: 0.5rem 1.2rem;
            border-radius: 50px;
            font-weight: 600;
            font-size: 0.9rem;
            box-shadow: var(--shadow-sm);
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .counter-badge i {
            font-size: 1rem;
        }

        .hero-section {
            background: linear-gradient(145deg, var(--primary) 0%, var(--primary-light) 100%);
            color: white;
            padding: 6rem 0 4rem;
            margin-bottom: 2rem;
            border-radius: 0 0 3rem 3rem;
            position: relative;
            overflow: hidden;
        }

        .hero-section::before {
            content: '';
            position: absolute;
            top: 0;
            right: 0;
            bottom: 0;
            left: 0;
            background: url('data:image/svg+xml,<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 100 100" opacity="0.1"><text x="10" y="20" font-size="12" fill="white">WORKFORCE</text><text x="30" y="50" font-size="16" fill="white">EVERYDAY HELP</text><text x="50" y="80" font-size="20" fill="white">DK</text></svg>') repeat;
            pointer-events: none;
        }

        .hero-title {
            font-size: 3.5rem;
            font-weight: 800;
            line-height: 1.2;
            margin-bottom: 1rem;
            text-shadow: 2px 2px 4px rgba(0,0,0,0.2);
        }

        .hero-subtitle {
            font-size: 1.25rem;
            opacity: 0.95;
            margin-bottom: 2rem;
        }

        .hero-badge {
            background: rgba(255, 255, 255, 0.2);
            backdrop-filter: blur(5px);
            padding: 0.5rem 1.5rem;
            border-radius: 50px;
            display: inline-block;
            margin-bottom: 1.5rem;
            font-weight: 600;
        }

        .card-modern {
            background: white;
            border: none;
            border-radius: 24px;
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            position: relative;
        }

        .card-modern:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-lg);
        }

        .card-header-gradient {
            background: var(--gradient-primary);
            padding: 2rem 1.5rem;
            color: white;
            position: relative;
            overflow: hidden;
        }

        .card-header-gradient::after {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 200%;
            height: 200%;
            background: radial-gradient(circle, rgba(255,255,255,0.2) 0%, transparent 70%);
            opacity: 0.5;
        }

        .card-icon {
            font-size: 2.5rem;
            margin-bottom: 1rem;
        }

        .card-body-modern {
            padding: 1.75rem;
        }

        .service-card {
            background: white;
            border-radius: 20px;
            padding: 2rem 1.5rem;
            text-align: center;
            transition: all 0.3s ease;
            border: 2px solid transparent;
            height: 100%;
        }

        .service-card:hover {
            border-color: var(--primary);
            transform: scale(1.02);
            box-shadow: var(--shadow-md);
        }

        .service-icon-wrapper {
            width: 80px;
            height: 80px;
            background: var(--gradient-primary);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1.5rem;
            color: white;
            font-size: 2rem;
            transition: all 0.3s ease;
        }

        .service-card:hover .service-icon-wrapper {
            transform: rotate(360deg);
        }

        .form-floating-custom {
            margin-bottom: 1.5rem;
        }

        .form-floating-custom input,
        .form-floating-custom select,
        .form-floating-custom textarea {
            border: 2px solid #e2e8f0;
            border-radius: 16px;
            padding: 1rem 1.25rem;
            font-size: 1rem;
            transition: all 0.3s ease;
            background: white;
            width: 100%;
            min-height: 54px;
            box-sizing: border-box;
        }

        .form-floating-custom input:focus,
        .form-floating-custom select:focus,
        .form-floating-custom textarea:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(15, 59, 94, 0.1);
            outline: none;
        }

        .form-floating-custom label {
            font-weight: 600;
            color: var(--text-dark);
            margin-bottom: 0.5rem;
            display: block;
        }

        .btn-primary-custom {
            width: 100%;
            background: var(--gradient-primary);
            color: white;
            border: none;
            border-radius: 16px;
            padding: 1rem 2rem;
            font-weight: 700;
            font-size: 1.1rem;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .btn-primary-custom::before {
            content: '';
            position: absolute;
            top: 50%;
            left: 50%;
            width: 0;
            height: 0;
            border-radius: 50%;
            background: rgba(255, 255, 255, 0.3);
            transform: translate(-50%, -50%);
            transition: width 0.6s, height 0.6s;
        }

        .btn-primary-custom:hover::before {
            width: 300px;
            height: 300px;
        }

        .btn-primary-custom:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        .btn-primary-custom,
        .btn-outline-custom {
            width: 100%;
            min-height: 54px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            white-space: nowrap;
        }

        .btn-outline-custom {
            background: transparent;
            border: 2px solid var(--primary);
            color: var(--primary);
            border-radius: 16px;
            padding: 1rem 2rem;
            font-weight: 700;
            font-size: 1.1rem;
            transition: all 0.3s ease;
            text-decoration: none;
        }

        .btn-outline-custom:hover {
            background: var(--primary);
            color: white;
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }
        
        @media (max-width: 768px) {
            .btn-primary-custom,
            .btn-outline-custom {
                width: 100%;
                margin-bottom: 10px;
            }
        }

        .job-card {
            background: white;
            border-radius: 20px;
            padding: 1.5rem;
            margin-bottom: 1rem;
            border-left: 6px solid var(--primary);
            transition: all 0.3s ease;
            box-shadow: var(--shadow-sm);
        }

        .job-card:hover {
            transform: translateX(8px);
            box-shadow: var(--shadow-md);
        }

        .urgent-badge {
            background: var(--gradient-sunset);
            color: white;
            padding: 0.25rem 1rem;
            border-radius: 50px;
            font-size: 0.8rem;
            font-weight: 600;
            display: inline-block;
        }

        .team-card {
            background: white;
            border-radius: 24px;
            overflow: hidden;
            box-shadow: var(--shadow-sm);
            transition: all 0.3s ease;
        }

        .team-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-lg);
        }

        .team-img {
            width: 100%;
            height: 250px;
            object-fit: cover;
            transition: all 0.5s ease;
        }

        .team-card:hover .team-img {
            transform: scale(1.05);
        }

        .team-info {
            padding: 1.5rem;
            text-align: center;
            background: linear-gradient(to top, white, #f8fafc);
        }

        .team-name {
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 0.25rem;
        }

        .team-position {
            color: var(--secondary);
            font-weight: 600;
            font-size: 0.9rem;
            margin-bottom: 1rem;
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .chat-widget {
            position: fixed;
            bottom: 30px;
            right: 30px;
            width: 380px;
            max-height: calc(100vh - 60px);
            background: white;
            border-radius: 24px;
            box-shadow: var(--shadow-lg);
            display: none;
            z-index: 9999;
            overflow: hidden;
            flex-direction: column;
        }

        .chat-widget.show {
            display: block;
            animation: slideUp 0.3s ease;
        }

        @keyframes slideUp {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .chat-header {
            background: var(--gradient-primary);
            color: white;
            padding: 1.5rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .chat-header h5 {
            margin: 0;
            font-weight: 700;
        }

        .chat-messages {
            max-height: 350px;
            overflow-y: auto;
            padding: 1.5rem;
            background: #f8fafc;
        }

        .chat-message {
            margin-bottom: 1rem;
            display: flex;
            flex-direction: column;
        }

        .chat-message.guest {
            align-items: flex-end;
        }

        .chat-message.admin {
            align-items: flex-start;
        }

        .message-bubble {
            max-width: 80%;
            padding: 0.75rem 1rem;
            border-radius: 20px;
            position: relative;
            word-wrap: break-word;
        }

        .guest .message-bubble {
            background: var(--gradient-primary);
            color: white;
            border-bottom-right-radius: 4px;
        }

        .admin .message-bubble {
            background: white;
            color: var(--text-dark);
            border-bottom-left-radius: 4px;
            box-shadow: var(--shadow-sm);
        }

        .message-time {
            font-size: 0.7rem;
            color: var(--text-light);
            margin-top: 4px;
        }

        .chat-input-area {
            padding: 1rem;
            border-top: 2px solid #e2e8f0;
            display: flex;
            gap: 0.5rem;
            background: white;
        }

        .chat-input-area input {
            flex: 1;
            border: 2px solid #e2e8f0;
            border-radius: 30px;
            padding: 0.75rem 1.25rem;
            outline: none;
        }

        .chat-input-area input:focus {
            border-color: var(--primary);
        }

        .chat-send-btn {
            width: 50px;
            height: 50px;
            border-radius: 50%;
            background: var(--gradient-primary);
            color: white;
            border: none;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.25rem;
            transition: all 0.3s ease;
        }

        .chat-send-btn:hover {
            transform: scale(1.1);
        }

        .chat-toggle {
            position: fixed;
            bottom: 30px;
            right: 30px;
            width: 65px;
            height: 65px;
            border-radius: 50%;
            background: var(--gradient-gold);
            color: white;
            border: none;
            box-shadow: var(--shadow-lg);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.75rem;
            cursor: pointer;
            transition: all 0.3s ease;
            z-index: 9998;
        }

        .chat-toggle:hover {
            transform: scale(1.1);
        }

        .chat-init-form {
            padding: 1.5rem;
            max-height: calc(100vh - 160px);
            overflow-y: auto;
        }

        .quick-contact-popup {
            position: fixed;
            bottom: 110px;
            right: 30px;
            width: 300px;
            background: white;
            border-radius: 20px;
            box-shadow: var(--shadow-lg);
            display: none;
            z-index: 9997;
            overflow: hidden;
        }

        .quick-contact-popup.show {
            display: block;
            animation: slideUp 0.3s ease;
        }

        .quick-contact-item {
            display: flex;
            align-items: center;
            gap: 1rem;
            padding: 1rem 1.5rem;
            transition: all 0.3s ease;
            text-decoration: none;
            color: var(--text-dark);
            border-bottom: 1px solid #e2e8f0;
        }

        .quick-contact-item:hover {
            background: #f8fafc;
            transform: translateX(8px);
        }

        .quick-contact-item i {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.25rem;
        }

        .footer {
            background: var(--primary-dark);
            color: white;
            padding: 4rem 0 2rem;
            margin-top: 4rem;
            border-radius: 3rem 3rem 0 0;
        }

        .footer-logo-container {
            width: 60px;
            height: 60px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 12px;
            margin-bottom: 1rem;
        }

        .footer-logo-container img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            border-radius: 8px;
        }

        .footer-logo-container span {
            font-size: 2rem;
            color: white;
        }

        .footer h5 {
            font-weight: 700;
            margin-bottom: 1.5rem;
            color: white;
        }

        .footer-links {
            list-style: none;
            padding: 0;
        }

        .footer-links li {
            margin-bottom: 0.75rem;
        }

        .footer-links a {
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            transition: all 0.3s ease;
        }

        .footer-links a:hover {
            color: white;
            transform: translateX(5px);
            display: inline-block;
        }

        .social-links {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }

        .social-links a {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 40px;
            height: 40px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 50%;
            color: white;
            transition: all 0.3s ease;
            text-decoration: none;
        }

        .social-links a:hover {
            background: var(--secondary);
            transform: translateY(-3px);
        }

        .section-title {
            font-size: 2.5rem;
            font-weight: 800;
            color: var(--primary);
            margin-bottom: 1rem;
            position: relative;
            display: inline-block;
        }

        .section-title::after {
            content: '';
            position: absolute;
            bottom: -10px;
            left: 0;
            width: 80px;
            height: 4px;
            background: var(--gradient-secondary);
            border-radius: 2px;
        }

        /* FIXED TAB STYLES - Removed duplicate */
        .tab-pane {
            height: 0;
            overflow: hidden;
            opacity: 0;
            transition: opacity 0.3s ease-in-out;
            pointer-events: none;
        }

        .tab-pane.active {
            height: auto;
            overflow: visible;
            opacity: 1;
            pointer-events: auto;
            animation: fadeIn 0.5s ease;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .custom-tab-nav {
            margin-bottom: 1.5rem;
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
        }

        .custom-tab-nav .btn {
            padding: 0.75rem 1.5rem;
            font-weight: 600;
            border-radius: 50px;
        }

        @media (max-width: 768px) {
            .hero-title {
                font-size: 2.5rem;
            }

            .section-title {
                font-size: 2rem;
            }

            .chat-widget {
                width: 90%;
                right: 5%;
                left: 5%;
            }
            
            .btn-outline-custom,
            .btn-primary-custom {
                margin-bottom: 10px;
            }
            
            .custom-tab-nav .btn {
                width: 100%;
            }
        }

        .hours-badge {
            background: var(--gradient-accent);
            color: white;
            padding: 0.5rem 1.5rem;
            border-radius: 50px;
            font-weight: 600;
            font-size: 0.9rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }

        .stat-card {
            text-align: center;
            padding: 2rem;
            background: white;
            border-radius: 20px;
            box-shadow: var(--shadow-sm);
            transition: all 0.3s ease;
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: var(--shadow-md);
        }

        .stat-number {
            font-size: 3rem;
            font-weight: 800;
            color: var(--primary);
            line-height: 1;
        }

        .stat-label {
            color: var(--text-light);
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 1px;
            font-size: 0.9rem;
        }
        
        .why-choose-us-section {
            margin-top: 2rem !important;
            position: relative !important;
            z-index: 1 !important;
            clear: both !important;
            background: #f8fafc;
            padding: 1.5rem;
            border-radius: 16px;
        }

        /* Add missing copyAddress function style */
        .form-check-input {
            cursor: pointer;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-custom fixed-top" id="mainNav">
        <div class="container">
            <a class="navbar-brand" href="#" onclick="switchTab('home')">
                <div class="logo-container">
                    <?php if (!empty($site_logo) && $site_logo !== '🏢'): ?>
                        <img src="<?php echo htmlspecialchars($site_logo); ?>" alt="Logo" onerror="this.style.display='none'; this.parentElement.innerHTML='🏢';">
                    <?php else: ?>
                        <span>🏢</span>
                    <?php endif; ?>
                </div>
                <div class="brand-text">
                    <?php echo htmlspecialchars($site_title); ?>
                    <div class="brand-tagline"><?php echo htmlspecialchars($site_tagline); ?></div>
                </div>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto align-items-center">
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom <?php echo $activeTab === 'home' ? 'active' : ''; ?>" href="#" onclick="switchTab('home')">
                            <i class="bi bi-house-door"></i> Home
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom <?php echo $activeTab === 'services' ? 'active' : ''; ?>" href="#" onclick="switchTab('services')">
                            <i class="bi bi-grid"></i> Services
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom <?php echo $activeTab === 'business' ? 'active' : ''; ?>" href="#" onclick="switchTab('business')">
                            <i class="bi bi-graph-up"></i> Business
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom <?php echo $activeTab === 'jobs' ? 'active' : ''; ?>" href="#" onclick="switchTab('jobs')">
                            <i class="bi bi-briefcase"></i> Jobs
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom <?php echo $activeTab === 'placement' ? 'active' : ''; ?>" href="#" onclick="switchTab('placement')">
                            <i class="bi bi-person-plus"></i> Placement
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom <?php echo $activeTab === 'team' ? 'active' : ''; ?>" href="#" onclick="switchTab('team')">
                            <i class="bi bi-people"></i> Team
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link nav-link-custom <?php echo $activeTab === 'contact' ? 'active' : ''; ?>" href="#" onclick="switchTab('contact')">
                            <i class="bi bi-envelope"></i> Contact
                        </a>
                    </li>
                    <li class="nav-item ms-lg-3">
                        <span class="counter-badge">
                            <i class="bi bi-people"></i> <?php echo $counterData['online']; ?> Online
                        </span>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <!-- Form Messages -->
    <?php if ($form_submitted && !empty($form_message)): ?>
    <div class="container mt-5 pt-5">
        <div class="alert <?php echo $form_success ? 'alert-success' : 'alert-danger'; ?> alert-dismissible fade show" role="alert">
            <i class="bi <?php echo $form_success ? 'bi-check-circle-fill' : 'bi-exclamation-triangle-fill'; ?> me-2"></i>
            <?php echo htmlspecialchars($form_message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    </div>
    <?php endif; ?>

    <!-- Main Content -->
    <main class="mt-5 pt-4">
        <!-- Home Tab -->
        <div class="tab-pane <?php echo $activeTab === 'home' ? 'active' : ''; ?>" id="home-tab">
            <!-- Hero Section -->
            <section class="hero-section">
                <div class="container">
                    <div class="row align-items-center min-vh-50">
                        <div class="col-lg-8" data-aos="fade-up">
                            <span class="hero-badge">
                                <i class="bi bi-star-fill me-2"></i> Rewa's #1 Workforce Solutions
                            </span>
                            <h1 class="hero-title">Your Trusted Partner for<br><span style="color: var(--secondary);">Everyday Help</span></h1>
                            <p class="hero-subtitle">Connecting skilled local professionals with individuals, families, and businesses since <?php echo htmlspecialchars($founded_year); ?>.</p>
                            <div class="d-flex gap-3 flex-wrap">
                                <button class="btn btn-primary-custom" onclick="switchTab('services')" style="width: auto;">
                                    <i class="bi bi-grid me-2"></i> Explore Services
                                </button>
                                <button class="btn btn-outline-custom" onclick="switchTab('contact')" style="width: auto;">
                                    <i class="bi bi-telephone me-2"></i> Contact Us
                                </button>
                            </div>
                            <div class="mt-4 d-flex gap-4">
                                <div>
                                    <i class="bi bi-clock text-white fs-4"></i>
                                    <span class="ms-2"><?php echo htmlspecialchars($company_hours); ?></span>
                                </div>
                                <div>
                                    <i class="bi bi-people text-white fs-4"></i>
                                    <span class="ms-2">100+ Professionals</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- Stats -->
            <div class="container mt-5">
                <div class="row g-4">
                    <div class="col-md-3 col-6" data-aos="fade-up" data-aos-delay="100">
                        <div class="stat-card">
                            <div class="stat-number">100+</div>
                            <div class="stat-label">Professionals</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6" data-aos="fade-up" data-aos-delay="200">
                        <div class="stat-card">
                            <div class="stat-number">50+</div>
                            <div class="stat-label">Services</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6" data-aos="fade-up" data-aos-delay="300">
                        <div class="stat-card">
                            <div class="stat-number">15min</div>
                            <div class="stat-label">Response</div>
                        </div>
                    </div>
                    <div class="col-md-3 col-6" data-aos="fade-up" data-aos-delay="400">
                        <div class="stat-card">
                            <div class="stat-number">98%</div>
                            <div class="stat-label">Satisfaction</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Featured Services -->
            <div class="container mt-5">
                <h2 class="section-title" data-aos="fade-right">Our Services</h2>
                <div class="row g-4 mt-3">
                    <div class="col-md-4" data-aos="fade-up" data-aos-delay="100">
                        <div class="service-card">
                            <div class="service-icon-wrapper">
                                <i class="bi bi-brush"></i>
                            </div>
                            <h4>Cleaning & Housekeeping</h4>
                            <p class="text-muted">Professional cleaning services for homes and offices</p>
                        </div>
                    </div>
                    <div class="col-md-4" data-aos="fade-up" data-aos-delay="200">
                        <div class="service-card">
                            <div class="service-icon-wrapper">
                                <i class="bi bi-tools"></i>
                            </div>
                            <h4>Repair & Maintenance</h4>
                            <p class="text-muted">Electrical, plumbing, carpentry and more</p>
                        </div>
                    </div>
                    <div class="col-md-4" data-aos="fade-up" data-aos-delay="300">
                        <div class="service-card">
                            <div class="service-icon-wrapper">
                                <i class="bi bi-mortarboard"></i>
                            </div>
                            <h4>Teaching & Training</h4>
                            <p class="text-muted">Home tutoring, computer skills, language training</p>
                        </div>
                    </div>
                </div>
                <div class="text-center mt-4">
                    <button class="btn btn-outline-custom" onclick="switchTab('services')" style="width: auto;">View All Services <i class="bi bi-arrow-right ms-2"></i></button>
                </div>
            </div>

            <!-- Quick Contact -->
            <div class="container mt-5">
                <div class="card-modern" data-aos="fade-up">
                    <div class="card-header-gradient">
                        <i class="bi bi-headset card-icon"></i>
                        <h3 class="h2">Need Help? We're Here 24/7</h3>
                        <p>Get service within 15 minutes - Call us now!</p>
                    </div>
                    <div class="card-body-modern">
                        <div class="row">
                            <div class="col-md-4 mb-3 mb-md-0">
                                <a href="tel:<?php echo preg_replace('/[^0-9]/', '', $company_phone); ?>" class="btn btn-outline-custom w-100">
                                    <i class="bi bi-telephone me-2"></i> <?php echo htmlspecialchars($company_phone); ?>
                                </a>
                            </div>
                            <div class="col-md-4 mb-3 mb-md-0">
                                <a href="https://wa.me/<?php echo preg_replace('/[^0-9]/', '', $company_whatsapp); ?>" class="btn btn-outline-custom w-100" target="_blank">
                                    <i class="bi bi-whatsapp me-2"></i> WhatsApp
                                </a>
                            </div>
                            <div class="col-md-4">
                                <a href="mailto:<?php echo htmlspecialchars($company_email); ?>" class="btn btn-outline-custom w-100">
                                    <i class="bi bi-envelope me-2"></i> Email Us
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="why-choose-us-section mt-4" data-aos="fade-up">
                    <div class="bg-light p-4 rounded-4">
                        <h5 class="fw-bold text-primary mb-3">Why Choose Us?</h5>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <p><i class="bi bi-clock text-warning me-2"></i> <strong>15-Minute Processing:</strong> Fastest service activation in Rewa</p>
                            </div>
                            <div class="col-md-6">
                                <p><i class="bi bi-people text-warning me-2"></i> <strong>Local Professionals:</strong> Verified skilled workers from Rewa</p>
                            </div>
                            <div class="col-md-6">
                                <p><i class="bi bi-currency-rupee text-warning me-2"></i> <strong>Transparent Pricing:</strong> No hidden charges</p>
                            </div>
                            <div class="col-md-6">
                                <p><i class="bi bi-shield-check text-warning me-2"></i> <strong>Quality Guarantee:</strong> Satisfaction guaranteed</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Services Tab -->
        <div class="tab-pane <?php echo $activeTab === 'services' ? 'active' : ''; ?>" id="services-tab">
            <div class="container py-5">
                <h2 class="section-title" data-aos="fade-right">Our Comprehensive Services</h2>
                <p class="text-muted mb-5" data-aos="fade-right" data-aos-delay="100">Choose from our wide range of professional workforce solutions</p>

                <div class="row g-4">
                    <?php
                    $services = [
                        ['Cleaning & Housekeeping', 'bi-brush', ['Deep Cleaning', 'Regular Housekeeping', 'Laundry & Ironing', 'Pest Control']],
                        ['Repair & Maintenance', 'bi-tools', ['Electrical Repairs', 'Plumbing', 'Carpentry', 'Painting']],
                        ['Teaching & Training', 'bi-mortarboard', ['Academic Tutoring', 'Language Training', 'Computer Skills', 'Yoga & Fitness']],
                        ['Personal Assistance', 'bi-person-badge', ['Errand Running', 'Virtual Assistant', 'Driver on Hire', 'Event Assistance']],
                        ['Creative & Crafting', 'bi-palette', ['Custom Furniture', 'Graphic Design', 'Invitations', 'Social Media Creatives']],
                        ['Office & Professional Support', 'bi-briefcase', ['Data Entry', 'Social Media Management', 'Website Design', 'HR Support']],
                        ['Specialized Services', 'bi-star', ['CCTV Installation', 'Property Services', 'Photography', 'Astrology']]
                    ];

                    foreach ($services as $index => $service): ?>
                    <div class="col-lg-4 col-md-6" data-aos="fade-up" data-aos-delay="<?php echo $index * 100; ?>">
                        <div class="card-modern">
                            <div class="card-header-gradient text-center">
                                <i class="bi <?php echo $service[1]; ?> card-icon"></i>
                                <h4><?php echo $service[0]; ?></h4>
                            </div>
                            <div class="card-body-modern">
                                <ul class="list-unstyled">
                                    <?php foreach ($service[2] as $item): ?>
                                    <li class="mb-2"><i class="bi bi-check-circle-fill text-success me-2"></i><?php echo $item; ?></li>
                                    <?php endforeach; ?>
                                </ul>
                                <button class="btn btn-primary-custom mt-3" onclick="switchTab('contact')">Enquire Now</button>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <h2 class="section-title mt-5" data-aos="fade-right">Promoted Services</h2>
                <div class="row g-4 mt-3">
                    <div class="col-md-3" data-aos="fade-up" data-aos-delay="100">
                        <div class="service-card" style="border-top: 4px solid var(--secondary);">
                            <div class="service-icon-wrapper" style="background: var(--gradient-secondary);">
                                <i class="bi bi-house-heart"></i>
                            </div>
                            <h5>Complete Home Maintenance</h5>
                            <p class="text-muted small">Monthly subscription package</p>
                            <h4 class="text-secondary">₹7,999/mo</h4>
                        </div>
                    </div>
                    <div class="col-md-3" data-aos="fade-up" data-aos-delay="200">
                        <div class="service-card" style="border-top: 4px solid var(--secondary);">
                            <div class="service-icon-wrapper" style="background: var(--gradient-secondary);">
                                <i class="bi bi-building"></i>
                            </div>
                            <h5>Office Support Package</h5>
                            <p class="text-muted small">For small businesses</p>
                            <h4 class="text-secondary">₹14,999/mo</h4>
                        </div>
                    </div>
                    <div class="col-md-3" data-aos="fade-up" data-aos-delay="300">
                        <div class="service-card" style="border-top: 4px solid var(--secondary);">
                            <div class="service-icon-wrapper" style="background: var(--gradient-secondary);">
                                <i class="bi bi-person-workspace"></i>
                            </div>
                            <h5>Home Tutoring Package</h5>
                            <p class="text-muted small">3 subjects + computer basics</p>
                            <h4 class="text-secondary">₹4,999/mo</h4>
                        </div>
                    </div>
                    <div class="col-md-3" data-aos="fade-up" data-aos-delay="400">
                        <div class="service-card" style="border-top: 4px solid var(--secondary);">
                            <div class="service-icon-wrapper" style="background: var(--gradient-secondary);">
                                <i class="bi bi-car-front"></i>
                            </div>
                            <h5>Driver-on-Hire</h5>
                            <p class="text-muted small">4/8/12 hours daily</p>
                            <h4 class="text-secondary">₹11,999/mo</h4>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Business Upgrade Tab -->
        <div class="tab-pane <?php echo $activeTab === 'business' ? 'active' : ''; ?>" id="business-tab">
            <div class="container py-5">
                <h2 class="section-title" data-aos="fade-right">Business Upgrade for Skilled Workers</h2>
                <p class="text-muted mb-5" data-aos="fade-right" data-aos-delay="100">Boost your independent service business with our professional support</p>

                <div class="custom-tab-nav mb-4">
                    <button class="btn <?php echo (!isset($_GET['btab']) || $_GET['btab'] === 'features') ? 'btn-primary' : 'btn-outline-primary'; ?>" onclick="switchBusinessTab('features')">
                        <i class="bi bi-stars me-2"></i>Features
                    </button>
                    <button class="btn <?php echo (isset($_GET['btab']) && $_GET['btab'] === 'registration') ? 'btn-primary' : 'btn-outline-primary'; ?>" onclick="switchBusinessTab('registration')">
                        <i class="bi bi-pencil-square me-2"></i>Business Registration
                    </button>
                </div>

                <div class="custom-tab-content">
                    <?php
                    $businessTab = $_GET['btab'] ?? 'features';
                    if ($businessTab === 'features'):
                    ?>
                    <div id="features-content">
                        <div class="row g-4">
                            <div class="col-md-4" data-aos="fade-up" data-aos-delay="100">
                                <div class="card-modern">
                                    <div class="card-body-modern text-center">
                                        <i class="bi bi-person-badge fs-1 text-primary mb-3"></i>
                                        <h5>Client Referral Network</h5>
                                        <p class="text-muted">Get connected to a steady stream of clients through our established network.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4" data-aos="fade-up" data-aos-delay="200">
                                <div class="card-modern">
                                    <div class="card-body-modern text-center">
                                        <i class="bi bi-graph-up fs-1 text-primary mb-3"></i>
                                        <h5>Business Growth Support</h5>
                                        <p class="text-muted">Guidance on pricing, service expansion, and customer management.</p>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4" data-aos="fade-up" data-aos-delay="300">
                                <div class="card-modern">
                                    <div class="card-body-modern text-center">
                                        <i class="bi bi-handshake fs-1 text-primary mb-3"></i>
                                        <h5>Partnership Opportunities</h5>
                                        <p class="text-muted">Collaborate on larger projects with us handling client acquisition.</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="bg-light p-4 rounded-4 mt-4">
                            <h5 class="fw-bold text-primary mb-3">Perfect for:</h5>
                            <div class="row g-2">
                                <div class="col-6 col-md-3"><span class="badge bg-primary text-white p-2 w-100">Electricians</span></div>
                                <div class="col-6 col-md-3"><span class="badge bg-primary text-white p-2 w-100">Plumbers</span></div>
                                <div class="col-6 col-md-3"><span class="badge bg-primary text-white p-2 w-100">Carpenters</span></div>
                                <div class="col-6 col-md-3"><span class="badge bg-primary text-white p-2 w-100">Painters</span></div>
                                <div class="col-6 col-md-3"><span class="badge bg-primary text-white p-2 w-100">Home Tutors</span></div>
                                <div class="col-6 col-md-3"><span class="badge bg-primary text-white p-2 w-100">Drivers</span></div>
                                <div class="col-6 col-md-3"><span class="badge bg-primary text-white p-2 w-100">Cooks</span></div>
                                <div class="col-6 col-md-3"><span class="badge bg-primary text-white p-2 w-100">Photographers</span></div>
                            </div>
                        </div>
                    </div>
                    <?php else: ?>
                    <div id="registration-content">
    <div class="card-modern">
        <div class="card-body-modern">
            <form method="POST" id="skilled-form">
                <input type="hidden" name="form_type" value="skilled">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

                <div class="row g-4">
                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Your Primary Skill/Service *</label>
                            <select class="form-control" name="desired_post" required>
                                <option value="">Select Your Main Service</option>
                                <optgroup label="Home Services">
                                    <option value="House help (Maids)">House help (Maids)</option>
                                    <option value="Deep Cleaning">Deep Cleaning</option>
                                    <option value="Laundry & Drycleaner">Laundry & Drycleaner</option>
                                    <option value="Errand Runner">Errand Runner</option>
                                </optgroup>
                                <optgroup label="Technical Services">
                                    <option value="Electrician">Electrician</option>
                                    <option value="Plumber">Plumber</option>
                                    <option value="Carpenter">Carpenter</option>
                                    <option value="Painter">Painter</option>
                                    <option value="CCTV Installation">CCTV Installation</option>
                                </optgroup>
                                <optgroup label="Professional Services">
                                    <option value="Driver">Driver</option>
                                    <option value="Office Attendant">Office Attendant</option>
                                    <option value="Cook">Cook</option>
                                    <option value="Waiter">Waiter</option>
                                    <option value="Insurance Advisor">Insurance Advisor</option>
                                    <option value="Property Brokers">Property Brokers</option>
                                </optgroup>
                                <optgroup label="Creative Services">
                                    <option value="Decoration (flowers)">Decoration (flowers)</option>
                                    <option value="Interior Decoration">Interior Decoration</option>
                                    <option value="Photography & Videography">Photography & Videography</option>
                                    <option value="Beautician">Beautician</option>
                                </optgroup>
                                <optgroup label="Education & Training">
                                    <option value="Home Tutor">Home Tutor</option>
                                    <option value="Language Trainer">Language Trainer</option>
                                    <option value="Fitness Coach">Fitness Coach</option>
                                    <option value="Dance Tutor">Dance Tutor</option>
                                </optgroup>
                                <optgroup label="Digital Services">
                                    <option value="Data Entry">Data Entry</option>
                                    <option value="Web Design">Web Design</option>
                                    <option value="SEO">SEO</option>
                                    <option value="UI/UX Support">UI/UX Support</option>
                                    <option value="Social Media Creatives">Social Media Creatives</option>
                                    <option value="Online Services">Online Services</option>
                                </optgroup>
                                <option value="Other">Other (Please specify)</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-md-6" id="other_post_container" style="display: none;">
                        <div class="form-floating-custom">
                            <label>Please specify your skill/service</label>
                            <input type="text" class="form-control" name="other_post">
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Business/Professional Name</label>
                            <input type="text" class="form-control" name="business_name" placeholder="e.g., Rajesh Electricals">
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Full Name *</label>
                            <input type="text" class="form-control" name="name" required>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Father/Husband Name *</label>
                            <input type="text" class="form-control" name="father_husband_name" required>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Date of Birth *</label>
                            <input type="date" class="form-control" name="dob" required>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Gender *</label>
                            <select class="form-control" name="gender" required>
                                <option value="">Select Gender</option>
                                <option value="Male">Male</option>
                                <option value="Female">Female</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Marital Status *</label>
                            <select class="form-control" name="marital_status" required>
                                <option value="">Select Marital Status</option>
                                <option value="Unmarried">Unmarried</option>
                                <option value="Married">Married</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Phone Number *</label>
                            <input type="tel" class="form-control" name="phone" required>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Service Area/Locality *</label>
                            <input type="text" class="form-control" name="work_locality" placeholder="e.g., Rewa City Center" required>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Email Address</label>
                            <input type="email" class="form-control" name="email">
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="form-floating-custom">
                            <label>Current Address *</label>
                            <textarea class="form-control" name="current_address" rows="2" required></textarea>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="form-floating-custom">
                            <label>Permanent Address *</label>
                            <textarea class="form-control" name="permanent_address" rows="2" required></textarea>
                            <div class="form-check mt-2">
                                <input class="form-check-input" type="checkbox" id="copyAddress2" onchange="copyAddress('2')">
                                <label class="form-check-label" for="copyAddress2">Same as Current Address</label>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Highest Qualification *</label>
                            <select class="form-control" name="qualification" required>
                                <option value="">Select Qualification</option>
                                <option value="Below 12th">Below 12th</option>
                                <option value="Higher Secondary">Higher Secondary</option>
                                <option value="Graduate & Above">Graduate & Above</option>
                                <option value="Others">Diploma and ITI</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Years of Experience *</label>
                            <select class="form-control" name="experience" required>
                                <option value="">Select Experience</option>
                                <option value="Less than 1 year">Less than 1 year</option>
                                <option value="1-3 years">1-3 years</option>
                                <option value="3-5 years">3-5 years</option>
                                <option value="5-10 years">5-10 years</option>
                                <option value="10+ years">10+ years</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="form-floating-custom">
                            <label>Service Description & Specializations *</label>
                            <textarea class="form-control" name="skill_description" rows="4" placeholder="Describe your services, specialties, types of work you handle, etc." required></textarea>
                        </div>
                    </div>

                    <div class="col-12">
                        <button type="submit" class="btn btn-primary-custom">Register for Business Upgrade</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Jobs Tab -->
        <div class="tab-pane <?php echo $activeTab === 'jobs' ? 'active' : ''; ?>" id="jobs-tab">
            <div class="container py-5">
                <h2 class="section-title" data-aos="fade-right">Job Vacancies</h2>

                <div class="custom-tab-nav mb-4">
                    <button class="btn <?php echo (!isset($_GET['jtab']) || $_GET['jtab'] === 'openings') ? 'btn-primary' : 'btn-outline-primary'; ?>" onclick="switchJobsTab('openings')">
                        <i class="bi bi-list-ul me-2"></i>Open Positions
                    </button>
                    <button class="btn <?php echo (isset($_GET['jtab']) && $_GET['jtab'] === 'apply') ? 'btn-primary' : 'btn-outline-primary'; ?>" onclick="switchJobsTab('apply')">
                        <i class="bi bi-pencil-square me-2"></i>Apply Now
                    </button>
                </div>

                <div class="custom-tab-content">
                    <?php
                    $jobsTab = $_GET['jtab'] ?? 'openings';
                    if ($jobsTab === 'openings'):
                    ?>
                    <div id="openings-content">
                        <?php
                        try {
                            $openPositions = $db->query("SELECT * FROM open_positions WHERE is_active = 1 ORDER BY urgent DESC, created_at DESC");
                            if ($openPositions) {
                                $found = false;
                                while ($job = $openPositions->fetchArray(SQLITE3_ASSOC)):
                                    $found = true;
                        ?>
                        <div class="job-card" data-aos="fade-up">
                            <div class="d-flex justify-content-between align-items-start flex-wrap">
                                <h4 class="fw-bold text-primary"><?php echo htmlspecialchars($job['title']); ?></h4>
                                <?php if ($job['urgent']): ?>
                                <span class="urgent-badge"><i class="bi bi-exclamation-triangle me-1"></i>Urgent</span>
                                <?php endif; ?>
                            </div>
                            <div class="d-flex gap-3 mb-3 flex-wrap">
                                <span class="badge bg-light text-dark p-2"><i class="bi bi-geo-alt me-1"></i><?php echo htmlspecialchars($job['location']); ?></span>
                                <span class="badge bg-light text-dark p-2"><i class="bi bi-clock me-1"></i><?php echo htmlspecialchars($job['type']); ?></span>
                                <span class="badge bg-light text-dark p-2"><i class="bi bi-currency-rupee me-1"></i><?php echo htmlspecialchars($job['salary']); ?></span>
                            </div>
                            <p><strong>Description:</strong> <?php echo htmlspecialchars($job['description']); ?></p>
                            <p><strong>Requirements:</strong> <?php echo htmlspecialchars($job['requirements']); ?></p>
                            <button class="btn btn-primary-custom" onclick="switchJobsTab('apply');" style="width: auto;">
                                Apply Now <i class="bi bi-arrow-right ms-2"></i>
                            </button>
                        </div>
                        <?php
                                endwhile;
                                if (!$found) {
                                    echo '<p class="text-muted">No open positions at the moment. Please check back later.</p>';
                                }
                            }
                        } catch (Exception $e) {
                            echo '<p class="text-muted">Unable to load positions at this time.</p>';
                        }
                        ?>
                    </div>
                    <?php else: ?>
                    <div id="apply-content">
    <div class="card-modern">
        <div class="card-body-modern">
            <form method="POST" id="permanent-form">
                <input type="hidden" name="form_type" value="permanent">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

                <div class="row g-4">
                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Position Applied For *</label>
                            <select class="form-control" name="post_applied" id="post_applied" required>
                                <option value="">Select Position</option>
                                <?php
                                try {
                                    $jobTitles = $db->query("SELECT DISTINCT title FROM open_positions WHERE is_active = 1");
                                    while ($jobTitle = $jobTitles->fetchArray(SQLITE3_ASSOC)) {
                                        echo '<option value="' . htmlspecialchars($jobTitle['title']) . '">' . htmlspecialchars($jobTitle['title']) . '</option>';
                                    }
                                } catch (Exception $e) {
                                    // Ignore
                                }
                                ?>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-md-6" id="other_position_container" style="display: none;">
                        <div class="form-floating-custom">
                            <label>Please specify position</label>
                            <input type="text" class="form-control" name="other_position">
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Full Name *</label>
                            <input type="text" class="form-control" name="name" required>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Father/Husband Name *</label>
                            <input type="text" class="form-control" name="father_husband_name" required>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Date of Birth *</label>
                            <input type="date" class="form-control" name="dob" required>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Gender *</label>
                            <select class="form-control" name="gender" required>
                                <option value="">Select Gender</option>
                                <option value="Male">Male</option>
                                <option value="Female">Female</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Marital Status *</label>
                            <select class="form-control" name="marital_status" required>
                                <option value="">Select Marital Status</option>
                                <option value="Unmarried">Unmarried</option>
                                <option value="Married">Married</option>
                                <option value="Other">Other</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Phone Number *</label>
                            <input type="tel" class="form-control" name="phone" required>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Email Address</label>
                            <input type="email" class="form-control" name="email">
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="form-floating-custom">
                            <label>Current Address *</label>
                            <textarea class="form-control" name="current_address" rows="2" required></textarea>
                        </div>
                    </div>

                    <div class="col-12">
                        <div class="form-floating-custom">
                            <label>Permanent Address *</label>
                            <textarea class="form-control" name="permanent_address" rows="2" required></textarea>
                            <div class="form-check mt-2">
                                <input class="form-check-input" type="checkbox" id="copyAddress" onchange="copyAddress('')">
                                <label class="form-check-label" for="copyAddress">Same as Current Address</label>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Highest Qualification *</label>
                            <select class="form-control" name="qualification" required>
                                <option value="">Select Qualification</option>
                                <option value="Below 12th">Below 12th</option>
                                <option value="Higher Secondary">Higher Secondary</option>
                                <option value="Graduate & Above">Graduate & Above</option>
                                <option value="Others">Diploma and ITI</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Years of Experience</label>
                            <select class="form-control" name="experience">
                                <option value="">Select Experience</option>
                                <option value="Less than 1 year">Less than 1 year</option>
                                <option value="1-3 years">1-3 years</option>
                                <option value="3-5 years">3-5 years</option>
                                <option value="5-10 years">5-10 years</option>
                                <option value="10+ years">10+ years</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Computer Skills</label>
                            <select class="form-control" name="computer_skills">
                                <option value="">Select</option>
                                <option value="Basic">Basic</option>
                                <option value="Intermediate">Intermediate</option>
                                <option value="Advanced">Advanced</option>
                                <option value="None">None</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <div class="form-floating-custom">
                            <label>Availability</label>
                            <select class="form-control" name="availability">
                                <option value="">Select</option>
                                <option value="Immediate">Immediate</option>
                                <option value="Within 15 days">Within 15 days</option>
                                <option value="Within 30 days">Within 30 days</option>
                                <option value="After notice period">After notice period</option>
                            </select>
                        </div>
                    </div>

                    <div class="col-12">
                        <label class="fw-semibold mb-2">Communication Skills</label>
                        <div class="row">
                            <div class="col-md-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="communication_skills[]" value="Hindi">
                                    <label class="form-check-label">Hindi</label>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="communication_skills[]" value="English">
                                    <label class="form-check-label">English</label>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="communication_skills[]" value="Other Regional">
                                    <label class="form-check-label">Other Regional</label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-12">
                        <button type="submit" class="btn btn-primary-custom">Submit Application</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Placement Tab -->
        <div class="tab-pane <?php echo $activeTab === 'placement' ? 'active' : ''; ?>" id="placement-tab">
            <div class="container py-5">
                <h2 class="section-title" data-aos="fade-right">Placement Help</h2>
                <p class="text-muted mb-5" data-aos="fade-right" data-aos-delay="100">Get assistance finding the right job for your skills and experience</p>

                <div class="card-modern" data-aos="fade-up">
    <div class="card-body-modern">
        <form method="POST" id="placement-form">
            <input type="hidden" name="form_type" value="placement">
            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">

            <div class="row g-4">
                <div class="col-md-6">
                    <div class="form-floating-custom">
                        <label>Full Name *</label>
                        <input type="text" class="form-control" name="name" required>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-floating-custom">
                        <label>Father/Husband Name *</label>
                        <input type="text" class="form-control" name="father_husband_name" required>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-floating-custom">
                        <label>Date of Birth *</label>
                        <input type="date" class="form-control" name="dob" required>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-floating-custom">
                        <label>Gender *</label>
                        <select class="form-control" name="gender" required>
                            <option value="">Select Gender</option>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-floating-custom">
                        <label>Marital Status *</label>
                        <select class="form-control" name="marital_status" required>
                            <option value="">Select Marital Status</option>
                            <option value="Unmarried">Unmarried</option>
                            <option value="Married">Married</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-floating-custom">
                        <label>Phone Number *</label>
                        <input type="tel" class="form-control" name="phone" required>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-floating-custom">
                        <label>Email *</label>
                        <input type="email" class="form-control" name="email" required>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-floating-custom">
                        <label>Current Address *</label>
                        <textarea class="form-control" name="current_address" rows="2" required></textarea>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-floating-custom">
                        <label>Permanent Address *</label>
                        <textarea class="form-control" name="permanent_address" rows="2" required></textarea>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" id="copyAddress3" onchange="copyAddress('3')">
                            <label class="form-check-label" for="copyAddress3">Same as Current Address</label>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-floating-custom">
                        <label>Highest Qualification *</label>
                        <select class="form-control" name="qualification" required>
                            <option value="">Select Qualification</option>
                            <option value="Below 12th">Below 12th</option>
                            <option value="Higher Secondary">Higher Secondary</option>
                            <option value="Graduate & Above">Graduate & Above</option>
                            <option value="Others">Diploma and ITI</option>
                        </select>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-floating-custom">
                        <label>Work Experience</label>
                        <textarea class="form-control" name="experience" rows="2" placeholder="Describe your work experience"></textarea>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-floating-custom">
                        <label>Desired Job Profile *</label>
                        <input type="text" class="form-control" name="desired_job_profile" required placeholder="e.g., Software Developer, Marketing Manager">
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-floating-custom">
                        <label>Current Job Role</label>
                        <input type="text" class="form-control" name="current_job_role" placeholder="e.g., Senior Developer, Unemployed">
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-floating-custom">
                        <label>Notice Period *</label>
                        <select class="form-control" name="notice_period" required>
                            <option value="">Select Notice Period</option>
                            <option value="Immediate">Immediate Joining</option>
                            <option value="15 Days">15 Days</option>
                            <option value="30 Days">30 Days</option>
                            <option value="45 Days">45 Days</option>
                            <option value="60 Days">60 Days</option>
                            <option value="90 Days">90 Days</option>
                            <option value="Serving Notice">Serving Notice</option>
                            <option value="Unemployed">Currently Unemployed</option>
                        </select>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-floating-custom">
                        <label>Current/Last Salary (₹)</label>
                        <input type="text" class="form-control" name="current_ctc" placeholder="e.g., 5,00,000 per annum">
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="form-floating-custom">
                        <label>Expected Salary (₹)</label>
                        <input type="text" class="form-control" name="expected_ctc" placeholder="e.g., 7,00,000 per annum">
                    </div>
                </div>

                <div class="col-12">
                    <label class="fw-semibold mb-2">Preferred Job Location *</label>
                    <div class="row g-2">
                        <div class="col-md-3 col-6">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="desired_location[]" value="Rewa" id="loc_rewa">
                                <label class="form-check-label" for="loc_rewa">Rewa</label>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="desired_location[]" value="Satna" id="loc_satna">
                                <label class="form-check-label" for="loc_satna">Satna</label>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="desired_location[]" value="Jabalpur" id="loc_jabalpur">
                                <label class="form-check-label" for="loc_jabalpur">Jabalpur</label>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="desired_location[]" value="Bhopal" id="loc_bhopal">
                                <label class="form-check-label" for="loc_bhopal">Bhopal</label>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="desired_location[]" value="Indore" id="loc_indore">
                                <label class="form-check-label" for="loc_indore">Indore</label>
                            </div>
                        </div>
                        <div class="col-md-3 col-6">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="desired_location[]" value="Other" id="loc_other">
                                <label class="form-check-label" for="loc_other">Other</label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-primary-custom">Submit for Placement Help</button>
                </div>
            </div>
        </form>
    </div>
</div>
            </div>
        </div>

        <!-- Team Tab -->
        <div class="tab-pane <?php echo $activeTab === 'team' ? 'active' : ''; ?>" id="team-tab">
                        <div class="container py-5">
                <h2 class="section-title" data-aos="fade-right">Our Leadership Team</h2>
                <p class="text-muted mb-5" data-aos="fade-right" data-aos-delay="100">Meet the experts behind our success</p>

                <div class="row g-4">
                    <?php
                    try {
                        $teamMembers = $db->query("SELECT * FROM team_members WHERE is_active = 1 ORDER BY display_order ASC");
                        $hasMembers = false;
                        if ($teamMembers) {
                            while ($member = $teamMembers->fetchArray(SQLITE3_ASSOC)):
                                $hasMembers = true;
                    ?>
                    <div class="col-lg-4 col-md-6" data-aos="fade-up" data-aos-delay="<?php echo ($member['display_order'] ?? 0) * 100; ?>">
                        <div class="team-card">
                            <img src="<?php echo htmlspecialchars($member['photo_url'] ?? 'https://via.placeholder.com/300x250?text=Team+Member'); ?>" alt="<?php echo htmlspecialchars($member['name']); ?>" class="team-img" onerror="this.src='https://via.placeholder.com/300x250?text=Photo+Not+Available'">
                            <div class="team-info">
                                <h4 class="team-name"><?php echo htmlspecialchars($member['name']); ?></h4>
                                <p class="team-position"><?php echo htmlspecialchars($member['position']); ?></p>
                                <p class="text-muted small"><?php echo htmlspecialchars($member['bio']); ?></p>
                            </div>
                        </div>
                    </div>
                    <?php
                            endwhile;
                        }
                        if (!$hasMembers) {
                            throw new Exception("No team members found");
                        }
                    } catch (Exception $e) {
                        // Show sample team if database error or no members
                        ?>
                        <div class="col-lg-4 col-md-6" data-aos="fade-up" data-aos-delay="100">
                            <div class="team-card">
                                <img src="https://via.placeholder.com/300x250?text=Rajesh" alt="Rajesh Kumar" class="team-img">
                                <div class="team-info">
                                    <h4 class="team-name">Rajesh Kumar</h4>
                                    <p class="team-position">Founder & CEO</p>
                                    <p class="text-muted small">20+ years in workforce management</p>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-4 col-md-6" data-aos="fade-up" data-aos-delay="200">
                            <div class="team-card">
                                <img src="https://via.placeholder.com/300x250?text=Priya" alt="Priya Sharma" class="team-img">
                                <div class="team-info">
                                    <h4 class="team-name">Priya Sharma</h4>
                                    <p class="team-position">Operations Director</p>
                                    <p class="text-muted small">Expert in service delivery</p>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-4 col-md-6" data-aos="fade-up" data-aos-delay="300">
                            <div class="team-card">
                                <img src="https://via.placeholder.com/300x250?text=Amit" alt="Amit Patel" class="team-img">
                                <div class="team-info">
                                    <h4 class="team-name">Amit Patel</h4>
                                    <p class="team-position">Client Relations Head</p>
                                    <p class="text-muted small">Ensuring customer satisfaction</p>
                                </div>
                            </div>
                        </div>
                        <?php
                    }
                    ?>
                </div>
            </div>
        </div>

        <!-- Contact Tab -->
        <div class="tab-pane <?php echo $activeTab === 'contact' ? 'active' : ''; ?>" id="contact-tab">
            <div class="container py-5">
                <h2 class="section-title" data-aos="fade-right">Contact Us</h2>
                <p class="text-primary fw-bold mb-4" data-aos="fade-right" data-aos-delay="100"><i class="bi bi-bolt me-2"></i>Get service in just 15 minutes - Call us now!</p>

                <div class="row g-4">
                    <div class="col-lg-5" data-aos="fade-up">
                        <div class="card-modern h-100" style="background: var(--gradient-primary); color: white;">
                            <div class="card-body-modern">
                                <h4 class="text-white mb-4"><i class="bi bi-info-circle me-2"></i>Contact Information</h4>

                                <div class="d-flex gap-3 mb-4">
                                    <i class="bi bi-telephone fs-3"></i>
                                    <div>
                                        <p class="mb-1 fw-bold">Office Phone:</p>
                                        <a href="tel:<?php echo preg_replace('/[^0-9]/', '', $company_phone); ?>" class="text-white text-decoration-none"><?php echo htmlspecialchars($company_phone); ?></a>
                                    </div>
                                </div>

                                <div class="d-flex gap-3 mb-4">
                                    <i class="bi bi-whatsapp fs-3"></i>
                                    <div>
                                        <p class="mb-1 fw-bold">WhatsApp Business:</p>
                                        <a href="https://wa.me/<?php echo preg_replace('/[^0-9]/', '', $company_whatsapp); ?>" class="text-white text-decoration-none" target="_blank"><?php echo htmlspecialchars($company_whatsapp); ?></a>
                                    </div>
                                </div>

                                <div class="d-flex gap-3 mb-4">
                                    <i class="bi bi-envelope fs-3"></i>
                                    <div>
                                        <p class="mb-1 fw-bold">Service Email:</p>
                                        <a href="mailto:<?php echo htmlspecialchars($company_email); ?>" class="text-white text-decoration-none"><?php echo htmlspecialchars($company_email); ?></a>
                                    </div>
                                </div>

                                <div class="d-flex gap-3 mb-4">
                                    <i class="bi bi-geo-alt fs-3"></i>
                                    <div>
                                        <p class="mb-1 fw-bold">Headquarters:</p>
                                        <p class="mb-1">Rewa City, MP - 486001</p>
                                        <p class="small opacity-75"><?php echo htmlspecialchars($company_address); ?></p>
                                    </div>
                                </div>

                                <div class="bg-white bg-opacity-10 p-3 rounded-4">
                                    <h5 class="text-white mb-2">Business Hours</h5>
                                    <p class="mb-1"><i class="bi bi-clock me-2"></i><?php echo htmlspecialchars($company_hours); ?></p>
                                    <p class="mb-0"><i class="bi bi-exclamation-circle me-2"></i>Emergency services available 24/7</p>
                                </div>

                                <button class="btn btn-light w-100 mt-4" id="downloadVCF">
                                    <i class="bi bi-card-heading me-2"></i>Download Contact Card
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-7" data-aos="fade-up" data-aos-delay="200">
                        <div class="custom-tab-nav mb-4">
                            <button class="btn <?php echo (!isset($_GET['ctab']) || $_GET['ctab'] === 'service') ? 'btn-primary' : 'btn-outline-primary'; ?>" onclick="switchContactTab('service')">
                                <i class="bi bi-tools me-2"></i>Service Enquiry
                            </button>
                            <button class="btn <?php echo (isset($_GET['ctab']) && $_GET['ctab'] === 'general') ? 'btn-primary' : 'btn-outline-primary'; ?>" onclick="switchContactTab('general')">
                                <i class="bi bi-envelope me-2"></i>General Contact
                            </button>
                        </div>

                        <div class="custom-tab-content">
                            <?php
                            $contactTab = $_GET['ctab'] ?? 'service';
                            if ($contactTab === 'service'):
                            ?>
                            <div id="service-content">
                                <div class="card-modern">
                                    <div class="card-body-modern">
                                        <form method="POST">
                                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                            <input type="hidden" name="service_enquiry" value="1">

                                            <div class="row g-4">
                                                <div class="col-md-6">
                                                    <div class="form-floating-custom">
                                                        <label>Full Name *</label>
                                                        <input type="text" class="form-control" name="name" required>
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="form-floating-custom">
                                                        <label>Phone Number *</label>
                                                        <input type="tel" class="form-control" name="phone" required>
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="form-floating-custom">
                                                        <label>Email Address</label>
                                                        <input type="email" class="form-control" name="email">
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="form-floating-custom">
                                                        <label>Preferred Service Date</label>
                                                        <input type="date" class="form-control" name="service_date">
                                                    </div>
                                                </div>
                                                <div class="col-12">
                                                    <div class="form-floating-custom">
                                                        <label>Service Category *</label>
                                                        <select class="form-control" name="service_category" required>
                                                            <option value="">Select a service category</option>
                                                            <option value="cleaning">Cleaning & Housekeeping</option>
                                                            <option value="repair">Repair & Maintenance</option>
                                                            <option value="teaching">Teaching & Training</option>
                                                            <option value="assistance">Personal Assistance</option>
                                                            <option value="mponline">MP Online Services</option>
                                                            <option value="csc">CSC Services</option>
                                                            <option value="business">Business Assistance</option>
                                                            <option value="placement">Placement Services</option>
                                                            <option value="other">Other Services</option>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="col-12">
                                                    <div class="form-floating-custom">
                                                        <label>Service Description *</label>
                                                        <textarea class="form-control" name="service_description" rows="3" required></textarea>
                                                    </div>
                                                </div>
                                                <div class="col-12">
                                                    <div class="form-floating-custom">
                                                        <label>Address for Service</label>
                                                        <textarea class="form-control" name="address" rows="2"></textarea>
                                                    </div>
                                                </div>
                                                <div class="col-12">
                                                    <button type="submit" class="btn btn-primary-custom">Submit Service Request</button>
                                                </div>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <?php else: ?>
                            <div id="general-content">
                                <div class="card-modern">
                                    <div class="card-body-modern">
                                        <form method="POST">
                                            <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                                            <input type="hidden" name="general_contact" value="1">

                                            <div class="row g-4">
                                                <div class="col-md-6">
                                                    <div class="form-floating-custom">
                                                        <label>Full Name *</label>
                                                        <input type="text" class="form-control" name="name" required>
                                                    </div>
                                                </div>
                                                <div class="col-md-6">
                                                    <div class="form-floating-custom">
                                                        <label>Email Address *</label>
                                                        <input type="email" class="form-control" name="email" required>
                                                    </div>
                                                </div>
                                                <div class="col-12">
                                                    <div class="form-floating-custom">
                                                        <label>Subject *</label>
                                                        <select class="form-control" name="subject" required>
                                                            <option value="">Select a subject</option>
                                                            <option value="partnership">Business Partnership</option>
                                                            <option value="feedback">Feedback & Suggestions</option>
                                                            <option value="complaint">Complaint</option>
                                                            <option value="other">Other Inquiry</option>
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="col-12">
                                                    <div class="form-floating-custom">
                                                        <label>Message *</label>
                                                        <textarea class="form-control" name="message" rows="4" required></textarea>
                                                    </div>
                                                </div>
                                                <div class="col-12">
                                                    <button type="submit" class="btn btn-primary-custom">Send Message</button>
                                                </div>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <!-- Footer -->
    <footer class="footer">
        <div class="container">
            <div class="row g-4">
                <div class="col-lg-4">
                    <div class="footer-logo-container mb-3">
                        <?php if (!empty($site_logo) && $site_logo !== '🏢'): ?>
                            <img src="<?php echo htmlspecialchars($site_logo); ?>" alt="Logo" onerror="this.style.display='none'; this.parentElement.innerHTML='🏢';">
                        <?php else: ?>
                            <span>🏢</span>
                        <?php endif; ?>
                    </div>
                    <h5><?php echo htmlspecialchars($site_title); ?></h5>
                    <p class="text-white-50"><?php echo htmlspecialchars($site_tagline); ?></p>
                </div>
                <div class="col-lg-2">
                    <h5>Quick Links</h5>
                    <ul class="footer-links">
                        <li><a href="#" onclick="switchTab('home')">Home</a></li>
                        <li><a href="#" onclick="switchTab('services')">Services</a></li>
                        <li><a href="#" onclick="switchTab('jobs')">Jobs</a></li>
                        <li><a href="#" onclick="switchTab('team')">Team</a></li>
                    </ul>
                </div>
                <div class="col-lg-3">
                    <h5>Services</h5>
                    <ul class="footer-links">
                        <li><a href="#" onclick="switchTab('services')">Cleaning & Housekeeping</a></li>
                        <li><a href="#" onclick="switchTab('services')">Repair & Maintenance</a></li>
                        <li><a href="#" onclick="switchTab('services')">Teaching & Training</a></li>
                        <li><a href="#" onclick="switchTab('services')">Personal Assistance</a></li>
                    </ul>
                </div>
                <div class="col-lg-3">
                    <h5>Contact Info</h5>
                    <ul class="footer-links">
                        <li><i class="bi bi-telephone me-2"></i> <?php echo htmlspecialchars($company_phone); ?></li>
                        <li><i class="bi bi-envelope me-2"></i> <?php echo htmlspecialchars($company_email); ?></li>
                        <li><i class="bi bi-geo-alt me-2"></i> Rewa, MP</li>
                    </ul>
                </div>
            </div>
            <hr class="my-4 bg-white opacity-25">
            <div class="row">
                <div class="col-md-6">
                    <p class="small text-white-50 mb-0">&copy; <?php echo $currentYear; ?> <?php echo htmlspecialchars($site_title); ?>. All rights reserved.</p>
                </div>
                <div class="col-md-6 text-md-end">
                    <p class="small text-white-50 mb-0">
                        <i class="bi bi-people me-1"></i> Total Visitors: <?php echo $counterData['total']; ?> |
                        <i class="bi bi-calendar-day me-1"></i> Today: <?php echo $counterData['today']; ?>
                    </p>
                </div>
            </div>
        </div>
    </footer>

    <!-- Chat Widget -->
    <button class="chat-toggle" id="chatToggle">
        <i class="bi bi-chat-dots"></i>
    </button>

    <div class="quick-contact-popup" id="quickContactPopup">
        <div class="bg-primary text-white p-3">
            <h6 class="mb-0"><i class="bi bi-headset me-2"></i>Quick Contact</h6>
        </div>
        <a href="#" class="quick-contact-item" id="openLiveChat">
            <i class="bi bi-chat" style="background: var(--primary);"></i>
            <div>
                <strong>Live Chat</strong>
                <p class="small text-muted mb-0">Chat with our team</p>
            </div>
        </a>
        <a href="https://wa.me/<?php echo preg_replace('/[^0-9]/', '', $company_whatsapp); ?>" target="_blank" class="quick-contact-item">
            <i class="bi bi-whatsapp" style="background: #25D366;"></i>
            <div>
                <strong>WhatsApp</strong>
                <p class="small text-muted mb-0"><?php echo htmlspecialchars($company_whatsapp); ?></p>
            </div>
        </a>
        <a href="mailto:<?php echo htmlspecialchars($company_email); ?>" class="quick-contact-item">
            <i class="bi bi-envelope" style="background: #EA4335;"></i>
            <div>
                <strong>Email</strong>
                <p class="small text-muted mb-0"><?php echo htmlspecialchars($company_email); ?></p>
            </div>
        </a>
        <a href="tel:<?php echo preg_replace('/[^0-9]/', '', $company_phone); ?>" class="quick-contact-item">
            <i class="bi bi-telephone" style="background: #34A853;"></i>
            <div>
                <strong>Call</strong>
                <p class="small text-muted mb-0"><?php echo htmlspecialchars($company_phone); ?></p>
            </div>
        </a>
    </div>

    <div class="chat-widget" id="chatWidget">
        <div class="chat-header">
            <h5><i class="bi bi-chat-dots me-2"></i>Live Chat - <?php echo htmlspecialchars($site_title); ?></h5>
            <div class="d-flex align-items-center gap-2">
                <button class="btn btn-sm btn-danger px-2 py-1" id="endChatBtn" style="display:none; font-size:0.75rem;" title="Terminate Chat">
                    <i class="bi bi-x-octagon me-1"></i>End Chat
                </button>
                <button class="btn-close btn-close-white" id="closeChat" title="Minimize"></button>
            </div>
        </div>
        <div id="chatInitForm" class="chat-init-form">
            <h6 class="mb-3">Please provide your details to start chat</h6>
            <form id="chatInitFormElement">
                <input type="hidden" name="csrf_token" value="<?php echo $_SESSION['csrf_token']; ?>">
                <div class="mb-3">
                    <label class="form-label">Your Name *</label>
                    <input type="text" class="form-control" name="guest_name" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Contact Reason *</label>
                    <select class="form-control" name="contact_reason" required>
                        <option value="">Select reason</option>
                        <option value="service_enquiry">Service Enquiry</option>
                        <option value="job_application">Job Application</option>
                        <option value="business_upgrade">Business Upgrade</option>
                        <option value="placement_help">Placement Help</option>
                        <option value="general_query">General Query</option>
                        <option value="feedback">Feedback</option>
                        <option value="complaint">Complaint</option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Email Address</label>
                    <input type="email" class="form-control" name="guest_email">
                </div>
                <div class="mb-3">
                    <label class="form-label">Phone Number</label>
                    <input type="tel" class="form-control" name="guest_phone">
                </div>
                <button type="submit" class="btn btn-primary-custom">Start Chat</button>
            </form>
        </div>
        <div id="chatMessagesContainer" style="display:none;">
            <div class="chat-messages" id="chatMessages">
                <div class="chat-message admin">
                    <div class="message-bubble">
                        Welcome! How can we help you today?
                    </div>
                    <div class="message-time">Just now</div>
                </div>
            </div>
            <div class="chat-input-area">
                <input type="text" id="chatInput" placeholder="Type your message..." autocomplete="off">
                <button type="button" onclick="submitGuestMessage()" class="chat-send-btn">
                    <i class="bi bi-send"></i>
                </button>
            </div>
        </div>
    </div>

    <!-- Guest chat send & poll functions -->
    <script>
        let chatPollInterval = null;
        let lastMessageId = 0;

        function submitGuestMessage() {
            const input = document.getElementById('chatInput');
            const msg = input.value.trim();
            if (!msg) return;
            const sessionId = sessionStorage.getItem('chat_session_id');
            const container = document.getElementById('chatMessages');
            const time = new Date().toLocaleTimeString([], {hour:'2-digit', minute:'2-digit'});

            // Render optimistically
            container.innerHTML += `
                <div class="chat-message guest">
                    <div class="message-bubble">${msg.replace(/</g,'&lt;')}</div>
                    <div class="message-time">${time}</div>
                </div>`;
            input.value = '';
            container.scrollTop = container.scrollHeight;

            // Send to server if session exists
            if (sessionId) {
                fetch('api/guest_chat.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'send_message', session_id: sessionId, message: msg })
                }).catch(() => {});
            }
        }

        function startChatPolling(sessionId) {
            if (chatPollInterval) clearInterval(chatPollInterval);
            chatPollInterval = setInterval(function() {
                fetch(`api/guest_chat.php?action=get_messages&session_id=${encodeURIComponent(sessionId)}&since_id=${lastMessageId}`)
                    .then(r => r.json())
                    .then(data => {
                        if (!data.messages) return;
                        const container = document.getElementById('chatMessages');
                        data.messages.forEach(msg => {
                            if (msg.id > lastMessageId) lastMessageId = msg.id;
                            // Only show admin/system messages (guest messages already shown optimistically)
                            if (msg.sender_type === 'admin' || msg.sender_type === 'system') {
                                container.innerHTML += `
                                    <div class="chat-message admin">
                                        <div class="message-bubble">${msg.message.replace(/</g,'&lt;')}</div>
                                        <div class="message-time">${msg.time || ''}</div>
                                    </div>`;
                                container.scrollTop = container.scrollHeight;
                            }
                        });
                        // Check if session terminated by admin
                        if (data.session_status === 'terminated') {
                            clearInterval(chatPollInterval);
                            container.innerHTML += `<div class="chat-message admin"><div class="message-bubble" style="background:#fee2e2;color:#991b1b;">This chat session has been ended by an agent.</div></div>`;
                            container.scrollTop = container.scrollHeight;
                        }
                    }).catch(() => {});
            }, 3000);
        }

        function stopChatPolling() {
            if (chatPollInterval) { clearInterval(chatPollInterval); chatPollInterval = null; }
        }

        // ===== ADD MISSING copyAddress FUNCTION =====
        function copyAddress(suffix = '') {
            const currentAddress = document.querySelector('textarea[name="current_address"]');
            const permanentAddress = document.querySelector('textarea[name="permanent_address"]');
            if (currentAddress && permanentAddress) {
                permanentAddress.value = currentAddress.value;
            }
        }
    </script>


    <!-- Scripts -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://unpkg.com/aos@2.3.1/dist/aos.js"></script>

    <script>
        // Initialize AOS
        AOS.init({
            duration: 800,
            once: true
        });

        // Navbar scroll effect
        window.addEventListener('scroll', function() {
            const nav = document.getElementById('mainNav');
            if (window.scrollY > 50) {
                nav.classList.add('scrolled');
            } else {
                nav.classList.remove('scrolled');
            }
        });

        // Tab switching
        function switchTab(tabId) {
            console.log('Switching to tab:', tabId);
            
            const url = new URL(window.location);
            url.searchParams.set('tab', tabId);
            
            // Keep sub-tabs for Business and Jobs when switching between them
            // But for main tabs like team and contact, we don't need to clear others
            // The other tabs work fine with extra parameters
            
            history.pushState(null, null, url);

            // Hide all tabs
            document.querySelectorAll('.tab-pane').forEach(tab => {
                tab.classList.remove('active');
            });

            // Show selected tab
            const selectedTab = document.getElementById(tabId + '-tab');
            if (selectedTab) {
                selectedTab.classList.add('active');
                console.log('Activated tab:', tabId + '-tab');
            } else {
                console.error('Tab not found:', tabId + '-tab');
            }

            // Update nav links
            document.querySelectorAll('.nav-link-custom').forEach(link => {
                link.classList.remove('active');
                if (link.getAttribute('onclick')?.includes(tabId)) {
                    link.classList.add('active');
                }
            });

            window.scrollTo({ top: 0, behavior: 'smooth' });
            setTimeout(() => { 
                if (typeof AOS !== 'undefined') {
                    AOS.refresh(); 
                }
            }, 100);
        }

        function switchBusinessTab(tabId) {
            const url = new URL(window.location);
            url.searchParams.set('btab', tabId);
            history.pushState(null, null, url);
            location.reload();
        }

        function switchJobsTab(tabId) {
            const url = new URL(window.location);
            url.searchParams.set('jtab', tabId);
            history.pushState(null, null, url);
            location.reload();
        }

        function switchContactTab(tabId) {
            const url = new URL(window.location);
            url.searchParams.set('ctab', tabId);
            history.pushState(null, null, url);
            location.reload();
        }

        document.getElementById('downloadVCF')?.addEventListener('click', function() {
            const vcfContent = `BEGIN:VCARD
VERSION:3.0
FN:<?php echo addslashes($site_title); ?>
ORG:<?php echo addslashes($site_title); ?> - <?php echo addslashes($site_tagline); ?>
TEL;TYPE=WORK,VOICE:<?php echo preg_replace('/[^0-9]/', '', $company_phone); ?>
TEL;TYPE=CELL,VOICE:<?php echo preg_replace('/[^0-9]/', '', $company_whatsapp); ?>
EMAIL;TYPE=INTERNET:<?php echo addslashes($company_email); ?>
ADR;TYPE=WORK:<?php echo addslashes($company_address); ?>;Rewa;Madhya Pradesh;486001;India
URL:https://hidk.in/
NOTE:Workforce solutions for everyday help. Working hours: <?php echo addslashes($company_hours); ?>. Emergency services available.
END:VCARD`;

            const blob = new Blob([vcfContent], {type: 'text/vcard'});
            const url = window.URL.createObjectURL(blob);
            const a = document.createElement('a');
            a.href = url;
            a.download = 'DK Associates Contact.vcf';
            document.body.appendChild(a);
            a.click();
            window.URL.revokeObjectURL(url);
            document.body.removeChild(a);
        });

        // ===== CHAT WIDGET =====
        const chatToggle = document.getElementById('chatToggle');
        const quickContactPopup = document.getElementById('quickContactPopup');
        const chatWidget = document.getElementById('chatWidget');
        const closeChat = document.getElementById('closeChat');
        const openLiveChat = document.getElementById('openLiveChat');
        const endChatBtn = document.getElementById('endChatBtn');

        // Detect mobile (no auto-minimize on mobile)
        const isMobile = /Mobi|Android|iPhone|iPad/i.test(navigator.userAgent);

        // Auto-minimize state (desktop only)
        let chatAutoMinimized = false;
        let autoMinimizeTimer = null;
        let chatWasOpenBeforeMinimize = false;

        // Toggle quick contact popup
        chatToggle?.addEventListener('click', function() {
            quickContactPopup?.classList.toggle('show');
        });

        // Open live chat from popup
        openLiveChat?.addEventListener('click', function(e) {
            e.preventDefault();
            quickContactPopup?.classList.remove('show');
            openChatWidget();
        });

        function openChatWidget() {
            chatWidget?.classList.add('show');
            chatAutoMinimized = false;
        }

        function minimizeChatWidget() {
            chatWidget?.classList.remove('show');
        }

        // Close (X) = just minimize, no session termination
        closeChat?.addEventListener('click', function() {
            minimizeChatWidget();
            chatAutoMinimized = false;
            chatWasOpenBeforeMinimize = false;
        });

        // End Chat = terminate session
        endChatBtn?.addEventListener('click', function() {
            if (confirm('Are you sure you want to end this chat session? Your conversation will be closed.')) {
                terminateChatSession();
            }
        });

        function terminateChatSession() {
            // Send terminate request to server
            const sessionId = sessionStorage.getItem('chat_session_id');
            if (sessionId) {
                fetch('api/guest_chat.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ action: 'terminate_session', session_id: sessionId })
                }).catch(() => {}); // Fire and forget
                sessionStorage.removeItem('chat_session_id');
                stopChatPolling();
            }
            // Reset chat widget UI
            minimizeChatWidget();
            chatAutoMinimized = false;
            chatWasOpenBeforeMinimize = false;
            const initForm = document.getElementById('chatInitForm');
            const msgContainer = document.getElementById('chatMessagesContainer');
            const msgs = document.getElementById('chatMessages');
            if (initForm) initForm.style.display = 'block';
            if (msgContainer) msgContainer.style.display = 'none';
            if (msgs) msgs.innerHTML = `
                <div class="chat-message admin">
                    <div class="message-bubble">Welcome! How can we help you today?</div>
                    <div class="message-time">Just now</div>
                </div>`;
            if (endChatBtn) endChatBtn.style.display = 'none';
            const chatForm = document.getElementById('chatInitFormElement');
            if (chatForm) chatForm.reset();
        }

        // Show End Chat button when chat session is active
        const chatInitFormEl = document.getElementById('chatInitFormElement');
        if (chatInitFormEl) {
            chatInitFormEl.addEventListener('submit', function(e) {
                e.preventDefault();
                const guestName = this.querySelector('[name="guest_name"]').value.trim();
                const reason = this.querySelector('[name="contact_reason"]').value;
                if (!guestName || !reason) return;

                // Generate a session id
                const sessionId = 'sess_' + Date.now() + '_' + Math.random().toString(36).substr(2,8);
                sessionStorage.setItem('chat_session_id', sessionId);

                // Switch to messages view
                document.getElementById('chatInitForm').style.display = 'none';
                document.getElementById('chatMessagesContainer').style.display = 'block';
                if (endChatBtn) endChatBtn.style.display = 'inline-flex';

                // Send session init to server via public API
                const email = this.querySelector('[name="guest_email"]').value.trim();
                const phone = this.querySelector('[name="guest_phone"]').value.trim();
                fetch('api/guest_chat.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({
                        action: 'start_session',
                        session_id: sessionId,
                        guest_name: guestName,
                        guest_email: email,
                        guest_phone: phone,
                        contact_reason: reason
                    })
                }).then(r => r.json()).then(data => {
                    if (data.success && data.welcome_message) {
                        const container = document.getElementById('chatMessages');
                        container.innerHTML = `
                            <div class="chat-message admin">
                                <div class="message-bubble">${data.welcome_message.replace(/</g,'&lt;')}</div>
                                <div class="message-time">Just now</div>
                            </div>`;
                    }
                }).catch(() => {});

                // Start polling for admin replies
                startChatPolling(sessionId);
            });
        }

        // ===== AUTO-MINIMIZE ON FOCUS LOSS (desktop only) =====
        if (!isMobile) {
            document.addEventListener('mouseleave', function(e) {
                if (e.clientY <= 0 || e.clientX <= 0 || e.clientX >= window.innerWidth || e.clientY >= window.innerHeight) {
                    if (chatWidget?.classList.contains('show')) {
                        // Schedule minimize after 2 seconds
                        autoMinimizeTimer = setTimeout(function() {
                            chatWasOpenBeforeMinimize = true;
                            chatAutoMinimized = true;
                            minimizeChatWidget();
                        }, 2000);
                    }
                }
            });

            document.addEventListener('mouseenter', function() {
                // Cancel pending minimize
                if (autoMinimizeTimer) {
                    clearTimeout(autoMinimizeTimer);
                    autoMinimizeTimer = null;
                }
                // Immediately restore if auto-minimized
                if (chatAutoMinimized && chatWasOpenBeforeMinimize) {
                    chatAutoMinimized = false;
                    chatWasOpenBeforeMinimize = false;
                    openChatWidget();
                }
            });
        }

        // Click outside quick contact to close popup
        document.addEventListener('click', function(e) {
            if (chatToggle && quickContactPopup && chatWidget) {
                if (!chatToggle.contains(e.target) && !quickContactPopup.contains(e.target) && !chatWidget.contains(e.target)) {
                    quickContactPopup.classList.remove('show');
                }
            }
        });

        // URL tab routing on page load
        const urlParams = new URLSearchParams(window.location.search);
        const tabParam = urlParams.get('tab');
        if (tabParam && document.getElementById(tabParam + '-tab')) {
            switchTab(tabParam);
        } else {
            switchTab('home');
        }

        // Other post field toggle
        const desiredPost = document.querySelector('select[name="desired_post"]');
        if (desiredPost) {
            desiredPost.addEventListener('change', function() {
                const otherContainer = document.getElementById('other_post_container');
                if (otherContainer) {
                    otherContainer.style.display = this.value === 'Other' ? 'block' : 'none';
                }
            });
        }

        // Other position field toggle
        const postApplied = document.getElementById('post_applied');
        if (postApplied) {
            postApplied.addEventListener('change', function() {
                const otherContainer = document.getElementById('other_position_container');
                if (otherContainer) {
                    otherContainer.style.display = this.value === 'Other' ? 'block' : 'none';
                }
            });
        }

        // Add debug to check tabs on load
        document.addEventListener('DOMContentLoaded', function() {
            console.log('DOM fully loaded');
            console.log('Current tab from PHP:', '<?php echo $activeTab; ?>');
            console.log('Team tab element:', document.getElementById('team-tab'));
            console.log('Contact tab element:', document.getElementById('contact-tab'));
        });
    </script>
</body>
</html>
<?php $db->close(); ?>