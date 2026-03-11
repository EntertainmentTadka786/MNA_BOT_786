<?php
// Database path with persistence
$data_dir = __DIR__ . '/data';
if (!file_exists($data_dir)) {
    mkdir($data_dir, 0777, true);
}

define('DB_FILE', $data_dir . '/movies.db');
define('USERS_FILE', $data_dir . '/users.json');
define('STATS_FILE', $data_dir . '/bot_stats.json');
define('SETTINGS_FILE', $data_dir . '/settings.json');
define('CSV_FILE', $data_dir . '/movies.csv');
define('BACKUP_DIR', $data_dir . '/backups/');
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

define('BOT_TOKEN', getenv('BOT_TOKEN') ?: '8315381064:AAGk0FGVGmB8j5SjpBvW3rD3_kQHe_hyOWU');
define('API_ID', getenv('API_ID') ?: '21944581');
define('API_HASH', getenv('API_HASH') ?: '7b1c174a5cd3466e25a976c39a791737');
define('ADMIN_ID', getenv('ADMIN_ID') ?: '1080317415');
define('BOT_USERNAME', getenv('BOT_USERNAME') ?: '@EntertainmentTadkaBot');
define('CHANNEL_USERNAME_1', getenv('CHANNEL_USERNAME_1') ?: '@EntertainmentTadka786');
define('CHANNEL_ID_1', getenv('CHANNEL_ID_1') ?: '-1003181705395');
define('CHANNEL_USERNAME_2', getenv('CHANNEL_USERNAME_2') ?: '@Entertainment_Tadka_Serial_786');
define('CHANNEL_ID_2', getenv('CHANNEL_ID_2') ?: '-1003614546520');
define('CHANNEL_USERNAME_3', getenv('CHANNEL_USERNAME_3') ?: '@threater_print_movies');
define('CHANNEL_ID_3', getenv('CHANNEL_ID_3') ?: '-1002831605258');
define('CHANNEL_USERNAME_4', getenv('CHANNEL_USERNAME_4') ?: '@ETBackup');
define('CHANNEL_ID_4', getenv('CHANNEL_ID_4') ?: '-1002964109368');
define('PRIVATE_CHANNEL_1', getenv('PRIVATE_CHANNEL_1') ?: '-1003251791991');
define('PRIVATE_CHANNEL_2', getenv('PRIVATE_CHANNEL_2') ?: '-1002337293281');
define('REQUEST_GROUP_USERNAME', getenv('REQUEST_GROUP_USERNAME') ?: '@EntertainmentTadka7860');
define('REQUEST_GROUP_ID', getenv('REQUEST_GROUP_ID') ?: '-1003083386043');
define('CSV_FILE', 'movies.csv');
define('DB_FILE', 'movies.db');
define('USERS_FILE', 'users.json');
define('STATS_FILE', 'bot_stats.json');
define('SETTINGS_FILE', 'settings.json');
define('BACKUP_DIR', 'backups/');
define('CACHE_EXPIRY', 300);
define('ITEMS_PER_PAGE', 5);
define('SEARCH_COOLDOWN', 5);
define('AUTO_DELETE_TEXT', 10);
define('AUTO_DELETE_RESULTS', 60);
define('AUTO_DELETE_FILES', 120);

$pdo = null;
$user_settings = [];
$channel_list = [
    ['id' => CHANNEL_ID_1, 'username' => CHANNEL_USERNAME_1, 'type' => 'public'],
    ['id' => CHANNEL_ID_2, 'username' => CHANNEL_USERNAME_2, 'type' => 'public'],
    ['id' => CHANNEL_ID_3, 'username' => CHANNEL_USERNAME_3, 'type' => 'public'],
    ['id' => CHANNEL_ID_4, 'username' => CHANNEL_USERNAME_4, 'type' => 'public'],
    ['id' => PRIVATE_CHANNEL_1, 'username' => 'private_1', 'type' => 'private'],
    ['id' => PRIVATE_CHANNEL_2, 'username' => 'private_2', 'type' => 'private']
];

if (!file_exists(DB_FILE)) {
    $pdo = new PDO("sqlite:" . DB_FILE);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec("CREATE VIRTUAL TABLE movies USING fts5(
        movie_name, 
        message_id, 
        channel_id, 
        file_id, 
        caption, 
        date, 
        file_size, 
        quality, 
        content
    )");
    $pdo->exec("CREATE TABLE movie_metadata(
        id INTEGER PRIMARY KEY,
        movie_name TEXT,
        message_id TEXT,
        channel_id TEXT,
        file_id TEXT,
        caption TEXT,
        date TEXT,
        file_size INTEGER,
        quality TEXT,
        views INTEGER DEFAULT 0,
        downloads INTEGER DEFAULT 0
    )");
} else {
    $pdo = new PDO("sqlite:" . DB_FILE);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
}

if (!file_exists(USERS_FILE)) {
    file_put_contents(USERS_FILE, json_encode(['users' => [], 'total_requests' => 0, 'cooldown' => []]));
    @chmod(USERS_FILE, 0666);
}

if (!file_exists(STATS_FILE)) {
    file_put_contents(STATS_FILE, json_encode([
        'total_movies' => 0, 'total_users' => 0, 'total_searches' => 0, 
        'total_requests' => 0, 'auto_scan' => true, 'last_scan' => null,
        'last_updated' => date('Y-m-d H:i:s')
    ]));
    @chmod(STATS_FILE, 0666);
}

if (!file_exists(SETTINGS_FILE)) {
    $default_settings = [
        'auto_scan' => true,
        'spoiler_mode' => false,
        'top_results' => 10,
        'priority_sorting' => 'size',
        'result_layout' => 'buttons',
        'search_cooldown' => 5,
        'auto_delete_text' => 10,
        'auto_delete_results' => 60,
        'auto_delete_files' => 120,
        'send_all_button' => true
    ];
    file_put_contents(SETTINGS_FILE, json_encode($default_settings, JSON_PRETTY_PRINT));
    @chmod(SETTINGS_FILE, 0666);
}

if (!file_exists(BACKUP_DIR)) {
    @mkdir(BACKUP_DIR, 0777, true);
}

$user_cooldown = [];
$delete_queue = [];

function init_user_settings($user_id) {
    global $user_settings;
    if (!isset($user_settings[$user_id])) {
        $default = json_decode(file_get_contents(SETTINGS_FILE), true);
        $default['spoiler_mode'] = false;
        $default['result_layout'] = 'buttons';
        $default['send_all_button'] = true;
        $user_settings[$user_id] = $default;
    }
    return $user_settings[$user_id];
}

function save_user_settings($user_id, $settings) {
    global $user_settings;
    $user_settings[$user_id] = $settings;
}

function apiRequest($method, $params = [], $is_multipart = false) {
    $url = "https://api.telegram.org/bot" . BOT_TOKEN . "/" . $method;
    if ($is_multipart) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $params);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $res = curl_exec($ch);
        curl_close($ch);
        return $res;
    } else {
        $options = ['http' => ['method' => 'POST', 'content' => http_build_query($params), 'header' => "Content-Type: application/x-www-form-urlencoded\r\n"]];
        $context = stream_context_create($options);
        return @file_get_contents($url, false, $context);
    }
}

function sendMessage($chat_id, $text, $reply_markup = null, $parse_mode = 'HTML', $delete_after = null) {
    global $delete_queue;
    $data = ['chat_id' => $chat_id, 'text' => $text];
    if ($reply_markup) $data['reply_markup'] = json_encode($reply_markup);
    if ($parse_mode) $data['parse_mode'] = $parse_mode;
    $result = apiRequest('sendMessage', $data);
    $res = json_decode($result, true);
    if ($res && $res['ok'] && $delete_after) {
        $msg_id = $res['result']['message_id'];
        $delete_queue[] = ['chat_id' => $chat_id, 'message_id' => $msg_id, 'time' => time() + $delete_after];
    }
    return $res;
}

function copyMessage($chat_id, $from_chat_id, $message_id, $caption = null, $delete_after = null) {
    global $delete_queue;
    $data = ['chat_id' => $chat_id, 'from_chat_id' => $from_chat_id, 'message_id' => $message_id];
    if ($caption) $data['caption'] = $caption;
    $result = apiRequest('copyMessage', $data);
    $res = json_decode($result, true);
    if ($res && $res['ok'] && $delete_after) {
        $msg_id = $res['result']['message_id'];
        $delete_queue[] = ['chat_id' => $chat_id, 'message_id' => $msg_id, 'time' => time() + $delete_after];
    }
    return $res;
}

function editMessage($chat_id, $message_id, $text, $reply_markup = null) {
    $data = ['chat_id' => $chat_id, 'message_id' => $message_id, 'text' => $text];
    if ($reply_markup) $data['reply_markup'] = json_encode($reply_markup);
    return apiRequest('editMessageText', $data);
}

function deleteMessage($chat_id, $message_id) {
    return apiRequest('deleteMessage', ['chat_id' => $chat_id, 'message_id' => $message_id]);
}

function answerCallbackQuery($callback_query_id, $text = null, $alert = false) {
    $data = ['callback_query_id' => $callback_query_id];
    if ($text) $data['text'] = $text;
    if ($alert) $data['show_alert'] = true;
    apiRequest('answerCallbackQuery', $data);
}

function process_delete_queue() {
    global $delete_queue;
    $now = time();
    foreach ($delete_queue as $i => $item) {
        if ($now >= $item['time']) {
            deleteMessage($item['chat_id'], $item['message_id']);
            unset($delete_queue[$i]);
        }
    }
}

function scan_channel_old_posts($channel_id, $limit = 100) {
    global $pdo;
    $offset = 0;
    $stats = json_decode(file_get_contents(STATS_FILE), true);
    if (!$stats['auto_scan']) return;
    
    while (true) {
        $result = apiRequest('getChatHistory', [
            'chat_id' => $channel_id,
            'limit' => $limit,
            'offset' => $offset
        ]);
        $data = json_decode($result, true);
        if (!$data || !$data['ok'] || empty($data['result'])) break;
        
        foreach ($data['result'] as $msg) {
            $msg_id = $msg['message_id'];
            $caption = '';
            $file_id = '';
            $file_size = 0;
            
            if (isset($msg['video'])) {
                $caption = $msg['caption'] ?? $msg['video']['file_name'] ?? 'Video';
                $file_id = $msg['video']['file_id'];
                $file_size = $msg['video']['file_size'] ?? 0;
            } elseif (isset($msg['document'])) {
                $caption = $msg['caption'] ?? $msg['document']['file_name'] ?? 'Document';
                $file_id = $msg['document']['file_id'];
                $file_size = $msg['document']['file_size'] ?? 0;
            } elseif (isset($msg['text'])) {
                $caption = $msg['text'];
            } else continue;
            
            $quality = 'Unknown';
            if (stripos($caption, '1080p') !== false) $quality = '1080p';
            elseif (stripos($caption, '720p') !== false) $quality = '720p';
            elseif (stripos($caption, '480p') !== false) $quality = '480p';
            
            $stmt = $pdo->prepare("INSERT OR IGNORE INTO movie_metadata (movie_name, message_id, channel_id, file_id, caption, date, file_size, quality) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$caption, $msg_id, $channel_id, $file_id, $caption, date('d-m-Y'), $file_size, $quality]);
            
            $stmt = $pdo->prepare("INSERT INTO movies (movie_name, message_id, channel_id, file_id, caption, date, file_size, quality, content) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $search_content = $caption . ' ' . $quality;
            $stmt->execute([$caption, $msg_id, $channel_id, $file_id, $caption, date('d-m-Y'), $file_size, $quality, $search_content]);
        }
        
        $offset += $limit;
        if (count($data['result']) < $limit) break;
        usleep(500000);
    }
    
    $stats['last_scan'] = date('Y-m-d H:i:s');
    file_put_contents(STATS_FILE, json_encode($stats, JSON_PRETTY_PRINT));
}

function smart_search_fts($query) {
    global $pdo;
    $query = trim($query);
    $terms = explode(' ', $query);
    $fts_query = implode('* ', $terms) . '*';
    
    $stmt = $pdo->prepare("SELECT movie_name, message_id, channel_id, file_id, caption, quality, file_size, date FROM movies WHERE movies MATCH ? ORDER BY rank LIMIT 50");
    $stmt->execute([$fts_query]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function check_cooldown($user_id) {
    global $user_cooldown;
    $settings = init_user_settings($user_id);
    $cooldown = $settings['search_cooldown'];
    
    if (isset($user_cooldown[$user_id]) && time() - $user_cooldown[$user_id] < $cooldown) {
        $wait = $cooldown - (time() - $user_cooldown[$user_id]);
        return $wait;
    }
    $user_cooldown[$user_id] = time();
    return 0;
}

function build_progress_bar($current, $total, $size = 10) {
    $filled = round(($current / $total) * $size);
    $empty = $size - $filled;
    return '▓' . str_repeat('▓', $filled - 1) . str_repeat('░', $empty);
}

function send_with_progress($chat_id, $text, $duration, $callback) {
    $msg = sendMessage($chat_id, $text . "\n\n⏳ " . build_progress_bar(0, $duration) . " 0%");
    if (!$msg || !$msg['ok']) return;
    
    $msg_id = $msg['result']['message_id'];
    $start = time();
    
    while (time() - $start < $duration) {
        $elapsed = time() - $start;
        $percent = round(($elapsed / $duration) * 100);
        $bar = build_progress_bar($elapsed, $duration);
        editMessage($chat_id, $msg_id, $text . "\n\n⏳ " . $bar . " " . $percent . "%");
        sleep(1);
    }
    
    editMessage($chat_id, $msg_id, $text . "\n\n✅ Complete!");
    sleep(1);
    deleteMessage($chat_id, $msg_id);
    $callback();
}

function build_search_keyboard($results, $page = 1, $total_pages = 1, $user_id = null) {
    $settings = init_user_settings($user_id);
    $kb = ['inline_keyboard' => []];
    $row = [];
    $count = 0;
    
    foreach ($results as $r) {
        $name = strlen($r['movie_name']) > 30 ? substr($r['movie_name'], 0, 27) . '...' : $r['movie_name'];
        $quality = $r['quality'] ? ' [' . $r['quality'] . ']' : '';
        $row[] = ['text' => '🎬 ' . $name . $quality, 'callback_data' => 'movie_' . $r['message_id'] . '_' . $r['channel_id']];
        $count++;
        if ($count % 2 == 0) {
            $kb['inline_keyboard'][] = $row;
            $row = [];
        }
    }
    if (!empty($row)) $kb['inline_keyboard'][] = $row;
    
    if ($settings['send_all_button']) {
        $all_row = [];
        $all_row[] = ['text' => '📦 SEND ALL (' . count($results) . ')', 'callback_data' => 'send_all_' . $page];
        $kb['inline_keyboard'][] = $all_row;
    }
    
    $nav_row = [];
    if ($page > 1) $nav_row[] = ['text' => '⬅️ Prev', 'callback_data' => 'page_' . ($page - 1) . '_' . urlencode(json_encode($results))];
    $nav_row[] = ['text' => "📄 $page/$total_pages", 'callback_data' => 'current'];
    if ($page < $total_pages) $nav_row[] = ['text' => 'Next ➡️', 'callback_data' => 'page_' . ($page + 1) . '_' . urlencode(json_encode($results))];
    $kb['inline_keyboard'][] = $nav_row;
    
    return $kb;
}

function send_movie_with_attribution($chat_id, $message_id, $channel_id, $user_id, $username = 'User') {
    $caption = "🎬 **REQUESTED BY** : @" . $username . "\n\n📢 Join: @EntertainmentTadka786\n💬 Request: @EntertainmentTadka7860";
    
    $settings = init_user_settings($user_id);
    if ($settings['spoiler_mode']) {
        $caption = "⚠️ **SPOILER ALERT** ⚠️\n\n" . $caption;
    }
    
    $result = copyMessage($chat_id, $channel_id, $message_id, $caption, AUTO_DELETE_FILES);
    
    $msg = sendMessage($chat_id, "⚠️ File Delete in " . AUTO_DELETE_FILES . "s\n\n" . build_progress_bar(0, AUTO_DELETE_FILES) . " 0%", null, 'HTML', AUTO_DELETE_FILES);
    
    return $result;
}

function settings_panel($user_id) {
    $settings = init_user_settings($user_id);
    $kb = ['inline_keyboard' => [
        [['text' => '🔎 Search Settings', 'callback_data' => 'settings_search']],
        [['text' => '📥 Download Settings', 'callback_data' => 'settings_download']],
        [['text' => '🎬 Layout Settings', 'callback_data' => 'settings_layout']],
        [['text' => '⚙️ Bot Preferences', 'callback_data' => 'settings_preferences']],
        [['text' => '🔄 Reset to Default', 'callback_data' => 'settings_reset']],
        [['text' => '◀️ Back', 'callback_data' => 'back_main']]
    ]];
    
    $text = "⚙️ **Settings Panel**\n\n";
    $text .= "Current Settings:\n";
    $text .= "• Auto Scan: " . ($settings['auto_scan'] ? '✅ ON' : '❌ OFF') . "\n";
    $text .= "• Spoiler Mode: " . ($settings['spoiler_mode'] ? '✅ ON' : '❌ OFF') . "\n";
    $text .= "• Top Results: {$settings['top_results']}\n";
    $text .= "• Priority: {$settings['priority_sorting']}\n";
    $text .= "• Layout: {$settings['result_layout']}\n";
    $text .= "• Send All: " . ($settings['send_all_button'] ? '✅ ON' : '❌ OFF') . "\n";
    
    return ['text' => $text, 'keyboard' => $kb];
}

function admin_panel($chat_id) {
    if ($chat_id != ADMIN_ID) return;
    
    $stats = json_decode(file_get_contents(STATS_FILE), true);
    $pdo = new PDO("sqlite:" . DB_FILE);
    $total = $pdo->query("SELECT COUNT(*) FROM movie_metadata")->fetchColumn();
    $users = json_decode(file_get_contents(USERS_FILE), true);
    
    $kb = ['inline_keyboard' => [
        [['text' => '📊 System Stats', 'callback_data' => 'admin_stats']],
        [['text' => '🔄 Auto Scan', 'callback_data' => 'admin_scan_toggle']],
        [['text' => '📥 Manual Scan', 'callback_data' => 'admin_scan_now']],
        [['text' => '👥 Users List', 'callback_data' => 'admin_users']],
        [['text' => '🗑️ Cleanup', 'callback_data' => 'admin_cleanup']],
        [['text' => '📦 Backup', 'callback_data' => 'admin_backup']]
    ]];
    
    $text = "👑 **Admin Panel**\n\n";
    $text .= "• Total Movies: $total\n";
    $text .= "• Total Users: " . count($users['users']) . "\n";
    $text .= "• Auto Scan: " . ($stats['auto_scan'] ? '✅ ON' : '❌ OFF') . "\n";
    $text .= "• Last Scan: " . ($stats['last_scan'] ?? 'Never') . "\n";
    
    sendMessage($chat_id, $text, $kb, 'HTML');
}

function backup_all() {
    $backup_dir = BACKUP_DIR . date('Y-m-d_H-i-s') . '/';
    mkdir($backup_dir, 0777, true);
    
    copy(DB_FILE, $backup_dir . 'movies.db');
    copy(USERS_FILE, $backup_dir . 'users.json');
    copy(STATS_FILE, $backup_dir . 'stats.json');
    copy(SETTINGS_FILE, $backup_dir . 'settings.json');
    
    $files = glob(BACKUP_DIR . '*', GLOB_ONLYDIR);
    if (count($files) > 7) {
        usort($files, function($a, $b) { return filemtime($a) - filemtime($b); });
        $to_delete = array_slice($files, 0, count($files) - 7);
        foreach ($to_delete as $dir) {
            array_map('unlink', glob("$dir/*"));
            rmdir($dir);
        }
    }
    
    return $backup_dir;
}

function cleanup_temp() {
    global $delete_queue;
    $delete_queue = [];
    $files = glob(BACKUP_DIR . 'temp_*');
    foreach ($files as $f) unlink($f);
    return count($files);
}

$update = json_decode(file_get_contents('php://input'), true);
if ($update) {
    process_delete_queue();
    
    if (isset($update['channel_post'])) {
        $msg = $update['channel_post'];
        $chat_id = $msg['chat']['id'];
        $msg_id = $msg['message_id'];
        
        foreach ($channel_list as $ch) {
            if ($chat_id == $ch['id']) {
                $caption = '';
                $file_id = '';
                $file_size = 0;
                
                if (isset($msg['video'])) {
                    $caption = $msg['caption'] ?? $msg['video']['file_name'] ?? 'Video';
                    $file_id = $msg['video']['file_id'];
                    $file_size = $msg['video']['file_size'] ?? 0;
                } elseif (isset($msg['document'])) {
                    $caption = $msg['caption'] ?? $msg['document']['file_name'] ?? 'Document';
                    $file_id = $msg['document']['file_id'];
                    $file_size = $msg['document']['file_size'] ?? 0;
                } elseif (isset($msg['text'])) {
                    $caption = $msg['text'];
                } else continue;
                
                $quality = 'Unknown';
                if (stripos($caption, '1080p') !== false) $quality = '1080p';
                elseif (stripos($caption, '720p') !== false) $quality = '720p';
                elseif (stripos($caption, '480p') !== false) $quality = '480p';
                
                $stmt = $pdo->prepare("INSERT INTO movie_metadata (movie_name, message_id, channel_id, file_id, caption, date, file_size, quality) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                $stmt->execute([$caption, $msg_id, $chat_id, $file_id, $caption, date('d-m-Y'), $file_size, $quality]);
                
                $stmt = $pdo->prepare("INSERT INTO movies (movie_name, message_id, channel_id, file_id, caption, date, file_size, quality, content) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
                $search_content = $caption . ' ' . $quality;
                $stmt->execute([$caption, $msg_id, $chat_id, $file_id, $caption, date('d-m-Y'), $file_size, $quality, $search_content]);
                
                $stats = json_decode(file_get_contents(STATS_FILE), true);
                $stats['total_movies']++;
                file_put_contents(STATS_FILE, json_encode($stats, JSON_PRETTY_PRINT));
                break;
            }
        }
    }
    
    if (isset($update['message'])) {
        $msg = $update['message'];
        $chat_id = $msg['chat']['id'];
        $user_id = $msg['from']['id'];
        $text = isset($msg['text']) ? trim($msg['text']) : '';
        $username = $msg['from']['username'] ?? 'User';
        
        $users = json_decode(file_get_contents(USERS_FILE), true);
        if (!isset($users['users'][$user_id])) {
            $users['users'][$user_id] = [
                'first_name' => $msg['from']['first_name'] ?? '',
                'username' => $username,
                'joined' => date('Y-m-d H:i:s'),
                'last_active' => date('Y-m-d H:i:s'),
                'searches' => 0,
                'requests' => 0
            ];
            $users['total_requests']++;
            file_put_contents(USERS_FILE, json_encode($users, JSON_PRETTY_PRINT));
            
            $stats = json_decode(file_get_contents(STATS_FILE), true);
            $stats['total_users']++;
            file_put_contents(STATS_FILE, json_encode($stats, JSON_PRETTY_PRINT));
        }
        $users['users'][$user_id]['last_active'] = date('Y-m-d H:i:s');
        file_put_contents(USERS_FILE, json_encode($users, JSON_PRETTY_PRINT));
        
        init_user_settings($user_id);
        
        if (strpos($text, '/') === 0) {
            $parts = explode(' ', $text);
            $cmd = strtolower($parts[0]);
            
            if ($cmd == '/start') {
                $welcome = "🎬 **Welcome to Entertainment Tadka Bot!**\n\n";
                $welcome .= "🔍 Simply type any movie name to search\n";
                $welcome .= "📢 Channel: @EntertainmentTadka786\n";
                $welcome .= "💬 Request: @EntertainmentTadka7860\n\n";
                $welcome .= "⚙️ Use /settings to customize\n";
                $welcome .= "👑 Admin: /admin";
                sendMessage($chat_id, $welcome, null, 'HTML', AUTO_DELETE_TEXT);
            }
            elseif ($cmd == '/settings') {
                $panel = settings_panel($user_id);
                sendMessage($chat_id, $panel['text'], $panel['keyboard'], 'HTML');
            }
            elseif ($cmd == '/admin' && $user_id == ADMIN_ID) {
                admin_panel($chat_id);
            }
            elseif ($cmd == '/scan' && $user_id == ADMIN_ID) {
                sendMessage($chat_id, "🔄 Scanning all channels...");
                foreach ($channel_list as $ch) {
                    scan_channel_old_posts($ch['id'], 50);
                }
                sendMessage($chat_id, "✅ Scan complete!");
            }
            elseif ($cmd == '/stats' && $user_id == ADMIN_ID) {
                $stats = json_decode(file_get_contents(STATS_FILE), true);
                $pdo = new PDO("sqlite:" . DB_FILE);
                $total = $pdo->query("SELECT COUNT(*) FROM movie_metadata")->fetchColumn();
                $users = json_decode(file_get_contents(USERS_FILE), true);
                $text = "📊 **Bot Statistics**\n\n";
                $text .= "• Movies: $total\n";
                $text .= "• Users: " . count($users['users']) . "\n";
                $text .= "• Searches: {$stats['total_searches']}\n";
                $text .= "• Requests: {$stats['total_requests']}\n";
                $text .= "• Auto Scan: " . ($stats['auto_scan'] ? 'ON' : 'OFF') . "\n";
                $text .= "• Last Scan: {$stats['last_scan']}\n";
                sendMessage($chat_id, $text, null, 'HTML');
            }
            elseif ($cmd == '/help') {
                $help = "📋 **Available Commands**\n\n";
                $help .= "/start - Welcome\n";
                $help .= "/settings - Customize bot\n";
                $help .= "/help - This message\n";
                $help .= "/admin - Admin panel (admin only)\n\n";
                $help .= "Just type any movie name to search!";
                sendMessage($chat_id, $help, null, 'HTML', AUTO_DELETE_TEXT);
            }
        } elseif (!empty($text)) {
            $cooldown = check_cooldown($user_id);
            if ($cooldown > 0) {
                sendMessage($chat_id, "⏳ Please wait $cooldown seconds before next search", null, 'HTML', AUTO_DELETE_TEXT);
            } else {
                $search_msg = sendMessage($chat_id, "🔍 Searching for: $text...", null, 'HTML', AUTO_DELETE_RESULTS);
                
                $results = smart_search_fts($text);
                
                if (empty($results)) {
                    editMessage($chat_id, $search_msg['result']['message_id'], "❌ No movies found for: $text\n\n📝 Request at @EntertainmentTadka7860");
                    
                    $users = json_decode(file_get_contents(USERS_FILE), true);
                    $users['users'][$user_id]['requests']++;
                    file_put_contents(USERS_FILE, json_encode($users, JSON_PRETTY_PRINT));
                    
                    $stats = json_decode(file_get_contents(STATS_FILE), true);
                    $stats['total_requests']++;
                    file_put_contents(STATS_FILE, json_encode($stats, JSON_PRETTY_PRINT));
                } else {
                    $settings = init_user_settings($user_id);
                    $top = array_slice($results, 0, $settings['top_results']);
                    
                    if ($settings['priority_sorting'] == 'size') {
                        usort($top, function($a, $b) { return $b['file_size'] - $a['file_size']; });
                    } elseif ($settings['priority_sorting'] == 'quality') {
                        usort($top, function($a, $b) { 
                            $q = ['1080p' => 3, '720p' => 2, '480p' => 1, 'Unknown' => 0];
                            return ($q[$b['quality']] ?? 0) - ($q[$a['quality']] ?? 0);
                        });
                    }
                    
                    $total_pages = ceil(count($top) / 10);
                    $page_results = array_slice($top, 0, 10);
                    
                    $result_text = "✅ Found " . count($results) . " results for: $text\n\n";
                    foreach ($page_results as $i => $r) {
                        $size = $r['file_size'] ? round($r['file_size'] / 1024 / 1024, 1) . 'MB' : 'Unknown';
                        $result_text .= ($i+1) . ". {$r['movie_name']}\n   📊 {$r['quality']} | {$size}\n";
                    }
                    
                    $kb = build_search_keyboard($page_results, 1, $total_pages, $user_id);
                    editMessage($chat_id, $search_msg['result']['message_id'], $result_text, $kb);
                    
                    $stats = json_decode(file_get_contents(STATS_FILE), true);
                    $stats['total_searches']++;
                    file_put_contents(STATS_FILE, json_encode($stats, JSON_PRETTY_PRINT));
                    
                    $users = json_decode(file_get_contents(USERS_FILE), true);
                    $users['users'][$user_id]['searches']++;
                    file_put_contents(USERS_FILE, json_encode($users, JSON_PRETTY_PRINT));
                }
            }
        }
    }
    
    if (isset($update['callback_query'])) {
        $query = $update['callback_query'];
        $user_id = $query['from']['id'];
        $chat_id = $query['message']['chat']['id'];
        $msg_id = $query['message']['message_id'];
        $data = $query['data'];
        
        init_user_settings($user_id);
        
        if (strpos($data, 'movie_') === 0) {
            $parts = explode('_', $data);
            $message_id = $parts[1];
            $channel_id = $parts[2];
            $username = $query['from']['username'] ?? 'User';
            
            answerCallbackQuery($query['id'], "📥 Sending movie...");
            send_movie_with_attribution($chat_id, $message_id, $channel_id, $user_id, $username);
            
            deleteMessage($chat_id, $msg_id);
        }
        elseif (strpos($data, 'send_all_') === 0) {
            $page = explode('_', $data)[2];
            $msg_text = $query['message']['text'];
            preg_match('/for: (.*?)\n/', $msg_text, $matches);
            $query_text = $matches[1] ?? '';
            
            $results = smart_search_fts($query_text);
            $settings = init_user_settings($user_id);
            $top = array_slice($results, 0, $settings['top_results']);
            
            answerCallbackQuery($query['id'], "📦 Sending all " . count($top) . " movies...");
            
            $progress_msg = sendMessage($chat_id, "⏳ Sending 0/" . count($top) . " movies...");
            $i = 1;
            foreach ($top as $r) {
                send_movie_with_attribution($chat_id, $r['message_id'], $r['channel_id'], $user_id, $query['from']['username'] ?? 'User');
                editMessage($chat_id, $progress_msg['result']['message_id'], "⏳ Sending $i/" . count($top) . " movies...");
                $i++;
                usleep(300000);
            }
            deleteMessage($chat_id, $progress_msg['result']['message_id']);
            sendMessage($chat_id, "✅ Sent all " . count($top) . " movies!", null, 'HTML', AUTO_DELETE_TEXT);
            deleteMessage($chat_id, $msg_id);
        }
        elseif (strpos($data, 'page_') === 0) {
            $parts = explode('_', $data, 3);
            $page = (int)$parts[1];
            $results_json = urldecode($parts[2]);
            $results = json_decode($results_json, true);
            
            $start = ($page - 1) * 10;
            $page_results = array_slice($results, $start, 10);
            $total_pages = ceil(count($results) / 10);
            
            $result_text = "✅ Found " . count($results) . " results\n\n";
            foreach ($page_results as $i => $r) {
                $size = $r['file_size'] ? round($r['file_size'] / 1024 / 1024, 1) . 'MB' : 'Unknown';
                $result_text .= ($start + $i + 1) . ". {$r['movie_name']}\n   📊 {$r['quality']} | {$size}\n";
            }
            
            $kb = build_search_keyboard($page_results, $page, $total_pages, $user_id);
            editMessage($chat_id, $msg_id, $result_text, $kb);
            answerCallbackQuery($query['id'], "Page $page");
        }
        elseif ($data == 'current') {
            answerCallbackQuery($query['id'], "You're on this page");
        }
        elseif (strpos($data, 'settings_') === 0) {
            $setting = str_replace('settings_', '', $data);
            $settings = init_user_settings($user_id);
            $kb = ['inline_keyboard' => []];
            $text = '';
            
            if ($setting == 'search') {
                $text = "🔎 **Search Settings**\n\n";
                $text .= "• Top Results: {$settings['top_results']}\n";
                $text .= "• Cooldown: {$settings['search_cooldown']}s\n";
                
                $kb['inline_keyboard'] = [
                    [['text' => 'Top Results 5', 'callback_data' => 'set_top_5'], ['text' => 'Top Results 10', 'callback_data' => 'set_top_10'], ['text' => 'Top Results 20', 'callback_data' => 'set_top_20']],
                    [['text' => 'Cooldown 3s', 'callback_data' => 'set_cooldown_3'], ['text' => 'Cooldown 5s', 'callback_data' => 'set_cooldown_5'], ['text' => 'Cooldown 10s', 'callback_data' => 'set_cooldown_10']],
                    [['text' => '◀️ Back', 'callback_data' => 'back_settings']]
                ];
            }
            elseif ($setting == 'download') {
                $text = "📥 **Download Settings**\n\n";
                $text .= "• Priority: {$settings['priority_sorting']}\n";
                $text .= "• Auto Delete: {$settings['auto_delete_files']}s\n";
                
                $kb['inline_keyboard'] = [
                    [['text' => 'Sort by Size', 'callback_data' => 'set_priority_size'], ['text' => 'Sort by Quality', 'callback_data' => 'set_priority_quality']],
                    [['text' => 'Delete 60s', 'callback_data' => 'set_delete_60'], ['text' => 'Delete 120s', 'callback_data' => 'set_delete_120'], ['text' => 'Delete 180s', 'callback_data' => 'set_delete_180']],
                    [['text' => '◀️ Back', 'callback_data' => 'back_settings']]
                ];
            }
            elseif ($setting == 'layout') {
                $text = "🎬 **Layout Settings**\n\n";
                $text .= "• Result Layout: {$settings['result_layout']}\n";
                $text .= "• Send All Button: " . ($settings['send_all_button'] ? '✅' : '❌') . "\n";
                
                $kb['inline_keyboard'] = [
                    [['text' => 'Buttons Layout', 'callback_data' => 'set_layout_buttons'], ['text' => 'Text Layout', 'callback_data' => 'set_layout_text']],
                    [['text' => 'Send All ON', 'callback_data' => 'set_sendall_on'], ['text' => 'Send All OFF', 'callback_data' => 'set_sendall_off']],
                    [['text' => '◀️ Back', 'callback_data' => 'back_settings']]
                ];
            }
            elseif ($setting == 'preferences') {
                $text = "⚙️ **Bot Preferences**\n\n";
                $text .= "• Spoiler Mode: " . ($settings['spoiler_mode'] ? '✅' : '❌') . "\n";
                
                $kb['inline_keyboard'] = [
                    [['text' => 'Spoiler ON', 'callback_data' => 'set_spoiler_on'], ['text' => 'Spoiler OFF', 'callback_data' => 'set_spoiler_off']],
                    [['text' => '◀️ Back', 'callback_data' => 'back_settings']]
                ];
            }
            elseif ($setting == 'reset') {
                $default = json_decode(file_get_contents(SETTINGS_FILE), true);
                $user_settings[$user_id] = $default;
                $text = "🔄 Settings reset to default!";
                $panel = settings_panel($user_id);
                editMessage($chat_id, $msg_id, $panel['text'], $panel['keyboard']);
                answerCallbackQuery($query['id'], "Reset complete!");
                return;
            }
            
            if ($text) {
                editMessage($chat_id, $msg_id, $text, $kb);
                answerCallbackQuery($query['id'], ucfirst($setting) . " settings");
            }
        }
        elseif (strpos($data, 'set_') === 0) {
            $parts = explode('_', $data, 3);
            $type = $parts[1];
            $value = $parts[2] ?? '';
            $settings = init_user_settings($user_id);
            
            if ($type == 'top') {
                $settings['top_results'] = (int)$value;
                answerCallbackQuery($query['id'], "Top results set to $value");
            }
            elseif ($type == 'cooldown') {
                $settings['search_cooldown'] = (int)$value;
                answerCallbackQuery($query['id'], "Cooldown set to {$value}s");
            }
            elseif ($type == 'priority') {
                $settings['priority_sorting'] = $value;
                answerCallbackQuery($query['id'], "Priority set to $value");
            }
            elseif ($type == 'delete') {
                $settings['auto_delete_files'] = (int)$value;
                answerCallbackQuery($query['id'], "Auto delete set to {$value}s");
            }
            elseif ($type == 'layout') {
                $settings['result_layout'] = $value;
                answerCallbackQuery($query['id'], "Layout set to $value");
            }
            elseif ($type == 'sendall') {
                $settings['send_all_button'] = ($value == 'on');
                answerCallbackQuery($query['id'], "Send All " . ($value == 'on' ? 'ON' : 'OFF'));
            }
            elseif ($type == 'spoiler') {
                $settings['spoiler_mode'] = ($value == 'on');
                answerCallbackQuery($query['id'], "Spoiler Mode " . ($value == 'on' ? 'ON' : 'OFF'));
            }
            
            save_user_settings($user_id, $settings);
            
            $panel = settings_panel($user_id);
            editMessage($chat_id, $msg_id, $panel['text'], $panel['keyboard']);
        }
        elseif ($data == 'back_settings') {
            $panel = settings_panel($user_id);
            editMessage($chat_id, $msg_id, $panel['text'], $panel['keyboard']);
            answerCallbackQuery($query['id'], "Back to main settings");
        }
        elseif (strpos($data, 'admin_') === 0) {
            if ($user_id != ADMIN_ID) {
                answerCallbackQuery($query['id'], "Unauthorized", true);
                return;
            }
            
            $action = str_replace('admin_', '', $data);
            
            if ($action == 'stats') {
                $stats = json_decode(file_get_contents(STATS_FILE), true);
                $pdo = new PDO("sqlite:" . DB_FILE);
                $total = $pdo->query("SELECT COUNT(*) FROM movie_metadata")->fetchColumn();
                $users = json_decode(file_get_contents(USERS_FILE), true);
                $text = "📊 **System Stats**\n\n";
                $text .= "• Movies: $total\n";
                $text .= "• Users: " . count($users['users']) . "\n";
                $text .= "• Searches: {$stats['total_searches']}\n";
                $text .= "• Requests: {$stats['total_requests']}\n";
                $text .= "• Auto Scan: " . ($stats['auto_scan'] ? 'ON' : 'OFF') . "\n";
                $text .= "• Last Scan: {$stats['last_scan']}\n";
                editMessage($chat_id, $msg_id, $text);
                answerCallbackQuery($query['id'], "Stats updated");
            }
            elseif ($action == 'scan_toggle') {
                $stats = json_decode(file_get_contents(STATS_FILE), true);
                $stats['auto_scan'] = !$stats['auto_scan'];
                file_put_contents(STATS_FILE, json_encode($stats, JSON_PRETTY_PRINT));
                admin_panel($chat_id);
                answerCallbackQuery($query['id'], "Auto Scan " . ($stats['auto_scan'] ? 'ON' : 'OFF'));
            }
            elseif ($action == 'scan_now') {
                answerCallbackQuery($query['id'], "Scanning started...");
                editMessage($chat_id, $msg_id, "🔄 Scanning all channels...");
                foreach ($channel_list as $ch) {
                    scan_channel_old_posts($ch['id'], 50);
                }
                editMessage($chat_id, $msg_id, "✅ Scan complete!");
                admin_panel($chat_id);
            }
            elseif ($action == 'users') {
                $users = json_decode(file_get_contents(USERS_FILE), true);
                $text = "👥 **Users List**\n\n";
                $i = 1;
                foreach ($users['users'] as $uid => $udata) {
                    $text .= "$i. @{$udata['username']} | Searches: {$udata['searches']} | Requests: {$udata['requests']}\n";
                    $i++;
                    if ($i > 20) {
                        $text .= "... and " . (count($users['users']) - 20) . " more";
                        break;
                    }
                }
                editMessage($chat_id, $msg_id, $text);
                answerCallbackQuery($query['id'], "Users list");
            }
            elseif ($action == 'cleanup') {
                $count = cleanup_temp();
                editMessage($chat_id, $msg_id, "✅ Cleaned $count temp files");
                answerCallbackQuery($query['id'], "Cleanup done");
            }
            elseif ($action == 'backup') {
                $dir = backup_all();
                editMessage($chat_id, $msg_id, "✅ Backup created at: $dir");
                answerCallbackQuery($query['id'], "Backup complete");
            }
        }
        elseif ($data == 'back_main') {
            deleteMessage($chat_id, $msg_id);
            answerCallbackQuery($query['id'], "Back to main");
        }
    }
}

if (!isset($update) || !$update) {
    $stats = json_decode(file_get_contents(STATS_FILE), true);
    $pdo = new PDO("sqlite:" . DB_FILE);
    $total = $pdo->query("SELECT COUNT(*) FROM movie_metadata")->fetchColumn();
    $users = json_decode(file_get_contents(USERS_FILE), true);
    
    echo "<h1>🎬 Entertainment Tadka Bot</h1>";
    echo "<p><strong>Channel:</strong> @EntertainmentTadka786</p>";
    echo "<p><strong>Status:</strong> ✅ Running</p>";
    echo "<p><strong>Total Movies:</strong> $total</p>";
    echo "<p><strong>Total Users:</strong> " . count($users['users']) . "</p>";
    echo "<p><strong>Total Searches:</strong> {$stats['total_searches']}</p>";
    echo "<p><a href='?setwebhook=1'>Set Webhook</a></p>";
}

if (isset($_GET['setwebhook'])) {
    $url = (isset($_SERVER['HTTPS']) ? 'https' : 'http') . "://$_SERVER[HTTP_HOST]$_SERVER[REQUEST_URI]";
    $url = str_replace('?setwebhook=1', '', $url);
    $result = apiRequest('setWebhook', ['url' => $url]);
    echo "<h2>Webhook Set</h2>";
    echo "<pre>" . htmlspecialchars($result) . "</pre>";
    exit;
}

if (isset($_GET['init_scan'])) {
    foreach ($channel_list as $ch) {
        scan_channel_old_posts($ch['id'], 100);
    }
    echo "✅ Initial scan complete!";
    exit;
}
?>
