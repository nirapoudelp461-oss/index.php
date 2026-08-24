<?php
// =============================================
// TeraShare — Complete File Hosting & Earnings Platform
// Single PHP File — Firebase RTDB + ImgBB + Uqload
// =============================================
session_start();
header('Content-Type: text/html; charset=UTF-8');
date_default_timezone_set('UTC');

// ===== CONFIGURATION =====
 $FIREBASE_CONFIG = [
    'apiKey'    => 'AIzaSyAgOOC2KUhTSm08NuMztHUlokVsqMnyK3U',
    'authDomain'=> 'terabox-video-player-13c5a.firebaseapp.com',
    'databaseURL'=> 'https://terabox-video-player-13c5a-default-rtdb.firebaseio.com',
    'projectId' => 'terabox-video-player-13c5a',
    'storageBucket'=> 'terabox-video-player-13c5a.firebasestorage.app',
    'messagingSenderId'=> '757397549041',
    'appId'     => '1:757397549041:web:b59ff12756a7adcb645e50',
    'measurementId'=> 'G-N2VHVGTSMJ'
];
 $IMGBB_API_KEY = 'ec4f4afacb1ec23a7fcc5e58d19c80c7';
 $UQLOAD_API_KEY = '157749yrllmiwrpo26eodf';
 $BOT_USERNAME = 'TeraShareBot';
 $APP_URL = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . strtok($_SERVER['REQUEST_URI'], '?');
 $MIN_VIEWS_FOR_EARNING = 200;
 $OG_LINK_CPM = 2.5;
 $OG_VIDEO_CPM = 4.0;
 $OG_COMMISSION_PERCENT = 2;
 $PLANS = [
    'free'    => ['price'=>0, 'storage'=>10, 'bonus'=>0, 'total'=>10, 'duration'=>'Unlimited', 'label'=>'🆓 FREE', 'color'=>'#6b7280'],
    'basic'   => ['price'=>2.99, 'storage'=>30, 'bonus'=>10, 'total'=>40, 'duration'=>'30 Days', 'label'=>'🔵 BASIC', 'color'=>'#3b82f6'],
    'pro'     => ['price'=>24.99, 'storage'=>100, 'bonus'=>20, 'total'=>120, 'duration'=>'90 Days', 'label'=>'🟣 PRO', 'color'=>'#8b5cf6'],
    'premium' => ['price'=>49.99, 'storage'=>250, 'bonus'=>50, 'total'=>300, 'duration'=>'180 Days', 'label'=>'🟡 PREMIUM', 'color'=>'#eab308'],
    'ultra'   => ['price'=>89.99, 'storage'=>500, 'bonus'=>100, 'total'=>600, 'duration'=>'365 Days', 'label'=>'👑 ULTRA', 'color'=>'#f59e0b']
];
 $REFERRAL_REWARDS = ['free'=>0, 'basic'=>5, 'pro'=>15, 'premium'=>30, 'ultra'=>60];
 $REFERRAL_NEW_USER_BONUS = 20;

// ===== FIREBASE DATABASE CLASS =====
class FirebaseDB {
    private $baseUrl;
    public function __construct($databaseURL) {
        $this->baseUrl = rtrim($databaseURL, '/') . '/';
    }
    private function req($path, $method='GET', $data=null) {
        $url = $this->baseUrl . ltrim($path, '/');
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            if ($data !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        } elseif ($method === 'PATCH') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PATCH');
            if ($data !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        } elseif ($method === 'DELETE') {
            curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
        }
        $resp = curl_exec($ch);
        $err = curl_error($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($err) return null;
        return json_decode($resp, true);
    }
    public function get($path) { return $this->req($path, 'GET'); }
    public function push($path, $data) { return $this->req($path, 'POST', $data); }
    public function set($path, $data) { return $this->req($path, 'PUT', $data); }
    public function update($path, $data) { return $this->req($path, 'PATCH', $data); }
    public function delete($path) { return $this->req($path, 'DELETE'); }
}

 $db = new FirebaseDB($FIREBASE_CONFIG['databaseURL']);

// ===== HELPER FUNCTIONS =====
function genId($len=20) { return substr(bin2hex(random_bytes($len)), 0, $len); }
function genRefCode($len=8) { return strtoupper(substr(bin2hex(random_bytes($len)), 0, $len)); }
function isLoggedIn() { return isset($_SESSION['uid']) && !empty($_SESSION['uid']); }
function currentUser() { return isLoggedIn() ? $_SESSION['uid'] : null; }
function getUser($db, $uid) { return $db->get("users/$uid"); }
function bytesToGB($bytes) { return round(($bytes / 1073741824), 2); }
function formatBytes($bytes) {
    if ($bytes >= 1073741824) return round($bytes/1073741824, 2).' GB';
    if ($bytes >= 1048576) return round($bytes/1048576, 2).' MB';
    if ($bytes >= 1024) return round($bytes/1024, 2).' KB';
    return $bytes.' B';
}
function getUserStorageGB($db, $uid) {
    $u = $db->get("users/$uid");
    if (!$u) return 10;
    $plan = $u['plan'] ?? 'free';
    $base = $u['storageGB'] ?? $GLOBALS['PLANS'][$plan]['total'];
    $bonus = $u['referralBonusGB'] ?? 0;
    return $base + $bonus;
}
function getUsedStorage($db, $uid) {
    $files = $db->get("files/$uid");
    if (!$files) return 0;
    $total = 0;
    foreach ($files as $f) { $total += ($f['fileSize'] ?? 0); }
    return $total;
}
function getCPM($db) {
    $cpm = $db->get('settings/cpm');
    return $cpm ?: ['link'=>2.5, 'video'=>4.0];
}
function calculateEarnings($views, $cpmRate, $minViews=200) {
    if ($views < $minViews) return 0;
    return round(($views / 1000) * $cpmRate, 4);
}
function uploadToImgBB($imageFile, $apiKey) {
    $ch = curl_init('https://api.imgbb.com/1/upload');
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, ['key'=>$apiKey, 'image'=>new CURLFile($imageFile['tmp_name'], $imageFile['type'], $imageFile['name'])]);
    $resp = curl_exec($ch);
    curl_close($ch);
    $data = json_decode($resp, true);
    return ($data && $data['success']) ? $data['data']['url'] : null;
}
function uploadToUqload($file, $title, $apiKey) {
    $ch = curl_init('https://s1.myvideo.com/upload/01');
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, ['key'=>$apiKey, 'file'=>new CURLFile($file['tmp_name'], $file['type'], $file['name']), 'file_title'=>$title]);
    $resp = curl_exec($ch);
    curl_close($ch);
    $data = json_decode($resp, true);
    if ($data && $data['status'] == 200 && isset($data['files'][0]['filecode'])) {
        return ['success'=>true, 'filecode'=>$data['files'][0]['filecode'], 'url'=>'https://s1.myvideo.com/'.$data['files'][0]['filecode']];
    }
    return ['success'=>false, 'error'=>$data['msg'] ?? 'Upload failed'];
}
function isValidUrl($url) { return filter_var($url, FILTER_VALIDATE_URL) !== false; }
function isTelegramLink($url) { return preg_match('/^https?:\/\/(t\.me|telegram\.me)\//i', $url); }
function sanitize($str) { return htmlspecialchars(trim($str), ENT_QUOTES, 'UTF-8'); }
function jsonResp($data, $code=200) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($data);
    exit;
}

// ===== API ROUTES =====
if (isset($_GET['api'])) {
    $action = $_GET['api'];

    // --- Auth: Register ---
    if ($action === 'register' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $email = sanitize($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $refCode = strtoupper(trim($_POST['refCode'] ?? ''));
        if (empty($email) || empty($password)) jsonResp(['error'=>'Email and password required'], 400);
        if (strlen($password) < 6) jsonResp(['error'=>'Password must be at least 6 characters'], 400);
        // Check if email exists
        $existing = $db->get('users');
        if ($existing) {
            foreach ($existing as $uid => $u) {
                if (isset($u['email']) && strtolower($u['email']) === strtolower($email)) {
                    jsonResp(['error'=>'Email already registered'], 400);
                }
            }
        }
        $uid = genId(28);
        $myRefCode = genRefCode(8);
        $userData = [
            'email' => $email,
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'firstName' => '',
            'lastName' => '',
            'displayName' => explode('@', $email)[0],
            'plan' => 'free',
            'storageGB' => 10,
            'referralBonusGB' => 0,
            'refCode' => $myRefCode,
            'referredBy' => '',
            'channelUrl' => '',
            'trafficSource' => '',
            'profileComplete' => false,
            'totalEarnings' => 0,
            'todayEarnings' => 0,
            'yesterdayEarnings' => 0,
            'currentMonthEarnings' => 0,
            'totalFiles' => 0,
            'currentMonthViews' => 0,
            'createdAt' => time(),
            'planExpiresAt' => 0,
            'lastEarningsReset' => date('Y-m-d')
        ];
        // Handle referral
        if (!empty($refCode)) {
            if ($refCode === $myRefCode) {
                jsonResp(['error'=>'Self-referral not allowed'], 400);
            }
            $allUsers = $db->get('users');
            $referrerUid = null;
            if ($allUsers) {
                foreach ($allUsers as $ruid => $ru) {
                    if (isset($ru['refCode']) && strtoupper($ru['refCode']) === $refCode) {
                        $referrerUid = $ruid;
                        break;
                    }
                }
            }
            if ($referrerUid) {
                $userData['referredBy'] = $referrerUid;
                $userData['referralBonusGB'] = $REFERRAL_NEW_USER_BONUS;
            } else {
                jsonResp(['error'=>'Invalid referral code'], 400);
            }
        }
        $db->set("users/$uid", $userData);
        $_SESSION['uid'] = $uid;
        jsonResp(['success'=>true, 'uid'=>$uid, 'refCode'=>$myRefCode]);
    }

    // --- Auth: Login ---
    if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $email = sanitize($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        if (empty($email) || empty($password)) jsonResp(['error'=>'Email and password required'], 400);
        $allUsers = $db->get('users');
        $found = false;
        if ($allUsers) {
            foreach ($allUsers as $uid => $u) {
                if (isset($u['email']) && strtolower($u['email']) === strtolower($email)) {
                    if (password_verify($password, $u['password'])) {
                        $_SESSION['uid'] = $uid;
                        $found = true;
                        jsonResp(['success'=>true, 'uid'=>$uid]);
                    } else {
                        jsonResp(['error'=>'Wrong password'], 401);
                    }
                }
            }
        }
        if (!$found) jsonResp(['error'=>'Email not found'], 404);
    }

    // --- Auth: Logout ---
    if ($action === 'logout') {
        session_destroy();
        jsonResp(['success'=>true]);
    }

    // --- Check Auth ---
    if (!isLoggedIn()) jsonResp(['error'=>'Not authenticated'], 401);
    $uid = currentUser();

    // --- Get Dashboard Data ---
    if ($action === 'dashboard') {
        $user = getUser($db, $uid);
        if (!$user) jsonResp(['error'=>'User not found'], 404);
        $cpm = getCPM($db);
        $usedStorage = getUsedStorage($db, $uid);
        $totalStorageGB = getUserStorageGB($db, $uid);
        $availableStorage = max(0, ($totalStorageGB * 1073741824) - $usedStorage);
        $files = $db->get("files/$uid") ?: [];
        $today = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $currentMonth = date('Y-m');
        $todayEarnings = 0;
        $yesterdayEarnings = 0;
        $currentMonthViews = 0;
        $currentMonthEarnings = 0;
        foreach ($files as $f) {
            $daily = $f['dailyViews'] ?? [];
            $dailyE = $f['dailyEarnings'] ?? [];
            if (isset($daily[$today])) $todayEarnings += $dailyE[$today] ?? 0;
            if (isset($daily[$yesterday])) $yesterdayEarnings += $dailyE[$yesterday] ?? 0;
            foreach ($daily as $d => $v) {
                if (strpos($d, $currentMonth) === 0) {
                    $currentMonthViews += $v;
                    $currentMonthEarnings += ($dailyE[$d] ?? 0);
                }
            }
        }
        // Get views analytics for last 30 days
        $viewsAnalytics = [];
        $earningsAnalytics = [];
        for ($i = 29; $i >= 0; $i--) {
            $d = date('Y-m-d', strtotime("-$i days"));
            $dv = 0; $de = 0;
            foreach ($files as $f) {
                $daily = $f['dailyViews'] ?? [];
                $dailyE = $f['dailyEarnings'] ?? [];
                $dv += $daily[$d] ?? 0;
                $de += $dailyE[$d] ?? 0;
            }
            $viewsAnalytics[] = ['date'=>$d, 'views'=>$dv];
            $earningsAnalytics[] = ['date'=>$d, 'earnings'=>round($de, 4)];
        }
        // Weekly aggregation
        $weeklyViews = []; $weeklyEarnings = [];
        for ($w = 3; $w >= 0; $w--) {
            $wv = 0; $we = 0;
            $wLabel = "Week " . (4-$w);
            for ($d = 0; $d < 7; $d++) {
                $dd = date('Y-m-d', strtotime("-" . ($w*7 + $d) . " days"));
                foreach ($files as $f) {
                    $daily = $f['dailyViews'] ?? [];
                    $dailyE = $f['dailyEarnings'] ?? [];
                    $wv += $daily[$dd] ?? 0;
                    $we += $dailyE[$dd] ?? 0;
                }
            }
            $weeklyViews[] = ['week'=>$wLabel, 'views'=>$wv];
            $weeklyEarnings[] = ['week'=>$wLabel, 'earnings'=>round($we, 4)];
        }
        jsonResp([
            'totalEarnings' => round($user['totalEarnings'] ?? 0, 4),
            'todayEarnings' => round($todayEarnings, 4),
            'yesterdayEarnings' => round($yesterdayEarnings, 4),
            'totalFiles' => count($files),
            'usedSpace' => formatBytes($usedStorage),
            'usedSpaceBytes' => $usedStorage,
            'totalStorageGB' => $totalStorageGB,
            'availableStorage' => formatBytes($availableStorage),
            'currentMonthViews' => $currentMonthViews,
            'currentMonthEarnings' => round($currentMonthEarnings, 4),
            'cpm' => $cpm,
            'viewsDaily' => $viewsAnalytics,
            'viewsWeekly' => $weeklyViews,
            'earningsDaily' => $earningsAnalytics,
            'earningsWeekly' => $weeklyEarnings,
            'ogLinkCPM' => $OG_LINK_CPM,
            'ogVideoCPM' => $OG_VIDEO_CPM,
            'minViews' => $MIN_VIEWS_FOR_EARNING
        ]);
    }

    // --- Upload Link ---
    if ($action === 'upload-link' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $user = getUser($db, $uid);
        if (!$user || empty($user['profileComplete'])) jsonResp(['error'=>'Complete your profile first'], 403);
        $originalUrl = trim($_POST['url'] ?? '');
        $fileName = sanitize($_POST['fileName'] ?? 'Untitled');
        if (empty($originalUrl) || !isValidUrl($originalUrl)) jsonResp(['error'=>'Invalid URL'], 400);
        $linkId = genId(22);
        $imageUrl = null;
        if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
            $imageUrl = uploadToImgBB($_FILES['image'], $IMGBB_API_KEY);
            if (!$imageUrl) jsonResp(['error'=>'Image upload failed'], 500);
        }
        $shareLink = "https://t.me/$BOT_USERNAME/s/$linkId";
        $fileData = [
            'type' => 'link',
            'originalUrl' => $originalUrl,
            'linkId' => $linkId,
            'shareLink' => $shareLink,
            'fileName' => $fileName,
            'imageUrl' => $imageUrl,
            'fileSize' => 0,
            'totalViews' => 0,
            'totalEarnings' => 0,
            'dailyViews' => [],
            'dailyEarnings' => [],
            'isOG' => false,
            'ogOriginalUploader' => '',
            'createdAt' => time()
        ];
        $db->push("files/$uid", $fileData);
        $db->update("users/$uid", ['totalFiles'=>count($db->get("files/$uid") ?: []) + 1]);
        jsonResp(['success'=>true, 'link'=>$shareLink, 'linkId'=>$linkId, 'imageUrl'=>$imageUrl, 'fileName'=>$fileName]);
    }

    // --- Upload Video ---
    if ($action === 'upload-video' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $user = getUser($db, $uid);
        if (!$user || empty($user['profileComplete'])) jsonResp(['error'=>'Complete your profile first'], 403);
        $usedStorage = getUsedStorage($db, $uid);
        $totalStorage = getUserStorageGB($db, $uid) * 1073741824;
        if (!isset($_FILES['video']) || $_FILES['video']['error'] !== 0) jsonResp(['error'=>'No video file selected'], 400);
        $fileSize = $_FILES['video']['size'];
        if ($usedStorage + $fileSize > $totalStorage) jsonResp(['error'=>'Storage full. Upgrade your plan.'], 403);
        $fileName = sanitize($_POST['fileName'] ?? pathinfo($_FILES['video']['name'], PATHINFO_FILENAME));
        // Upload to Uqload
        $uqResult = uploadToUqload($_FILES['video'], $fileName, $UQLOAD_API_KEY);
        if (!$uqResult['success']) jsonResp(['error'=>'Video upload failed: ' . ($uqResult['error'] ?? 'Unknown error')], 500);
        $imageUrl = null;
        if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
            $imageUrl = uploadToImgBB($_FILES['image'], $IMGBB_API_KEY);
        }
        $linkId = genId(22);
        $shareLink = "https://t.me/$BOT_USERNAME/s/$linkId";
        $fileData = [
            'type' => 'video',
            'originalUrl' => $uqResult['url'],
            'uqloadFilecode' => $uqResult['filecode'],
            'linkId' => $linkId,
            'shareLink' => $shareLink,
            'fileName' => $fileName,
            'imageUrl' => $imageUrl,
            'fileSize' => $fileSize,
            'totalViews' => 0,
            'totalEarnings' => 0,
            'dailyViews' => [],
            'dailyEarnings' => [],
            'isOG' => true,
            'ogOriginalUploader' => $uid,
            'createdAt' => time()
        ];
        $db->push("files/$uid", $fileData);
        $newTotal = count($db->get("files/$uid") ?: []);
        $db->update("users/$uid", ['totalFiles'=>$newTotal]);
        jsonResp(['success'=>true, 'link'=>$shareLink, 'linkId'=>$linkId, 'videoUrl'=>$uqResult['url'], 'imageUrl'=>$imageUrl, 'fileName'=>$fileName]);
    }

    // --- Get My Files ---
    if ($action === 'my-files') {
        $files = $db->get("files/$uid") ?: [];
        $cpm = getCPM($db);
        $result = [];
        foreach ($files as $key => $f) {
            $f['_key'] = $key;
            $f['earningsDisplay'] = round($f['totalEarnings'] ?? 0, 4);
            $result[] = $f;
        }
        usort($result, function($a, $b) { return ($b['createdAt'] ?? 0) - ($a['createdAt'] ?? 0); });
        jsonResp(['files'=>$result, 'cpm'=>$cpm]);
    }

    // --- Edit File ---
    if ($action === 'edit-file' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $fileKey = $_POST['fileKey'] ?? '';
        $fileName = sanitize($_POST['fileName'] ?? '');
        if (empty($fileKey)) jsonResp(['error'=>'File key required'], 400);
        $update = [];
        if (!empty($fileName)) $update['fileName'] = $fileName;
        if (isset($_FILES['image']) && $_FILES['image']['error'] === 0) {
            $imgUrl = uploadToImgBB($_FILES['image'], $IMGBB_API_KEY);
            if ($imgUrl) $update['imageUrl'] = $imgUrl;
        }
        if (!empty($update)) {
            $db->update("files/$uid/$fileKey", $update);
        }
        jsonResp(['success'=>true]);
    }

    // --- Update Profile ---
    if ($action === 'update-profile' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $firstName = sanitize($_POST['firstName'] ?? '');
        $lastName = sanitize($_POST['lastName'] ?? '');
        $displayName = sanitize($_POST['displayName'] ?? '');
        $channelUrl = sanitize($_POST['channelUrl'] ?? '');
        $trafficSource = sanitize($_POST['trafficSource'] ?? '');
        $update = [
            'firstName' => $firstName,
            'lastName' => $lastName,
            'displayName' => $displayName,
            'channelUrl' => $channelUrl,
            'trafficSource' => $trafficSource,
            'profileComplete' => true
        ];
        $db->update("users/$uid", $update);
        jsonResp(['success'=>true]);
    }

    // --- Get Profile ---
    if ($action === 'get-profile') {
        $user = getUser($db, $uid);
        if (!$user) jsonResp(['error'=>'User not found'], 404);
        unset($user['password']);
        jsonResp($user);
    }

    // --- Withdrawal ---
    if ($action === 'withdrawal' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $user = getUser($db, $uid);
        $amount = floatval($_POST['amount'] ?? 0);
        $wallet = sanitize($_POST['wallet'] ?? '');
        $method = sanitize($_POST['method'] ?? 'usdt');
        if ($amount < 5) jsonResp(['error'=>'Minimum withdrawal is $5'], 400);
        if ($amount > ($user['totalEarnings'] ?? 0)) jsonResp(['error'=>'Insufficient balance'], 400);
        if (empty($wallet)) jsonResp(['error'=>'Wallet address required'], 400);
        $wd = [
            'uid' => $uid,
            'amount' => $amount,
            'method' => $method,
            'wallet' => $wallet,
            'status' => 'pending',
            'createdAt' => time()
        ];
        $db->push('withdrawals', $wd);
        $db->update("users/$uid", ['totalEarnings'=>round(($user['totalEarnings'] - $amount), 4)]);
        jsonResp(['success'=>true, 'message'=>'Withdrawal request submitted']);
    }

    // --- Get Withdrawals ---
    if ($action === 'withdrawals') {
        $allWd = $db->get('withdrawals') ?: [];
        $myWd = [];
        foreach ($allWd as $k => $w) {
            if (isset($w['uid']) && $w['uid'] === $uid) { $w['_key'] = $k; $myWd[] = $w; }
        }
        usort($myWd, function($a, $b) { return ($b['createdAt'] ?? 0) - ($a['createdAt'] ?? 0); });
        jsonResp(['withdrawals'=>$myWd]);
    }

    // --- Referral Info ---
    if ($action === 'referral') {
        $user = getUser($db, $uid);
        $myCode = $user['refCode'] ?? '';
        $allUsers = $db->get('users') ?: [];
        $referred = [];
        foreach ($allUsers as $ruid => $ru) {
            if (isset($ru['referredBy']) && $ru['referredBy'] === $uid) {
                $referred[] = ['uid'=>$ruid, 'displayName'=>$ru['displayName'] ?? 'Unknown', 'plan'=>$ru['plan'] ?? 'free', 'joinedAt'=>$ru['createdAt'] ?? 0];
            }
        }
        jsonResp(['refCode'=>$myCode, 'refLink'=>"https://t.me/$BOT_USERNAME?start=$myCode", 'referredUsers'=>$referred, 'totalReferrals'=>count($referred), 'bonusGB'=>$user['referralBonusGB'] ?? 0]);
    }

    // --- Apply Referral Code ---
    if ($action === 'apply-referral' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $user = getUser($db, $uid);
        if (!empty($user['referredBy'])) jsonResp(['error'=>'Already used a referral code'], 400);
        $code = strtoupper(trim($_POST['refCode'] ?? ''));
        if (empty($code)) jsonResp(['error'=>'Referral code required'], 400);
        if ($code === $user['refCode']) jsonResp(['error'=>'Self-referral not allowed'], 400);
        $allUsers = $db->get('users') ?: [];
        $found = false;
        foreach ($allUsers as $ruid => $ru) {
            if (isset($ru['refCode']) && strtoupper($ru['refCode']) === $code) {
                $found = true;
                $db->update("users/$uid", ['referredBy'=>$ruid, 'referralBonusGB'=>$REFERRAL_NEW_USER_BONUS]);
                break;
            }
        }
        if (!$found) jsonResp(['error'=>'Invalid referral code'], 400);
        jsonResp(['success'=>true, 'bonusGB'=>$REFERRAL_NEW_USER_BONUS]);
    }

    // --- Plans ---
    if ($action === 'plans') {
        jsonResp(['plans'=>$PLANS, 'currentPlan'=>$getUser['plan'] ?? 'free']);
    }

    // --- Purchase Plan ---
    if ($action === 'purchase-plan' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $planKey = $_POST['plan'] ?? '';
        if (!isset($PLANS[$planKey])) jsonResp(['error'=>'Invalid plan'], 400);
        $plan = $PLANS[$planKey];
        $user = getUser($db, $uid);
        // In production, integrate real payment here
        // For now, we record the purchase
        $expiresAt = 0;
        if ($planKey !== 'free') {
            $daysMap = ['basic'=>30, 'pro'=>90, 'premium'=>180, 'ultra'=>365];
            $expiresAt = time() + ($daysMap[$planKey] * 86400);
        }
        $db->update("users/$uid", [
            'plan' => $planKey,
            'storageGB' => $plan['total'],
            'planExpiresAt' => $expiresAt
        ]);
        // Reward referrer
        if (!empty($user['referredBy']) && $planKey !== 'free') {
            $rewardGB = $REFERRAL_REWARDS[$planKey] ?? 0;
            if ($rewardGB > 0) {
                $referrer = getUser($db, $user['referredBy']);
                $newBonus = ($referrer['referralBonusGB'] ?? 0) + $rewardGB;
                $db->update("users/" . $user['referredBy'], ['referralBonusGB'=>$newBonus]);
            }
        }
        jsonResp(['success'=>true, 'plan'=>$planKey, 'storageGB'=>$plan['total']]);
    }

    // --- Support ---
    if ($action === 'support' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $subject = sanitize($_POST['subject'] ?? '');
        $message = sanitize($_POST['message'] ?? '');
        if (empty($subject) || empty($message)) jsonResp(['error'=>'Subject and message required'], 400);
        $ticket = [
            'uid' => $uid,
            'subject' => $subject,
            'message' => $message,
            'status' => 'open',
            'createdAt' => time()
        ];
        $db->push('support', $ticket);
        jsonResp(['success'=>true, 'message'=>'Support ticket created']);
    }

    // --- Get Support Tickets ---
    if ($action === 'support-tickets') {
        $all = $db->get('support') ?: [];
        $mine = [];
        foreach ($all as $k => $t) {
            if (isset($t['uid']) && $t['uid'] === $uid) { $t['_key'] = $k; $mine[] = $t; }
        }
        usort($mine, function($a, $b) { return ($b['createdAt'] ?? 0) - ($a['createdAt'] ?? 0); });
        jsonResp(['tickets'=>$mine]);
    }

    // --- CPM Settings (Admin - simple key check) ---
    if ($action === 'set-cpm' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $adminKey = $_POST['adminKey'] ?? '';
        if ($adminKey !== 'tera_admin_2024') jsonResp(['error'=>'Unauthorized'], 403);
        $linkCPM = floatval($_POST['linkCPM'] ?? 0);
        $videoCPM = floatval($_POST['videoCPM'] ?? 0);
        $db->update('settings/cpm', ['link'=>$linkCPM, 'video'=>$videoCPM]);
        jsonResp(['success'=>true]);
    }

    // --- Track View (public endpoint for share links) ---
    if ($action === 'track-view' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $linkId = trim($_POST['linkId'] ?? '');
        if (empty($linkId)) jsonResp(['error'=>'Link ID required'], 400);
        // Find file by linkId across all users
        $allUsers = $db->get('users') ?: [];
        $foundFile = null; $foundUid = null; $foundKey = null;
        foreach ($allUsers as $fuid => $fu) {
            $files = $db->get("files/$fuid") ?: [];
            foreach ($files as $fk => $f) {
                if (isset($f['linkId']) && $f['linkId'] === $linkId) {
                    $foundFile = $f; $foundUid = $fuid; $foundKey = $fk;
                    break 2;
                }
            }
        }
        if (!$foundFile) jsonResp(['error'=>'Link not found'], 404);
        $today = date('Y-m-d');
        $dailyViews = $foundFile['dailyViews'] ?? [];
        $dailyEarnings = $foundFile['dailyEarnings'] ?? [];
        $newViews = ($dailyViews[$today] ?? 0) + 1;
        $dailyViews[$today] = $newViews;
        $totalViews = ($foundFile['totalViews'] ?? 0) + 1;
        // Calculate earnings
        $cpm = getCPM($db);
        $isVideo = ($foundFile['type'] === 'video');
        $isOG = ($foundFile['isOG'] ?? false);
        $cpmRate = $isVideo ? $cpm['video'] : $cpm['link'];
        $earned = calculateEarnings($totalViews, $cpmRate, $MIN_VIEWS_FOR_EARNING);
        $dailyEarnings[$today] = $earned;
        $db->update("files/$foundUid/$foundKey", [
            'totalViews' => $totalViews,
            'totalEarnings' => $earned,
            'dailyViews' => $dailyViews,
            'dailyEarnings' => $dailyEarnings
        ]);
        // Update user total earnings
        $owner = getUser($db, $foundUid);
        $db->update("users/$foundUid", ['totalEarnings'=>$earned]);
        // OG commission: if this is an OG link and viewer is not the original uploader
        $ogUploader = $foundFile['ogOriginalUploader'] ?? '';
        if ($isOG && !empty($ogUploader) && $ogUploader !== $foundUid) {
            $commission = round(($earned * $OG_COMMISSION_PERCENT) / 100, 6);
            if ($commission > 0) {
                $ogUser = getUser($db, $ogUploader);
                $ogTotal = ($ogUser['totalEarnings'] ?? 0) + $commission;
                $db->update("users/$ogUploader", ['totalEarnings'=>round($ogTotal, 4)]);
            }
        }
        jsonResp(['success'=>true, 'views'=>$totalViews, 'earnings'=>round($earned, 4)]);
    }

    // --- Get Link Info (public) ---
    if ($action === 'link-info') {
        $linkId = trim($_GET['linkId'] ?? '');
        if (empty($linkId)) jsonResp(['error'=>'Link ID required'], 400);
        $allUsers = $db->get('users') ?: [];
        foreach ($allUsers as $fuid => $fu) {
            $files = $db->get("files/$fuid") ?: [];
            foreach ($files as $fk => $f) {
                if (isset($f['linkId']) && $f['linkId'] === $linkId) {
                    jsonResp(['fileName'=>$f['fileName'] ?? 'Untitled', 'imageUrl'=>$f['imageUrl'] ?? '', 'type'=>$f['type'] ?? 'link']);
                }
            }
        }
        jsonResp(['error'=>'Not found'], 404);
    }

    jsonResp(['error'=>'Unknown action'], 404);
    exit;
}

// ===== PAGE ROUTING =====
 $page = $_GET['page'] ?? '';
if ($page === 'view') {
    // Public view page for shared links
    $linkId = $_GET['id'] ?? '';
    include 'view_page.php';
    exit;
}

// ===== HTML OUTPUT =====
 $uid = currentUser();
 $user = $uid ? getUser($db, $uid) : null;
 $currentPage = $_GET['p'] ?? 'dashboard';
if (!isLoggedIn() || !$user) $currentPage = 'auth';

 $firebaseConfigJSON = json_encode($FIREBASE_CONFIG);
 $plansJSON = json_encode($PLANS);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>TeraShare — Earn From Your Files</title>
<script src="https://cdn.tailwindcss.com"></script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300;400;500;600;700&family=DM+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<style>
:root {
    --bg: #06090f;
    --bg2: #0c1220;
    --card: #111a2e;
    --card2: #162036;
    --border: #1e2d4a;
    --fg: #e8ecf4;
    --muted: #6b7a94;
    --accent: #00e68a;
    --accent2: #00c9ff;
    --danger: #ff4757;
    --warn: #ffa502;
    --gold: #ffd700;
}
* { margin:0; padding:0; box-sizing:border-box; }
body { font-family:'DM Sans',sans-serif; background:var(--bg); color:var(--fg); min-height:100vh; overflow-x:hidden; }
h1,h2,h3,h4,h5 { font-family:'Space Grotesk',sans-serif; }
::-webkit-scrollbar { width:6px; }
::-webkit-scrollbar-track { background:var(--bg2); }
::-webkit-scrollbar-thumb { background:var(--border); border-radius:3px; }
::-webkit-scrollbar-thumb:hover { background:var(--muted); }

/* Background atmosphere */
.bg-glow {
    position:fixed; top:0; left:0; width:100%; height:100%; pointer-events:none; z-index:0;
}
.bg-glow::before {
    content:''; position:absolute; top:-20%; left:-10%; width:50%; height:50%;
    background:radial-gradient(circle, rgba(0,230,138,0.06) 0%, transparent 70%);
    animation: floatGlow 20s ease-in-out infinite;
}
.bg-glow::after {
    content:''; position:absolute; bottom:-20%; right:-10%; width:60%; height:60%;
    background:radial-gradient(circle, rgba(0,201,255,0.04) 0%, transparent 70%);
    animation: floatGlow 25s ease-in-out infinite reverse;
}
@keyframes floatGlow {
    0%,100% { transform:translate(0,0) scale(1); }
    33% { transform:translate(5%,8%) scale(1.1); }
    66% { transform:translate(-3%,-5%) scale(0.95); }
}

/* Sidebar */
.sidebar {
    position:fixed; left:0; top:0; bottom:0; width:260px; background:var(--bg2);
    border-right:1px solid var(--border); z-index:50; transition:transform 0.3s ease;
    display:flex; flex-direction:column;
}
.sidebar-overlay {
    display:none; position:fixed; inset:0; background:rgba(0,0,0,0.6); z-index:40;
}
.sidebar .logo { padding:24px 20px; border-bottom:1px solid var(--border); }
.sidebar .logo h1 { font-size:1.4rem; font-weight:700; background:linear-gradient(135deg, var(--accent), var(--accent2)); -webkit-background-clip:text; -webkit-text-fill-color:transparent; }
.sidebar .logo p { font-size:0.7rem; color:var(--muted); margin-top:2px; letter-spacing:1px; text-transform:uppercase; }
.sidebar nav { flex:1; padding:12px 10px; overflow-y:auto; }
.sidebar nav a {
    display:flex; align-items:center; gap:12px; padding:11px 14px; border-radius:10px;
    color:var(--muted); text-decoration:none; font-size:0.88rem; font-weight:500;
    transition:all 0.2s ease; margin-bottom:2px; position:relative;
}
.sidebar nav a:hover { color:var(--fg); background:rgba(255,255,255,0.04); }
.sidebar nav a.active { color:var(--accent); background:rgba(0,230,138,0.08); }
.sidebar nav a.active::before { content:''; position:absolute; left:0; top:50%; transform:translateY(-50%); width:3px; height:20px; background:var(--accent); border-radius:0 3px 3px 0; }
.sidebar nav a i { width:20px; text-align:center; font-size:1rem; }
.sidebar .user-card {
    padding:16px; border-top:1px solid var(--border);
    display:flex; align-items:center; gap:10px;
}
.sidebar .user-card .avatar {
    width:36px; height:36px; border-radius:50%; background:linear-gradient(135deg, var(--accent), var(--accent2));
    display:flex; align-items:center; justify-content:center; font-weight:700; font-size:0.85rem; color:var(--bg);
}
.sidebar .user-card .info { flex:1; min-width:0; }
.sidebar .user-card .info .name { font-size:0.82rem; font-weight:600; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.sidebar .user-card .info .plan { font-size:0.68rem; color:var(--muted); }

/* Main content */
.main { margin-left:260px; min-height:100vh; position:relative; z-index:1; }
.topbar {
    position:sticky; top:0; z-index:30; padding:16px 28px;
    background:rgba(6,9,15,0.8); backdrop-filter:blur(20px); border-bottom:1px solid var(--border);
    display:flex; align-items:center; justify-content:space-between;
}
.topbar .hamburger { display:none; background:none; border:none; color:var(--fg); font-size:1.3rem; cursor:pointer; }
.topbar h2 { font-size:1.15rem; font-weight:600; }
.content { padding:24px 28px; }

/* Cards */
.stat-card {
    background:var(--card); border:1px solid var(--border); border-radius:14px; padding:20px;
    transition:all 0.3s ease; position:relative; overflow:hidden;
}
.stat-card:hover { border-color:rgba(0,230,138,0.3); transform:translateY(-2px); }
.stat-card .icon {
    width:42px; height:42px; border-radius:10px; display:flex; align-items:center; justify-content:center;
    font-size:1.1rem; margin-bottom:12px;
}
.stat-card .label { font-size:0.75rem; color:var(--muted); margin-bottom:4px; text-transform:uppercase; letter-spacing:0.5px; }
.stat-card .value { font-family:'Space Grotesk',sans-serif; font-size:1.5rem; font-weight:700; }

/* Chart containers */
.chart-box {
    background:var(--card); border:1px solid var(--border); border-radius:14px; padding:20px;
}
.chart-box h3 { font-size:0.95rem; font-weight:600; margin-bottom:16px; }
.chart-tabs { display:flex; gap:4px; margin-bottom:16px; }
.chart-tabs button {
    padding:6px 16px; border-radius:8px; border:1px solid var(--border); background:transparent;
    color:var(--muted); font-size:0.78rem; cursor:pointer; transition:all 0.2s;
}
.chart-tabs button.active { background:var(--accent); color:var(--bg); border-color:var(--accent); font-weight:600; }
.chart-tabs button:hover:not(.active) { border-color:var(--muted); color:var(--fg); }

/* Table */
.data-table { width:100%; border-collapse:separate; border-spacing:0; }
.data-table th {
    text-align:left; padding:12px 16px; font-size:0.72rem; color:var(--muted); text-transform:uppercase;
    letter-spacing:0.5px; border-bottom:1px solid var(--border); font-weight:600;
}
.data-table td {
    padding:12px 16px; border-bottom:1px solid rgba(30,45,74,0.5); font-size:0.85rem; vertical-align:middle;
}
.data-table tr:hover td { background:rgba(255,255,255,0.02); }
.data-table .thumb { width:48px; height:36px; border-radius:6px; object-fit:cover; background:var(--card2); }
.data-table .link-cell { max-width:200px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.data-table .link-cell a { color:var(--accent2); text-decoration:none; font-size:0.78rem; }
.data-table .link-cell a:hover { text-decoration:underline; }
.badge {
    display:inline-block; padding:3px 10px; border-radius:20px; font-size:0.7rem; font-weight:600;
}
.badge-link { background:rgba(0,201,255,0.12); color:var(--accent2); }
.badge-video { background:rgba(0,230,138,0.12); color:var(--accent); }
.badge-og { background:rgba(255,215,0,0.12); color:var(--gold); }
.badge-pending { background:rgba(255,165,2,0.12); color:var(--warn); }
.badge-approved { background:rgba(0,230,138,0.12); color:var(--accent); }
.badge-rejected { background:rgba(255,71,87,0.12); color:var(--danger); }

/* Buttons */
.btn {
    display:inline-flex; align-items:center; gap:8px; padding:10px 20px; border-radius:10px;
    font-size:0.85rem; font-weight:600; border:none; cursor:pointer; transition:all 0.2s;
    text-decoration:none; font-family:'DM Sans',sans-serif;
}
.btn-primary { background:var(--accent); color:var(--bg); }
.btn-primary:hover { background:#00ff99; transform:translateY(-1px); box-shadow:0 4px 20px rgba(0,230,138,0.3); }
.btn-secondary { background:var(--card2); color:var(--fg); border:1px solid var(--border); }
.btn-secondary:hover { border-color:var(--muted); }
.btn-danger { background:rgba(255,71,87,0.15); color:var(--danger); }
.btn-danger:hover { background:rgba(255,71,87,0.25); }
.btn-sm { padding:7px 14px; font-size:0.78rem; border-radius:8px; }
.btn-icon { padding:8px 10px; }

/* Form elements */
.form-group { margin-bottom:18px; }
.form-group label { display:block; font-size:0.8rem; color:var(--muted); margin-bottom:6px; font-weight:500; }
.form-input {
    width:100%; padding:11px 14px; border-radius:10px; border:1px solid var(--border);
    background:var(--bg2); color:var(--fg); font-size:0.88rem; font-family:'DM Sans',sans-serif;
    transition:border-color 0.2s; outline:none;
}
.form-input:focus { border-color:var(--accent); }
.form-input::placeholder { color:var(--muted); opacity:0.6; }
select.form-input { cursor:pointer; appearance:none; background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' fill='%236b7a94' viewBox='0 0 16 16'%3E%3Cpath d='M8 11L3 6h10z'/%3E%3C/svg%3E"); background-repeat:no-repeat; background-position:right 14px center; }
textarea.form-input { resize:vertical; min-height:100px; }
.file-drop {
    border:2px dashed var(--border); border-radius:14px; padding:40px 20px; text-align:center;
    cursor:pointer; transition:all 0.3s; background:var(--bg2);
}
.file-drop:hover, .file-drop.dragover { border-color:var(--accent); background:rgba(0,230,138,0.03); }
.file-drop i { font-size:2rem; color:var(--muted); margin-bottom:12px; }
.file-drop p { color:var(--muted); font-size:0.85rem; }
.file-drop .hint { font-size:0.72rem; margin-top:6px; color:var(--border); }

/* Upload progress */
.upload-progress { display:none; margin-top:16px; }
.upload-progress.active { display:block; }
.upload-progress .bar-bg { height:8px; background:var(--bg2); border-radius:4px; overflow:hidden; }
.upload-progress .bar-fill { height:100%; background:linear-gradient(90deg, var(--accent), var(--accent2)); border-radius:4px; transition:width 0.3s; width:0%; }
.upload-progress .info { display:flex; justify-content:space-between; margin-top:8px; font-size:0.75rem; color:var(--muted); }

/* Plan cards */
.plan-card {
    background:var(--card); border:1px solid var(--border); border-radius:16px; padding:28px;
    transition:all 0.3s; position:relative; overflow:hidden;
}
.plan-card:hover { transform:translateY(-3px); }
.plan-card.current { border-color:var(--accent); }
.plan-card.current::before {
    content:'CURRENT'; position:absolute; top:16px; right:-30px; background:var(--accent);
    color:var(--bg); font-size:0.65rem; font-weight:700; padding:4px 40px; transform:rotate(45deg);
}
.plan-card .plan-label { font-size:1.1rem; font-weight:700; margin-bottom:16px; }
.plan-card .plan-price { font-family:'Space Grotesk',sans-serif; font-size:2rem; font-weight:700; margin-bottom:4px; }
.plan-card .plan-price span { font-size:0.85rem; font-weight:400; color:var(--muted); }
.plan-card .plan-feature { display:flex; align-items:center; gap:8px; padding:6px 0; font-size:0.85rem; color:var(--muted); }
.plan-card .plan-feature i { color:var(--accent); font-size:0.75rem; }

/* Auth page */
.auth-container {
    min-height:100vh; display:flex; align-items:center; justify-content:center; padding:20px;
    position:relative; z-index:1;
}
.auth-box {
    width:100%; max-width:420px; background:var(--card); border:1px solid var(--border);
    border-radius:20px; padding:36px; position:relative;
}
.auth-box .auth-logo { text-align:center; margin-bottom:28px; }
.auth-box .auth-logo h1 { font-size:1.6rem; font-weight:700; background:linear-gradient(135deg, var(--accent), var(--accent2)); -webkit-background-clip:text; -webkit-text-fill-color:transparent; }
.auth-box .auth-logo p { font-size:0.78rem; color:var(--muted); margin-top:4px; }
.auth-tabs { display:flex; gap:0; margin-bottom:24px; background:var(--bg2); border-radius:10px; padding:3px; }
.auth-tabs button {
    flex:1; padding:10px; border:none; background:transparent; color:var(--muted); font-size:0.85rem;
    font-weight:600; border-radius:8px; cursor:pointer; transition:all 0.2s; font-family:'DM Sans',sans-serif;
}
.auth-tabs button.active { background:var(--accent); color:var(--bg); }

/* Toast notification */
.toast-container { position:fixed; top:20px; right:20px; z-index:9999; display:flex; flex-direction:column; gap:8px; }
.toast {
    padding:14px 20px; border-radius:12px; font-size:0.85rem; font-weight:500;
    animation: slideIn 0.3s ease; min-width:280px; display:flex; align-items:center; gap:10px;
    backdrop-filter:blur(20px); border:1px solid var(--border);
}
.toast-success { background:rgba(0,230,138,0.15); color:var(--accent); border-color:rgba(0,230,138,0.3); }
.toast-error { background:rgba(255,71,87,0.15); color:var(--danger); border-color:rgba(255,71,87,0.3); }
.toast-info { background:rgba(0,201,255,0.15); color:var(--accent2); border-color:rgba(0,201,255,0.3); }
@keyframes slideIn { from { transform:translateX(100%); opacity:0; } to { transform:translateX(0); opacity:1; } }

/* Modal */
.modal-overlay {
    display:none; position:fixed; inset:0; background:rgba(0,0,0,0.7); z-index:100;
    align-items:center; justify-content:center; padding:20px; backdrop-filter:blur(4px);
}
.modal-overlay.active { display:flex; }
.modal {
    background:var(--card); border:1px solid var(--border); border-radius:18px; padding:28px;
    width:100%; max-width:480px; max-height:90vh; overflow-y:auto; animation:modalIn 0.3s ease;
}
@keyframes modalIn { from { transform:scale(0.9); opacity:0; } to { transform:scale(1); opacity:1; } }
.modal h3 { font-size:1.1rem; font-weight:700; margin-bottom:20px; }

/* Storage bar */
.storage-bar { height:10px; background:var(--bg2); border-radius:5px; overflow:hidden; margin-top:8px; }
.storage-bar .fill { height:100%; border-radius:5px; transition:width 0.5s ease; }
.storage-bar .fill.green { background:linear-gradient(90deg, #00e68a, #00c9ff); }
.storage-bar .fill.yellow { background:linear-gradient(90deg, #ffa502, #ffd700); }
.storage-bar .fill.red { background:linear-gradient(90deg, #ff4757, #ff6b81); }

/* Copy button */
.copy-btn {
    background:var(--card2); border:1px solid var(--border); color:var(--accent2); padding:6px 12px;
    border-radius:8px; font-size:0.75rem; cursor:pointer; transition:all 0.2s;
}
.copy-btn:hover { background:rgba(0,201,255,0.1); }

/* Responsive */
@media (max-width:768px) {
    .sidebar { transform:translateX(-100%); }
    .sidebar.open { transform:translateX(0); }
    .sidebar-overlay.active { display:block; }
    .main { margin-left:0; }
    .topbar .hamburger { display:block; }
    .content { padding:16px; }
    .topbar { padding:14px 16px; }
}

/* Page transitions */
.page-section { animation: fadeUp 0.4s ease; }
@keyframes fadeUp { from { opacity:0; transform:translateY(12px); } to { opacity:1; transform:translateY(0); } }

/* Loading spinner */
.spinner { width:20px; height:20px; border:2px solid var(--border); border-top-color:var(--accent); border-radius:50%; animation:spin 0.6s linear infinite; display:inline-block; }
@keyframes spin { to { transform:rotate(360deg); } }

/* Referral card */
.ref-link-box {
    background:var(--bg2); border:1px solid var(--border); border-radius:10px; padding:12px 16px;
    display:flex; align-items:center; gap:12px;
}
.ref-link-box code { flex:1; font-size:0.8rem; color:var(--accent2); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }

/* Empty state */
.empty-state { text-align:center; padding:60px 20px; color:var(--muted); }
.empty-state i { font-size:3rem; margin-bottom:16px; opacity:0.3; }
.empty-state p { font-size:0.9rem; }

/* Profile incomplete banner */
.profile-banner {
    background:linear-gradient(135deg, rgba(255,165,2,0.12), rgba(255,215,0,0.08));
    border:1px solid rgba(255,165,2,0.3); border-radius:12px; padding:16px 20px;
    display:flex; align-items:center; gap:14px; margin-bottom:20px;
}
.profile-banner i { font-size:1.3rem; color:var(--warn); }
.profile-banner .text { flex:1; }
.profile-banner .text h4 { font-size:0.9rem; color:var(--warn); font-weight:600; }
.profile-banner .text p { font-size:0.78rem; color:var(--muted); margin-top:2px; }

/* CPM display */
.cpm-display {
    display:flex; gap:12px; flex-wrap:wrap;
}
.cpm-chip {
    background:var(--bg2); border:1px solid var(--border); border-radius:10px; padding:10px 16px;
    display:flex; align-items:center; gap:8px;
}
.cpm-chip .rate { font-family:'Space Grotesk',sans-serif; font-size:1.1rem; font-weight:700; color:var(--accent); }
.cpm-chip .desc { font-size:0.72rem; color:var(--muted); }
</style>
</head>
<body>
<div class="bg-glow"></div>
<div class="toast-container" id="toastContainer"></div>

<?php if ($currentPage === 'auth'): ?>
<!-- ===== AUTH PAGE ===== -->
<div class="auth-container">
    <div class="auth-box">
        <div class="auth-logo">
            <h1><i class="fa-solid fa-bolt"></i> TeraShare</h1>
            <p>Upload. Share. Earn.</p>
        </div>
        <div class="auth-tabs">
            <button class="active" onclick="switchAuthTab('login')">Login</button>
            <button onclick="switchAuthTab('register')">Register</button>
        </div>
        <!-- Login Form -->
        <form id="loginForm" onsubmit="handleLogin(event)">
            <div class="form-group">
                <label>Email Address</label>
                <input type="email" class="form-input" id="loginEmail" placeholder="you@example.com" required>
            </div>
            <div class="form-group">
                <label>Password</label>
                <input type="password" class="form-input" id="loginPassword" placeholder="Enter your password" required>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;" id="loginBtn">
                <i class="fa-solid fa-arrow-right-to-bracket"></i> Sign In
            </button>
        </form>
        <!-- Register Form -->
        <form id="registerForm" style="display:none;" onsubmit="handleRegister(event)">
            <div class="form-group">
                <label>Email Address</label>
                <input type="email" class="form-input" id="regEmail" placeholder="you@example.com" required>
            </div>
            <div class="form-group">
                <label>Password</label>
                <input type="password" class="form-input" id="regPassword" placeholder="Min 6 characters" required minlength="6">
            </div>
            <div class="form-group">
                <label>Referral Code (Optional)</label>
                <input type="text" class="form-input" id="regRefCode" placeholder="Enter referral code" style="text-transform:uppercase;">
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;" id="regBtn">
                <i class="fa-solid fa-user-plus"></i> Create Account
            </button>
        </form>
    </div>
</div>

<?php else: ?>
<!-- ===== MAIN APP LAYOUT ===== -->
<div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar()"></div>
<aside class="sidebar" id="sidebar">
    <div class="logo">
        <h1><i class="fa-solid fa-bolt"></i> TeraShare</h1>
        <p>File Earnings Platform</p>
    </div>
    <nav>
        <a href="?p=dashboard" class="<?= $currentPage==='dashboard'?'active':'' ?>"><i class="fa-solid fa-chart-pie"></i> Dashboard</a>
        <a href="?p=upload-link" class="<?= $currentPage==='upload-link'?'active':'' ?>"><i class="fa-solid fa-link"></i> Upload Link</a>
        <a href="?p=upload-video" class="<?= $currentPage==='upload-video'?'active':'' ?>"><i class="fa-solid fa-video"></i> Upload Video</a>
        <a href="?p=my-files" class="<?= $currentPage==='my-files'?'active':'' ?>"><i class="fa-solid fa-folder-open"></i> My Files</a>
        <a href="?p=withdrawal" class="<?= $currentPage==='withdrawal'?'active':'' ?>"><i class="fa-solid fa-wallet"></i> Withdrawal</a>
        <a href="?p=referral" class="<?= $currentPage==='referral'?'active':'' ?>"><i class="fa-solid fa-user-group"></i> Referral</a>
        <a href="?p=plans" class="<?= $currentPage==='plans'?'active':'' ?>"><i class="fa-solid fa-crown"></i> Upgrade</a>
        <a href="?p=support" class="<?= $currentPage==='support'?'active':'' ?>"><i class="fa-solid fa-headset"></i> Support</a>
        <a href="?p=settings" class="<?= $currentPage==='settings'?'active':'' ?>"><i class="fa-solid fa-gear"></i> Settings</a>
        <a href="?api=logout" onclick="return confirm('Logout?')" style="margin-top:auto;"><i class="fa-solid fa-right-from-bracket"></i> Logout</a>
    </nav>
    <div class="user-card">
        <div class="avatar"><?= strtoupper(substr($user['displayName'] ?? 'U', 0, 1)) ?></div>
        <div class="info">
            <div class="name"><?= sanitize($user['displayName'] ?? 'User') ?></div>
            <div class="plan"><?= strtoupper($user['plan'] ?? 'free') ?> Plan</div>
        </div>
    </div>
</aside>

<div class="main">
    <header class="topbar">
        <button class="hamburger" onclick="toggleSidebar()"><i class="fa-solid fa-bars"></i></button>
        <h2 id="pageTitle">
            <?php
            $titles = [
                'dashboard'=>'Dashboard',
                'upload-link'=>'Upload Link',
                'upload-video'=>'Upload Video',
                'my-files'=>'My Files',
                'withdrawal'=>'Withdrawal',
                'referral'=>'Referral Program',
                'plans'=>'Upgrade Plan',
                'support'=>'Support',
                'settings'=>'Settings',
                'cpm'=>'CPM Settings'
            ];
            echo $titles[$currentPage] ?? 'Dashboard';
            ?>
        </h2>
        <div style="display:flex;align-items:center;gap:12px;">
            <span style="font-size:0.78rem;color:var(--muted);"><?= date('M d, Y') ?></span>
        </div>
    </header>

    <div class="content">
    <?php

    // ===== DASHBOARD PAGE =====
    if ($currentPage === 'dashboard'):
    ?>
    <div class="page-section" id="dashboardPage">
        <?php if (empty($user['profileComplete'])): ?>
        <div class="profile-banner">
            <i class="fa-solid fa-exclamation-triangle"></i>
            <div class="text">
                <h4>Complete Your Profile</h4>
                <p>You need to complete your profile before uploading files and earning.</p>
            </div>
            <a href="?p=settings" class="btn btn-sm btn-secondary">Complete Now</a>
        </div>
        <?php endif; ?>

        <!-- Stats Grid -->
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;margin-bottom:24px;" id="statsGrid">
            <div class="stat-card">
                <div class="icon" style="background:rgba(0,230,138,0.12);color:var(--accent);"><i class="fa-solid fa-dollar-sign"></i></div>
                <div class="label">Total Earnings</div>
                <div class="value" id="statTotalEarnings"><span class="spinner"></span></div>
            </div>
            <div class="stat-card">
                <div class="icon" style="background:rgba(0,201,255,0.12);color:var(--accent2);"><i class="fa-solid fa-calendar-day"></i></div>
                <div class="label">Today Earnings</div>
                <div class="value" id="statTodayEarnings"><span class="spinner"></span></div>
            </div>
            <div class="stat-card">
                <div class="icon" style="background:rgba(255,215,0,0.12);color:var(--gold);"><i class="fa-solid fa-calendar-minus"></i></div>
                <div class="label">Yesterday Earnings</div>
                <div class="value" id="statYesterdayEarnings"><span class="spinner"></span></div>
            </div>
            <div class="stat-card">
                <div class="icon" style="background:rgba(255,71,87,0.12);color:var(--danger);"><i class="fa-solid fa-file"></i></div>
                <div class="label">Total Files</div>
                <div class="value" id="statTotalFiles"><span class="spinner"></span></div>
            </div>
            <div class="stat-card">
                <div class="icon" style="background:rgba(138,43,226,0.12);color:#a855f7;"><i class="fa-solid fa-hard-drive"></i></div>
                <div class="label">Used Space</div>
                <div class="value" id="statUsedSpace" style="font-size:1.2rem;"><span class="spinner"></span></div>
                <div style="margin-top:8px;font-size:0.72rem;color:var(--muted);">
                    <span id="statAvailSpace"></span> available
                </div>
                <div class="storage-bar"><div class="fill green" id="storageBarFill" style="width:0%"></div></div>
            </div>
            <div class="stat-card">
                <div class="icon" style="background:rgba(0,230,138,0.12);color:var(--accent);"><i class="fa-solid fa-eye"></i></div>
                <div class="label">Current Month Views</div>
                <div class="value" id="statMonthViews"><span class="spinner"></span></div>
            </div>
            <div class="stat-card">
                <div class="icon" style="background:rgba(0,201,255,0.12);color:var(--accent2);"><i class="fa-solid fa-coins"></i></div>
                <div class="label">Current Month Earnings</div>
                <div class="value" id="statMonthEarnings"><span class="spinner"></span></div>
            </div>
        </div>

        <!-- CPM Info -->
        <div class="cpm-display" style="margin-bottom:24px;" id="cpmDisplay">
            <div class="cpm-chip"><div><div class="desc">Link CPM (per 1K views)</div><div class="rate" id="cpmLinkRate"><span class="spinner"></span></div></div></div>
            <div class="cpm-chip"><div><div class="desc">Video CPM (per 1K views)</div><div class="rate" id="cpmVideoRate"><span class="spinner"></span></div></div></div>
            <div class="cpm-chip"><div><div class="desc">OG Link CPM</div><div class="rate">$<?= $OG_LINK_CPM ?></div></div></div>
            <div class="cpm-chip"><div><div class="desc">OG Video CPM</div><div class="rate">$<?= $OG_VIDEO_CPM ?></div></div></div>
            <div class="cpm-chip"><div><div class="desc">Min Views for Earning</div><div class="rate"><?= $MIN_VIEWS_FOR_EARNING ?></div></div></div>
        </div>

        <!-- Charts -->
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;" id="chartsGrid">
            <div class="chart-box">
                <h3><i class="fa-solid fa-eye" style="color:var(--accent2);margin-right:8px;"></i>Views Analytics</h3>
                <div class="chart-tabs">
                    <button class="active" onclick="switchViewChart('daily',this)">Daily</button>
                    <button onclick="switchViewChart('weekly',this)">Weekly</button>
                </div>
                <canvas id="viewsChart" height="200"></canvas>
            </div>
            <div class="chart-box">
                <h3><i class="fa-solid fa-dollar-sign" style="color:var(--accent);margin-right:8px;"></i>Earnings Analytics</h3>
                <div class="chart-tabs">
                    <button class="active" onclick="switchEarningsChart('daily',this)">Daily</button>
                    <button onclick="switchEarningsChart('weekly',this)">Weekly</button>
                </div>
                <canvas id="earningsChart" height="200"></canvas>
            </div>
        </div>
    </div>

    <?php
    // ===== UPLOAD LINK PAGE =====
    elseif ($currentPage === 'upload-link'):
    ?>
    <div class="page-section">
        <?php if (empty($user['profileComplete'])): ?>
        <div class="profile-banner">
            <i class="fa-solid fa-exclamation-triangle"></i>
            <div class="text">
                <h4>Profile Incomplete</h4>
                <p>Complete your profile in Settings before uploading links.</p>
            </div>
            <a href="?p=settings" class="btn btn-sm btn-secondary">Go to Settings</a>
        </div>
        <?php else: ?>
        <div style="max-width:600px;">
            <div class="chart-box">
                <h3 style="margin-bottom:20px;"><i class="fa-solid fa-link" style="color:var(--accent2);margin-right:8px;"></i>Upload Link</h3>
                <form onsubmit="handleUploadLink(event)">
                    <div class="form-group">
                        <label>Original Link (Telegram, etc.)</label>
                        <input type="url" class="form-input" id="linkUrl" placeholder="https://t.me/BONKCOINBOT/1WSRIM-CwusZAwMAtquy-qw" required>
                    </div>
                    <div class="form-group">
                        <label>File Name</label>
                        <input type="text" class="form-input" id="linkFileName" placeholder="Enter a name for this file" required>
                    </div>
                    <div class="form-group">
                        <label>Cover Image</label>
                        <div class="file-drop" id="linkImageDrop" onclick="document.getElementById('linkImageInput').click()">
                            <i class="fa-solid fa-cloud-arrow-up"></i>
                            <p id="linkImageName">Click to select image or drag & drop</p>
                            <div class="hint">JPG, PNG, GIF — Max 5MB</div>
                        </div>
                        <input type="file" id="linkImageInput" accept="image/*" style="display:none;" onchange="handleFileSelect(this,'linkImageName')">
                    </div>
                    <button type="submit" class="btn btn-primary" id="uploadLinkBtn" style="width:100%;justify-content:center;">
                        <i class="fa-solid fa-arrow-up-from-bracket"></i> Upload Link
                    </button>
                </form>
            </div>
            <!-- Result -->
            <div class="chart-box" style="margin-top:16px;display:none;" id="linkResult">
                <h3 style="margin-bottom:12px;color:var(--accent);"><i class="fa-solid fa-check-circle"></i> Link Created Successfully</h3>
                <div style="display:flex;align-items:center;gap:12px;margin-bottom:12px;">
                    <img id="linkResultImg" src="" style="width:80px;height:60px;border-radius:8px;object-fit:cover;display:none;" alt="">
                    <div>
                        <div style="font-weight:600;" id="linkResultName"></div>
                        <div style="font-size:0.75rem;color:var(--muted);" id="linkResultId"></div>
                    </div>
                </div>
                <div class="ref-link-box">
                    <code id="linkResultUrl"></code>
                    <button class="copy-btn" onclick="copyText('linkResultUrl')"><i class="fa-solid fa-copy"></i> Copy</button>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <?php
    // ===== UPLOAD VIDEO PAGE =====
    elseif ($currentPage === 'upload-video'):
    ?>
    <div class="page-section">
        <?php if (empty($user['profileComplete'])): ?>
        <div class="profile-banner">
            <i class="fa-solid fa-exclamation-triangle"></i>
            <div class="text"><h4>Profile Incomplete</h4><p>Complete your profile first.</p></div>
            <a href="?p=settings" class="btn btn-sm btn-secondary">Go to Settings</a>
        </div>
        <?php else: ?>
        <div style="max-width:600px;">
            <div class="chart-box">
                <h3 style="margin-bottom:20px;"><i class="fa-solid fa-video" style="color:var(--accent);margin-right:8px;"></i>Upload Video</h3>
                <div style="background:rgba(0,230,138,0.06);border:1px solid rgba(0,230,138,0.2);border-radius:10px;padding:12px 16px;margin-bottom:20px;font-size:0.8rem;color:var(--accent);">
                    <i class="fa-solid fa-info-circle"></i> Videos are uploaded to our streaming server. This creates an OG Video link — you earn <?php echo $OG_VIDEO_CPM; ?> USDT per 1K views. Other users who share your OG link earn <?php echo $OG_LINK_CPM; ?> USDT/1K, and you get <?= $OG_COMMISSION_PERCENT ?>% commission.
                </div>
                <form onsubmit="handleUploadVideo(event)" id="videoUploadForm">
                    <div class="form-group">
                        <label>Video File</label>
                        <div class="file-drop" id="videoDrop" onclick="document.getElementById('videoInput').click()">
                            <i class="fa-solid fa-film"></i>
                            <p id="videoFileName">Click to select video or drag & drop</p>
                            <div class="hint">MP4, AVI, MKV, etc.</div>
                        </div>
                        <input type="file" id="videoInput" accept="video/*" style="display:none;" onchange="handleFileSelect(this,'videoFileName');showVideoSize(this)">
                        <div id="videoSizeInfo" style="margin-top:8px;font-size:0.78rem;color:var(--muted);display:none;"></div>
                    </div>
                    <div class="form-group">
                        <label>Video Name</label>
                        <input type="text" class="form-input" id="videoFileNameInput" placeholder="Enter video name" required>
                    </div>
                    <div class="form-group">
                        <label>Cover Image (Optional)</label>
                        <div class="file-drop" id="videoImageDrop" onclick="document.getElementById('videoImageInput').click()" style="padding:24px 20px;">
                            <i class="fa-solid fa-image"></i>
                            <p id="videoImageName" style="font-size:0.82rem;">Click to select cover image</p>
                        </div>
                        <input type="file" id="videoImageInput" accept="image/*" style="display:none;" onchange="handleFileSelect(this,'videoImageName')">
                    </div>
                    <button type="submit" class="btn btn-primary" id="uploadVideoBtn" style="width:100%;justify-content:center;">
                        <i class="fa-solid fa-cloud-arrow-up"></i> Upload Video
                    </button>
                </form>
                <div class="upload-progress" id="videoProgress">
                    <div style="display:flex;align-items:center;gap:10px;margin-bottom:8px;">
                        <span class="spinner"></span>
                        <span style="font-size:0.85rem;" id="videoProgressText">Uploading... 0%</span>
                    </div>
                    <div class="bar-bg"><div class="bar-fill" id="videoProgressBar"></div></div>
                    <div class="info"><span id="videoProgressDetail">Uploading to server...</span><span id="videoProgressPercent">0%</span></div>
                </div>
            </div>
            <!-- Video Result -->
            <div class="chart-box" style="margin-top:16px;display:none;" id="videoResult">
                <h3 style="margin-bottom:12px;color:var(--accent);"><i class="fa-solid fa-check-circle"></i> Video Uploaded</h3>
                <div style="display:flex;align-items:center;gap:12px;margin-bottom:12px;">
                    <img id="videoResultImg" src="" style="width:80px;height:60px;border-radius:8px;object-fit:cover;display:none;" alt="">
                    <div>
                        <div style="font-weight:600;" id="videoResultName"></div>
                        <div style="font-size:0.75rem;color:var(--muted);" id="videoResultId"></div>
                        <span class="badge badge-og" style="margin-top:4px;">OG Video</span>
                    </div>
                </div>
                <div class="ref-link-box" style="margin-bottom:8px;">
                    <code id="videoResultUrl"></code>
                    <button class="copy-btn" onclick="copyText('videoResultUrl')"><i class="fa-solid fa-copy"></i> Copy</button>
                </div>
                <div style="font-size:0.75rem;color:var(--muted);">Share this link to earn <?= $OG_VIDEO_CPM ?> USDT per 1K views</div>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <?php
    // ===== MY FILES PAGE =====
    elseif ($currentPage === 'my-files'):
    ?>
    <div class="page-section">
        <div class="chart-box" style="overflow-x:auto;">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
                <h3 style="margin-bottom:0;"><i class="fa-solid fa-folder-open" style="color:var(--accent2);margin-right:8px;"></i>All Files</h3>
                <span style="font-size:0.78rem;color:var(--muted);" id="filesCount">Loading...</span>
            </div>
            <div id="filesTableContainer">
                <div style="text-align:center;padding:40px;"><span class="spinner"></span></div>
            </div>
        </div>
    </div>

    <?php
    // ===== WITHDRAWAL PAGE =====
    elseif ($currentPage === 'withdrawal'):
    ?>
    <div class="page-section">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;" id="withdrawalGrid">
            <div class="chart-box">
                <h3 style="margin-bottom:20px;"><i class="fa-solid fa-wallet" style="color:var(--gold);margin-right:8px;"></i>Request Withdrawal</h3>
                <div style="background:var(--bg2);border-radius:12px;padding:20px;margin-bottom:20px;text-align:center;">
                    <div style="font-size:0.75rem;color:var(--muted);margin-bottom:4px;">Available Balance</div>
                    <div style="font-family:'Space Grotesk',sans-serif;font-size:2rem;font-weight:700;color:var(--accent);" id="wdBalance"><span class="spinner"></span></div>
                    <div style="font-size:0.72rem;color:var(--muted);margin-top:4px;">Minimum withdrawal: $5.00</div>
                </div>
                <form onsubmit="handleWithdrawal(event)">
                    <div class="form-group">
                        <label>Amount (USDT)</label>
                        <input type="number" class="form-input" id="wdAmount" placeholder="5.00" min="5" step="0.01" required>
                    </div>
                    <div class="form-group">
                        <label>Payment Method</label>
                        <select class="form-input" id="wdMethod">
                            <option value="usdt_trc20">USDT (TRC-20)</option>
                            <option value="usdt_bep20">USDT (BEP-20)</option>
                            <option value="paypal">PayPal</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Wallet Address / Email</label>
                        <input type="text" class="form-input" id="wdWallet" placeholder="Enter your wallet address" required>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;">
                        <i class="fa-solid fa-paper-plane"></i> Submit Request
                    </button>
                </form>
            </div>
            <div class="chart-box">
                <h3 style="margin-bottom:16px;">Withdrawal History</h3>
                <div id="wdHistory"><div style="text-align:center;padding:40px;"><span class="spinner"></span></div></div>
            </div>
        </div>
    </div>

    <?php
    // ===== REFERRAL PAGE =====
    elseif ($currentPage === 'referral'):
    ?>
    <div class="page-section">
        <div style="max-width:700px;">
            <div class="chart-box" style="margin-bottom:20px;">
                <h3 style="margin-bottom:16px;"><i class="fa-solid fa-user-group" style="color:var(--accent);margin-right:8px;"></i>Your Referral Program</h3>
                <div style="background:linear-gradient(135deg, rgba(0,230,138,0.08), rgba(0,201,255,0.05));border:1px solid rgba(0,230,138,0.2);border-radius:12px;padding:20px;margin-bottom:20px;">
                    <div style="font-size:0.75rem;color:var(--muted);margin-bottom:8px;">Your Referral Link</div>
                    <div class="ref-link-box" style="margin-bottom:12px;">
                        <code id="refLink">Loading...</code>
                        <button class="copy-btn" onclick="copyText('refLink')"><i class="fa-solid fa-copy"></i> Copy</button>
                    </div>
                    <div style="font-size:0.75rem;color:var(--muted);">Referral Code: <strong style="color:var(--accent);" id="refCode">Loading...</strong></div>
                </div>
                <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:20px;">
                    <div style="background:var(--bg2);border-radius:10px;padding:16px;text-align:center;">
                        <div style="font-size:0.72rem;color:var(--muted);">Total Referrals</div>
                        <div style="font-family:'Space Grotesk',sans-serif;font-size:1.5rem;font-weight:700;" id="refTotal">0</div>
                    </div>
                    <div style="background:var(--bg2);border-radius:10px;padding:16px;text-align:center;">
                        <div style="font-size:0.72rem;color:var(--muted);">Bonus Earned</div>
                        <div style="font-family:'Space Grotesk',sans-serif;font-size:1.5rem;font-weight:700;color:var(--accent);" id="refBonus">0 GB</div>
                    </div>
                    <div style="background:var(--bg2);border-radius:10px;padding:16px;text-align:center;">
                        <div style="font-size:0.72rem;color:var(--muted);">New User Gets</div>
                        <div style="font-family:'Space Grotesk',sans-serif;font-size:1.5rem;font-weight:700;color:var(--accent2);"><?= $REFERRAL_NEW_USER_BONUS ?> GB</div>
                    </div>
                </div>
                <!-- Apply referral code -->
                <div style="background:var(--bg2);border-radius:10px;padding:16px;margin-bottom:20px;" id="applyRefSection">
                    <div style="font-size:0.82rem;font-weight:600;margin-bottom:8px;">Apply Referral Code</div>
                    <div style="display:flex;gap:8px;">
                        <input type="text" class="form-input" id="applyRefInput" placeholder="Enter referral code" style="text-transform:uppercase;">
                        <button class="btn btn-sm btn-primary" onclick="applyReferralCode()">Apply</button>
                    </div>
                </div>
                <!-- Reward tiers -->
                <h4 style="font-size:0.88rem;margin-bottom:12px;">Referral Reward Tiers</h4>
                <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:8px;margin-bottom:20px;">
                    <?php foreach ($PLANS as $pk => $pl): if ($pk === 'free') continue; ?>
                    <div style="background:var(--bg2);border-radius:8px;padding:12px;text-align:center;">
                        <div style="font-size:0.75rem;color:var(--muted);"><?= $pl['label'] ?></div>
                        <div style="font-family:'Space Grotesk',sans-serif;font-size:1.1rem;font-weight:700;color:var(--accent);">+<?= $REFERRAL_REWARDS[$pk] ?> GB</div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <!-- Referred users list -->
                <h4 style="font-size:0.88rem;margin-bottom:12px;">Referred Users</h4>
                <div id="referredUsersList"><div style="text-align:center;padding:20px;"><span class="spinner"></span></div></div>
            </div>
        </div>
    </div>

    <?php
    // ===== PLANS PAGE =====
    elseif ($currentPage === 'plans'):
    ?>
    <div class="page-section">
        <div style="text-align:center;margin-bottom:28px;">
            <h2 style="font-size:1.6rem;font-weight:700;margin-bottom:8px;">Choose Your Plan</h2>
            <p style="color:var(--muted);font-size:0.9rem;">Upgrade to get more storage and earn more from your files</p>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;max-width:1200px;margin:0 auto;" id="plansGrid">
            <?php foreach ($PLANS as $pk => $pl):
                $isCurrent = ($user['plan'] ?? 'free') === $pk;
            ?>
            <div class="plan-card <?= $isCurrent ? 'current' : '' ?>" id="plan_<?= $pk ?>">
                <div class="plan-label" style="color:<?= $pl['color'] ?>"><?= $pl['label'] ?></div>
                <div class="plan-price">$<?= number_format($pl['price'], 2) ?> <span><?= $pk === 'free' ? 'forever' : '' ?></span></div>
                <?php if ($pk !== 'free'): ?>
                <div style="font-size:0.78rem;color:var(--muted);margin-bottom:16px;">Duration: <?= $pl['duration'] ?></div>
                <?php endif; ?>
                <div class="plan-feature"><i class="fa-solid fa-hard-drive"></i> Base: <?= $pl['storage'] ?> GB</div>
                <div class="plan-feature"><i class="fa-solid fa-gift"></i> Bonus: +<?= $pl['bonus'] ?> GB</div>
                <div class="plan-feature" style="font-weight:600;color:var(--fg);"><i class="fa-solid fa-database"></i> Total: <?= $pl['total'] ?> GB</div>
                <div class="plan-feature"><i class="fa-solid fa-clock"></i> <?= $pl['duration'] ?></div>
                <div style="margin-top:20px;">
                    <?php if ($isCurrent): ?>
                        <button class="btn btn-secondary" style="width:100%;justify-content:center;" disabled>Current Plan</button>
                    <?php elseif ($pk === 'free': ?>
                        <button class="btn btn-secondary" style="width:100%;justify-content:center;" disabled>Free Tier</button>
                    <?php else: ?>
                        <button class="btn btn-primary" style="width:100%;justify-content:center;" onclick="purchasePlan('<?= $pk ?>', <?= $pl['price'] ?>)">
                            <i class="fa-solid fa-crown"></i> Upgrade — $<?= number_format($pl['price'], 2) ?>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <?php
    // ===== SUPPORT PAGE =====
    elseif ($currentPage === 'support'):
    ?>
    <div class="page-section">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;" id="supportGrid">
            <div class="chart-box">
                <h3 style="margin-bottom:20px;"><i class="fa-solid fa-headset" style="color:var(--accent2);margin-right:8px;"></i>Create Ticket</h3>
                <form onsubmit="handleSupport(event)">
                    <div class="form-group">
                        <label>Subject</label>
                        <input type="text" class="form-input" id="supportSubject" placeholder="Brief description of your issue" required>
                    </div>
                    <div class="form-group">
                        <label>Message</label>
                        <textarea class="form-input" id="supportMessage" placeholder="Describe your issue in detail..." required></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;">
                        <i class="fa-solid fa-paper-plane"></i> Submit Ticket
                    </button>
                </form>
            </div>
            <div class="chart-box">
                <h3 style="margin-bottom:16px;">Your Tickets</h3>
                <div id="supportTickets"><div style="text-align:center;padding:40px;"><span class="spinner"></span></div></div>
            </div>
        </div>
    </div>

    <?php
    // ===== SETTINGS PAGE =====
    elseif ($currentPage === 'settings'):
    ?>
    <div class="page-section">
        <div style="max-width:600px;">
            <div class="chart-box">
                <h3 style="margin-bottom:4px;"><i class="fa-solid fa-user-pen" style="color:var(--accent);margin-right:8px;"></i>Profile Information</h3>
                <p style="font-size:0.8rem;color:var(--muted);margin-bottom:20px;">Update your personal information below. Please ensure that your details are accurate. You must complete your profile before uploading.</p>
                <form onsubmit="handleUpdateProfile(event)">
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                        <div class="form-group">
                            <label>First Name</label>
                            <input type="text" class="form-input" id="setFirstName" value="<?= sanitize($user['firstName'] ?? '') ?>" placeholder="First name">
                        </div>
                        <div class="form-group">
                            <label>Last Name</label>
                            <input type="text" class="form-input" id="setLastName" value="<?= sanitize($user['lastName'] ?? '') ?>" placeholder="Last name">
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Display Name</label>
                        <input type="text" class="form-input" id="setDisplayName" value="<?= sanitize($user['displayName'] ?? '') ?>" placeholder="Display name" required>
                    </div>
                    <div class="form-group">
                        <label>Channel URL</label>
                        <input type="url" class="form-input" id="setChannelUrl" value="<?= sanitize($user['channelUrl'] ?? '') ?>" placeholder="https://t.me/yourchannel">
                    </div>
                    <div class="form-group">
                        <label>Traffic Sources</label>
                        <select class="form-input" id="setTrafficSource">
                            <option value="">Select traffic source</option>
                            <option value="telegram" <?= ($user['trafficSource'] ?? '') === 'telegram' ? 'selected' : '' ?>>Telegram</option>
                            <option value="website" <?= ($user['trafficSource'] ?? '') === 'website' ? 'selected' : '' ?>>Website/Blog</option>
                            <option value="youtube" <?= ($user['trafficSource'] ?? '') === 'youtube' ? 'selected' : '' ?>>YouTube</option>
                            <option value="social_media" <?= ($user['trafficSource'] ?? '') === 'social_media' ? 'selected' : '' ?>>Social Media</option>
                            <option value="other" <?= ($user['trafficSource'] ?? '') === 'other' ? 'selected' : '' ?>>Other</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary" id="saveProfileBtn" style="width:100%;justify-content:center;">
                        <i class="fa-solid fa-floppy-disk"></i> Save Profile
                    </button>
                </form>
                <?php if (!empty($user['profileComplete'])): ?>
                <div style="margin-top:16px;background:rgba(0,230,138,0.08);border:1px solid rgba(0,230,138,0.2);border-radius:10px;padding:12px 16px;font-size:0.82rem;color:var(--accent);">
                    <i class="fa-solid fa-check-circle"></i> Profile is complete. You can upload files and earn.
                </div>
                <?php endif; ?>
            </div>

            <!-- Account Info -->
            <div class="chart-box" style="margin-top:20px;">
                <h3 style="margin-bottom:16px;">Account Information</h3>
                <div style="display:grid;gap:12px;">
                    <div style="display:flex;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--border);">
                        <span style="color:var(--muted);font-size:0.85rem;">Email</span>
                        <span style="font-size:0.85rem;"><?= sanitize($user['email'] ?? '') ?></span>
                    </div>
                    <div style="display:flex;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--border);">
                        <span style="color:var(--muted);font-size:0.85rem;">Plan</span>
                        <span style="font-size:0.85rem;font-weight:600;color:var(--accent);"><?= strtoupper($user['plan'] ?? 'free') ?></span>
                    </div>
                    <div style="display:flex;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--border);">
                        <span style="color:var(--muted);font-size:0.85rem;">Storage</span>
                        <span style="font-size:0.85rem;"><?= getUserStorageGB($db, $uid) ?> GB</span>
                    </div>
                    <div style="display:flex;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--border);">
                        <span style="color:var(--muted);font-size:0.85rem;">Referral Code</span>
                        <span style="font-size:0.85rem;font-weight:600;color:var(--accent2);"><?= $user['refCode'] ?? '' ?></span>
                    </div>
                    <div style="display:flex;justify-content:space-between;padding:10px 0;">
                        <span style="color:var(--muted);font-size:0.85rem;">Member Since</span>
                        <span style="font-size:0.85rem;"><?= $user['createdAt'] ? date('M d, Y', $user['createdAt']) : 'N/A' ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php
    // ===== CPM SETTINGS PAGE =====
    elseif ($currentPage === 'cpm'):
    ?>
    <div class="page-section">
        <div style="max-width:500px;">
            <div class="chart-box">
                <h3 style="margin-bottom:20px;"><i class="fa-solid fa-sliders" style="color:var(--warn);margin-right:8px;"></i>CPM Rate Settings</h3>
                <div style="background:rgba(255,165,2,0.08);border:1px solid rgba(255,165,2,0.2);border-radius:10px;padding:12px 16px;margin-bottom:20px;font-size:0.82rem;color:var(--warn);">
                    <i class="fa-solid fa-shield"></i> Admin only. Set CPM rates per 1,000 views.
                </div>
                <form onsubmit="handleSetCPM(event)">
                    <div class="form-group">
                        <label>Admin Key</label>
                        <input type="password" class="form-input" id="cpmAdminKey" placeholder="Enter admin key" required>
                    </div>
                    <div class="form-group">
                        <label>Link CPM (USDT per 1K views)</label>
                        <input type="number" class="form-input" id="cpmLinkInput" step="0.01" min="0" placeholder="2.50" required>
                    </div>
                    <div class="form-group">
                        <label>Video CPM (USDT per 1K views)</label>
                        <input type="number" class="form-input" id="cpmVideoInput" step="0.01" min="0" placeholder="4.00" required>
                    </div>
                    <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;">
                        <i class="fa-solid fa-save"></i> Save CPM Rates
                    </button>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    </div><!-- /content -->
</div><!-- /main -->
<?php endif; ?>

<!-- Edit File Modal -->
<div class="modal-overlay" id="editFileModal">
    <div class="modal">
        <h3><i class="fa-solid fa-pen-to-square" style="color:var(--accent);margin-right:8px;"></i>Edit File</h3>
        <form onsubmit="handleEditFile(event)">
            <input type="hidden" id="editFileKey">
            <div class="form-group">
                <label>File Name</label>
                <input type="text" class="form-input" id="editFileName" required>
            </div>
            <div class="form-group">
                <label>New Cover Image (Optional)</label>
                <div class="file-drop" onclick="document.getElementById('editFileImage').click()" style="padding:20px;">
                    <p id="editFileImageName" style="font-size:0.82rem;">Click to select new image</p>
                </div>
                <input type="file" id="editFileImage" accept="image/*" style="display:none;" onchange="handleFileSelect(this,'editFileImageName')">
            </div>
            <div style="display:flex;gap:10px;justify-content:flex-end;">
                <button type="button" class="btn btn-secondary" onclick="closeModal('editFileModal')">Cancel</button>
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-save"></i> Save</button>
            </div>
        </form>
    </div>
</div>

<script>
// ===== GLOBALS =====
const APP_URL = '<?= $APP_URL ?>';
const BOT_USERNAME = '<?= $BOT_USERNAME ?>';
const MIN_VIEWS = <?= $MIN_VIEWS_FOR_EARNING ?>;

// ===== TOAST =====
function toast(msg, type='info') {
    const c = document.getElementById('toastContainer');
    const t = document.createElement('div');
    t.className = 'toast toast-' + type;
    const icons = { success:'fa-check-circle', error:'fa-times-circle', info:'fa-info-circle' };
    t.innerHTML = '<i class="fa-solid ' + (icons[type]||icons.info) + '"></i> ' + msg;
    c.appendChild(t);
    setTimeout(() => { t.style.opacity = '0'; t.style.transform = 'translateX(100%)'; setTimeout(() => t.remove(), 300); }, 3500);
}

// ===== SIDEBAR =====
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('open');
    document.getElementById('sidebarOverlay').classList.toggle('active');
}

// ===== AUTH =====
function switchAuthTab(tab) {
    const tabs = document.querySelectorAll('.auth-tabs button');
    tabs.forEach(t => t.classList.remove('active'));
    if (tab === 'login') {
        tabs[0].classList.add('active');
        document.getElementById('loginForm').style.display = 'block';
        document.getElementById('registerForm').style.display = 'none';
    } else {
        tabs[1].classList.add('active');
        document.getElementById('loginForm').style.display = 'none';
        document.getElementById('registerForm').style.display = 'block';
    }
}

async function handleLogin(e) {
    e.preventDefault();
    const btn = document.getElementById('loginBtn');
    btn.disabled = true; btn.innerHTML = '<span class="spinner"></span> Signing in...';
    try {
        const fd = new FormData();
        fd.append('email', document.getElementById('loginEmail').value);
        fd.append('password', document.getElementById('loginPassword').value);
        const res = await fetch('?api=login', { method:'POST', body:fd });
        const data = await res.json();
        if (data.success) { window.location.href = '?p=dashboard'; }
        else { toast(data.error, 'error'); btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-arrow-right-to-bracket"></i> Sign In'; }
    } catch(err) { toast('Network error', 'error'); btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-arrow-right-to-bracket"></i> Sign In'; }
}

async function handleRegister(e) {
    e.preventDefault();
    const btn = document.getElementById('regBtn');
    btn.disabled = true; btn.innerHTML = '<span class="spinner"></span> Creating account...';
    try {
        const fd = new FormData();
        fd.append('email', document.getElementById('regEmail').value);
        fd.append('password', document.getElementById('regPassword').value);
        fd.append('refCode', document.getElementById('regRefCode').value);
        const res = await fetch('?api=register', { method:'POST', body:fd });
        const data = await res.json();
        if (data.success) { toast('Account created! +20 GB bonus', 'success'); window.location.href = '?p=settings'; }
        else { toast(data.error, 'error'); btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-user-plus"></i> Create Account'; }
    } catch(err) { toast('Network error', 'error'); btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-user-plus"></i> Create Account'; }
}

// ===== FILE SELECT HELPER =====
function handleFileSelect(input, labelId) {
    const label = document.getElementById(labelId);
    if (input.files && input.files[0]) {
        label.textContent = input.files[0].name + ' (' + formatSize(input.files[0].size) + ')';
    }
}

function formatSize(bytes) {
    if (bytes >= 1073741824) return (bytes/1073741824).toFixed(2) + ' GB';
    if (bytes >= 1048576) return (bytes/1048576).toFixed(2) + ' MB';
    if (bytes >= 1024) return (bytes/1024).toFixed(2) + ' KB';
    return bytes + ' B';
}

function showVideoSize(input) {
    const info = document.getElementById('videoSizeInfo');
    if (input.files && input.files[0]) {
        info.style.display = 'block';
        info.textContent = 'File size: ' + formatSize(input.files[0].size);
    }
}

// ===== COPY =====
function copyText(elId) {
    const text = document.getElementById(elId).textContent;
    navigator.clipboard.writeText(text).then(() => toast('Copied to clipboard', 'success'));
}

// ===== MODAL =====
function closeModal(id) { document.getElementById(id).classList.remove('active'); }
function openModal(id) { document.getElementById(id).classList.add('active'); }

// ===== UPLOAD LINK =====
async function handleUploadLink(e) {
    e.preventDefault();
    const btn = document.getElementById('uploadLinkBtn');
    btn.disabled = true; btn.innerHTML = '<span class="spinner"></span> Creating link...';
    try {
        const fd = new FormData();
        fd.append('url', document.getElementById('linkUrl').value);
        fd.append('fileName', document.getElementById('linkFileName').value);
        const imgInput = document.getElementById('linkImageInput');
        if (imgInput.files && imgInput.files[0]) fd.append('image', imgInput.files[0]);
        const res = await fetch('?api=upload-link', { method:'POST', body:fd });
        const data = await res.json();
        if (data.success) {
            document.getElementById('linkResult').style.display = 'block';
            document.getElementById('linkResultUrl').textContent = data.link;
            document.getElementById('linkResultName').textContent = data.fileName;
            document.getElementById('linkResultId').textContent = 'ID: ' + data.linkId;
            if (data.imageUrl) { document.getElementById('linkResultImg').src = data.imageUrl; document.getElementById('linkResultImg').style.display = 'block'; }
            toast('Link created successfully!', 'success');
            document.getElementById('linkUrl').value = '';
            document.getElementById('linkFileName').value = '';
            document.getElementById('linkImageName').textContent = 'Click to select image or drag & drop';
            imgInput.value = '';
        } else { toast(data.error, 'error'); }
    } catch(err) { toast('Upload failed: ' + err.message, 'error'); }
    btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-arrow-up-from-bracket"></i> Upload Link';
}

// ===== UPLOAD VIDEO =====
async function handleUploadVideo(e) {
    e.preventDefault();
    const videoInput = document.getElementById('videoInput');
    if (!videoInput.files || !videoInput.files[0]) { toast('Select a video file', 'error'); return; }
    const btn = document.getElementById('uploadVideoBtn');
    const prog = document.getElementById('videoProgress');
    btn.disabled = true; btn.innerHTML = '<span class="spinner"></span> Uploading...';
    prog.classList.add('active');
    try {
        const fd = new FormData();
        fd.append('video', videoInput.files[0]);
        fd.append('fileName', document.getElementById('videoFileNameInput').value);
        const imgInput = document.getElementById('videoImageInput');
        if (imgInput.files && imgInput.files[0]) fd.append('image', imgInput.files[0]);

        // Simulate progress (since PHP doesn't stream progress)
        let pct = 0;
        const progInterval = setInterval(() => {
            pct = Math.min(pct + Math.random() * 15, 90);
            updateVideoProgress(pct, 'Uploading video to server...');
        }, 500);

        const res = await fetch('?api=upload-video', { method:'POST', body:fd });
        clearInterval(progInterval);
        updateVideoProgress(100, 'Upload complete!');
        const data = await res.json();
        if (data.success) {
            document.getElementById('videoResult').style.display = 'block';
            document.getElementById('videoResultUrl').textContent = data.link;
            document.getElementById('videoResultName').textContent = data.fileName;
            document.getElementById('videoResultId').textContent = 'ID: ' + data.linkId;
            if (data.imageUrl) { document.getElementById('videoResultImg').src = data.imageUrl; document.getElementById('videoResultImg').style.display = 'block'; }
            toast('Video uploaded successfully!', 'success');
            // Reset form
            document.getElementById('videoFileNameInput').value = '';
            document.getElementById('videoFileName').textContent = 'Click to select video or drag & drop';
            document.getElementById('videoImageName').textContent = 'Click to select cover image';
            document.getElementById('videoSizeInfo').style.display = 'none';
            videoInput.value = ''; imgInput.value = '';
        } else { toast(data.error, 'error'); }
    } catch(err) { toast('Upload failed: ' + err.message, 'error'); }
    btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-cloud-arrow-up"></i> Upload Video';
    setTimeout(() => { prog.classList.remove('active'); updateVideoProgress(0, ''); }, 3000);
}

function updateVideoProgress(pct, text) {
    document.getElementById('videoProgressBar').style.width = pct + '%';
    document.getElementById('videoProgressPercent').textContent = Math.round(pct) + '%';
    document.getElementById('videoProgressText').textContent = text + ' ' + Math.round(pct) + '%';
    document.getElementById('videoProgressDetail').textContent = text;
}

// ===== DASHBOARD DATA =====
let dashboardData = null;
let viewsChart = null;
let earningsChart = null;

async function loadDashboard() {
    try {
        const res = await fetch('?api=dashboard');
        dashboardData = await res.json();
        // Update stats
        document.getElementById('statTotalEarnings').textContent = '$' + dashboardData.totalEarnings.toFixed(4);
        document.getElementById('statTodayEarnings').textContent = '$' + dashboardData.todayEarnings.toFixed(4);
        document.getElementById('statYesterdayEarnings').textContent = '$' + dashboardData.yesterdayEarnings.toFixed(4);
        document.getElementById('statTotalFiles').textContent = dashboardData.totalFiles;
        document.getElementById('statUsedSpace').textContent = dashboardData.usedSpace;
        document.getElementById('statAvailSpace').textContent = dashboardData.availableStorage;
        document.getElementById('statMonthViews').textContent = dashboardData.currentMonthViews.toLocaleString();
        document.getElementById('statMonthEarnings').textContent = '$' + dashboardData.currentMonthEarnings.toFixed(4);
        document.getElementById('cpmLinkRate').textContent = '$' + dashboardData.cpm.link.toFixed(2);
        document.getElementById('cpmVideoRate').textContent = '$' + dashboardData.cpm.video.toFixed(2);
        // Storage bar
        const totalBytes = dashboardData.totalStorageGB * 1073741824;
        const pctUsed = totalBytes > 0 ? (dashboardData.usedSpaceBytes / totalBytes) * 100 : 0;
        const bar = document.getElementById('storageBarFill');
        bar.style.width = Math.min(pctUsed, 100) + '%';
        bar.className = 'fill ' + (pctUsed > 80 ? 'red' : pctUsed > 60 ? 'yellow' : 'green');
        // Charts
        renderCharts('daily', 'daily');
    } catch(err) { toast('Failed to load dashboard', 'error'); }
}

function renderCharts(viewPeriod, earnPeriod) {
    if (!dashboardData) return;
    const viewData = viewPeriod === 'daily' ? dashboardData.viewsDaily : dashboardData.viewsWeekly;
    const earnData = earnPeriod === 'daily' ? dashboardData.earningsDaily : dashboardData.earningsWeekly;
    const viewLabels = viewData.map(d => viewPeriod === 'daily' ? d.date.slice(5) : d.week);
    const earnLabels = earnData.map(d => earnPeriod === 'daily' ? d.date.slice(5) : d.week);
    const chartOpts = {
        responsive: true, maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: { grid: { color:'rgba(30,45,74,0.5)' }, ticks: { color:'#6b7a94', font:{size:10}, maxRotation:45 } },
            y: { grid: { color:'rgba(30,45,74,0.5)' }, ticks: { color:'#6b7a94', font:{size:10} }, beginAtZero: true }
        },
        elements: { point: { radius:3, hoverRadius:6 }, line: { tension:0.4 } }
    };
    if (viewsChart) viewsChart.destroy();
    viewsChart = new Chart(document.getElementById('viewsChart'), {
        type:'line',
        data: { labels:viewLabels, datasets:[{ label:'Views', data:viewData.map(d=>d.views), borderColor:'#00c9ff', backgroundColor:'rgba(0,201,255,0.1)', fill:true, borderWidth:2 }] },
        options: chartOpts
    });
    if (earningsChart) earningsChart.destroy();
    earningsChart = new Chart(document.getElementById('earningsChart'), {
        type:'line',
        data: { labels:earnLabels, datasets:[{ label:'Earnings ($)', data:earnData.map(d=>d.earnings), borderColor:'#00e68a', backgroundColor:'rgba(0,230,138,0.1)', fill:true, borderWidth:2 }] },
        options: chartOpts
    });
}

function switchViewChart(period, btn) {
    btn.parentElement.querySelectorAll('button').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    renderCharts(period, document.querySelector('#earningsChart').closest('.chart-box').querySelector('.chart-tabs button.active').textContent.trim().toLowerCase());
}
function switchEarningsChart(period, btn) {
    btn.parentElement.querySelectorAll('button').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    renderCharts(document.querySelector('#viewsChart').closest('.chart-box').querySelector('.chart-tabs button.active').textContent.trim().toLowerCase(), period);
}

// ===== MY FILES =====
async function loadMyFiles() {
    try {
        const res = await fetch('?api=my-files');
        const data = await res.json();
        document.getElementById('filesCount').textContent = data.files.length + ' files';
        if (data.files.length === 0) {
            document.getElementById('filesTableContainer').innerHTML = '<div class="empty-state"><i class="fa-solid fa-folder-open"></i><p>No files uploaded yet</p></div>';
            return;
        }
        let html = '<table class="data-table"><thead><tr><th>Preview</th><th>Name</th><th>Type</th><th>Link</th><th>Views</th><th>Earnings</th><th>Actions</th></tr></thead><tbody>';
        data.files.forEach(f => {
            const thumb = f.imageUrl ? '<img src="' + f.imageUrl + '" class="thumb" alt="">' : '<div class="thumb" style="display:flex;align-items:center;justify-content:center;"><i class="fa-solid fa-file" style="color:var(--muted);"></i></div>';
            const typeBadge = f.type === 'video' ? '<span class="badge badge-video">Video</span>' : '<span class="badge badge-link">Link</span>';
            const ogBadge = f.isOG ? ' <span class="badge badge-og">OG</span>' : '';
            const linkCell = '<div class="link-cell"><a href="' + f.shareLink + '" target="_blank">' + f.shareLink + '</a></div>';
            const earnings = f.totalViews >= MIN_VIEWS ? '$' + f.earningsDisplay.toFixed(4) : '$0.0000';
            const viewsDisplay = f.totalViews.toLocaleString();
            html += '<tr>';
            html += '<td>' + thumb + '</td>';
            html += '<td style="font-weight:500;max-width:150px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">' + (f.fileName || 'Untitled') + '</td>';
            html += '<td>' + typeBadge + ogBadge + '</td>';
            html += '<td>' + linkCell + '</td>';
            html += '<td><span style="font-family:Space Grotesk,sans-serif;font-weight:600;">' + viewsDisplay + '</span>' + (f.totalViews < MIN_VIEWS ? '<br><span style="font-size:0.65rem;color:var(--muted);">' + (MIN_VIEWS - f.totalViews) + ' more for earnings</span>' : '') + '</td>';
            html += '<td style="font-family:Space Grotesk,sans-serif;font-weight:600;color:var(--accent);">' + earnings + '</td>';
            html += '<td><button class="btn btn-sm btn-secondary btn-icon" onclick="openEditFile(\'' + f._key + '\',\'' + escapeHtml(f.fileName || '') + '\')" title="Edit"><i class="fa-solid fa-pen"></i></button></td>';
            html += '</tr>';
        });
        html += '</tbody></table>';
        document.getElementById('filesTableContainer').innerHTML = html;
    } catch(err) { toast('Failed to load files', 'error'); }
}

function escapeHtml(str) { return str.replace(/'/g, "\\'").replace(/"/g, '&quot;'); }

function openEditFile(key, name) {
    document.getElementById('editFileKey').value = key;
    document.getElementById('editFileName').value = name;
    document.getElementById('editFileImageName').textContent = 'Click to select new image';
    document.getElementById('editFileImage').value = '';
    openModal('editFileModal');
}

async function handleEditFile(e) {
    e.preventDefault();
    const btn = e.target.querySelector('button[type="submit"]');
    btn.disabled = true; btn.innerHTML = '<span class="spinner"></span> Saving...';
    try {
        const fd = new FormData();
        fd.append('fileKey', document.getElementById('editFileKey').value);
        fd.append('fileName', document.getElementById('editFileName').value);
        const imgInput = document.getElementById('editFileImage');
        if (imgInput.files && imgInput.files[0]) fd.append('image', imgInput.files[0]);
        const res = await fetch('?api=edit-file', { method:'POST', body:fd });
        const data = await res.json();
        if (data.success) { toast('File updated', 'success'); closeModal('editFileModal'); loadMyFiles(); }
        else { toast(data.error, 'error'); }
    } catch(err) { toast('Failed to update', 'error'); }
    btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-save"></i> Save';
}

// ===== WITHDRAWAL =====
async function loadWithdrawal() {
    try {
        const [dashRes, wdRes] = await Promise.all([fetch('?api=dashboard'), fetch('?api=withdrawals')]);
        const dash = await dashRes.json();
        const wd = await wdRes.json();
        document.getElementById('wdBalance').textContent = '$' + dash.totalEarnings.toFixed(4);
        if (wd.withdrawals.length === 0) {
            document.getElementById('wdHistory').innerHTML = '<div class="empty-state"><i class="fa-solid fa-receipt"></i><p>No withdrawal history</p></div>';
            return;
        }
        let html = '';
        wd.withdrawals.forEach(w => {
            const statusClass = w.status === 'approved' ? 'badge-approved' : w.status === 'rejected' ? 'badge-rejected' : 'badge-pending';
            html += '<div style="display:flex;align-items:center;justify-content:space-between;padding:12px 0;border-bottom:1px solid var(--border);">';
            html += '<div><div style="font-weight:600;">$' + w.amount.toFixed(2) + '</div><div style="font-size:0.72rem;color:var(--muted);">' + (w.method || 'usdt') + ' — ' + new Date(w.createdAt * 1000).toLocaleDateString() + '</div></div>';
            html += '<span class="badge ' + statusClass + '">' + w.status + '</span>';
            html += '</div>';
        });
        document.getElementById('wdHistory').innerHTML = html;
    } catch(err) { toast('Failed to load', 'error'); }
}

async function handleWithdrawal(e) {
    e.preventDefault();
    const amount = parseFloat(document.getElementById('wdAmount').value);
    const wallet = document.getElementById('wdWallet').value;
    const method = document.getElementById('wdMethod').value;
    if (amount < 5) { toast('Minimum $5', 'error'); return; }
    try {
        const fd = new FormData(); fd.append('amount', amount); fd.append('wallet', wallet); fd.append('method', method);
        const res = await fetch('?api=withdrawal', { method:'POST', body:fd });
        const data = await res.json();
        if (data.success) { toast('Withdrawal request submitted!', 'success'); document.getElementById('wdAmount').value = ''; document.getElementById('wdWallet').value = ''; loadWithdrawal(); }
        else { toast(data.error, 'error'); }
    } catch(err) { toast('Failed', 'error'); }
}

// ===== REFERRAL =====
async function loadReferral() {
    try {
        const res = await fetch('?api=referral');
        const data = await res.json();
        document.getElementById('refLink').textContent = data.refLink;
        document.getElementById('refCode').textContent = data.refCode;
        document.getElementById('refTotal').textContent = data.totalReferrals;
        document.getElementById('refBonus').textContent = data.bonusGB + ' GB';
        // Hide apply section if already used
        <?php if (!empty($user['referredBy'])): ?>
        document.getElementById('applyRefSection').style.display = 'none';
        <?php endif; ?>
        // Referred users
        if (data.referredUsers.length === 0) {
            document.getElementById('referredUsersList').innerHTML = '<div class="empty-state" style="padding:20px;"><p>No referred users yet</p></div>';
            return;
        }
        let html = '';
        data.referredUsers.forEach(u => {
            html += '<div style="display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--border);">';
            html += '<div style="display:flex;align-items:center;gap:10px;"><div style="width:32px;height:32px;border-radius:50%;background:var(--card2);display:flex;align-items:center;justify-content:center;font-size:0.75rem;font-weight:600;color:var(--accent2);">' + u.displayName.charAt(0).toUpperCase() + '</div><div><div style="font-size:0.85rem;font-weight:500;">' + u.displayName + '</div><div style="font-size:0.7rem;color:var(--muted);">' + new Date(u.joinedAt * 1000).toLocaleDateString() + '</div></div></div>';
            html += '<span class="badge ' + (u.plan === 'free' ? 'badge-link' : 'badge-og') + '">' + u.plan.toUpperCase() + '</span>';
            html += '</div>';
        });
        document.getElementById('referredUsersList').innerHTML = html;
    } catch(err) { toast('Failed to load referral data', 'error'); }
}

async function applyReferralCode() {
    const code = document.getElementById('applyRefInput').value.trim();
    if (!code) { toast('Enter a referral code', 'error'); return; }
    try {
        const fd = new FormData(); fd.append('refCode', code);
        const res = await fetch('?api=apply-referral', { method:'POST', body:fd });
        const data = await res.json();
        if (data.success) { toast('Referral code applied! +' + data.bonusGB + ' GB bonus', 'success'); document.getElementById('applyRefSection').style.display = 'none'; loadReferral(); }
        else { toast(data.error, 'error'); }
    } catch(err) { toast('Failed', 'error'); }
}

// ===== PURCHASE PLAN =====
async function purchasePlan(planKey, price) {
    if (!confirm('Purchase ' + planKey.toUpperCase() + ' plan for $' + price.toFixed(2) + '?')) return;
    try {
        const fd = new FormData(); fd.append('plan', planKey);
        const res = await fetch('?api=purchase-plan', { method:'POST', body:fd });
        const data = await res.json();
        if (data.success) { toast('Plan upgraded to ' + planKey.toUpperCase() + '! ' + data.storageGB + ' GB storage', 'success'); setTimeout(() => location.reload(), 1000); }
        else { toast(data.error, 'error'); }
    } catch(err) { toast('Failed', 'error'); }
}

// ===== SUPPORT =====
async function loadSupport() {
    try {
        const res = await fetch('?api=support-tickets');
        const data = await res.json();
        if (data.tickets.length === 0) {
            document.getElementById('supportTickets').innerHTML = '<div class="empty-state" style="padding:20px;"><p>No tickets yet</p></div>';
            return;
        }
        let html = '';
        data.tickets.forEach(t => {
            const sc = t.status === 'open' ? 'badge-pending' : t.status === 'resolved' ? 'badge-approved' : 'badge-rejected';
            html += '<div style="padding:12px 0;border-bottom:1px solid var(--border);">';
            html += '<div style="display:flex;justify-content:space-between;align-items:start;margin-bottom:4px;">';
            html += '<div style="font-weight:600;font-size:0.88rem;">' + t.subject + '</div>';
            html += '<span class="badge ' + sc + '">' + t.status + '</span></div>';
            html += '<div style="font-size:0.78rem;color:var(--muted);margin-bottom:4px;">' + t.message.substring(0, 100) + (t.message.length > 100 ? '...' : '') + '</div>';
            html += '<div style="font-size:0.7rem;color:var(--border);">' + new Date(t.createdAt * 1000).toLocaleString() + '</div>';
            html += '</div>';
        });
        document.getElementById('supportTickets').innerHTML = html;
    } catch(err) { toast('Failed to load tickets', 'error'); }
}

async function handleSupport(e) {
    e.preventDefault();
    try {
        const fd = new FormData();
        fd.append('subject', document.getElementById('supportSubject').value);
        fd.append('message', document.getElementById('supportMessage').value);
        const res = await fetch('?api=support', { method:'POST', body:fd });
        const data = await res.json();
        if (data.success) { toast('Ticket created!', 'success'); document.getElementById('supportSubject').value = ''; document.getElementById('supportMessage').value = ''; loadSupport(); }
        else { toast(data.error, 'error'); }
    } catch(err) { toast('Failed', 'error'); }
}

// ===== UPDATE PROFILE =====
async function handleUpdateProfile(e) {
    e.preventDefault();
    const btn = document.getElementById('saveProfileBtn');
    btn.disabled = true; btn.innerHTML = '<span class="spinner"></span> Saving...';
    try {
        const fd = new FormData();
        fd.append('firstName', document.getElementById('setFirstName').value);
        fd.append('lastName', document.getElementById('setLastName').value);
        fd.append('displayName', document.getElementById('setDisplayName').value);
        fd.append('channelUrl', document.getElementById('setChannelUrl').value);
        fd.append('trafficSource', document.getElementById('setTrafficSource').value);
        const res = await fetch('?api=update-profile', { method:'POST', body:fd });
        const data = await res.json();
        if (data.success) { toast('Profile saved!', 'success'); setTimeout(() => location.reload(), 800); }
        else { toast(data.error, 'error'); }
    } catch(err) { toast('Failed', 'error'); }
    btn.disabled = false; btn.innerHTML = '<i class="fa-solid fa-floppy-disk"></i> Save Profile';
}

// ===== CPM SETTINGS =====
async function handleSetCPM(e) {
    e.preventDefault();
    try {
        const fd = new FormData();
        fd.append('adminKey', document.getElementById('cpmAdminKey').value);
        fd.append('linkCPM', document.getElementById('cpmLinkInput').value);
        fd.append('videoCPM', document.getElementById('cpmVideoInput').value);
        const res = await fetch('?api=set-cpm', { method:'POST', body:fd });
        const data = await res.json();
        if (data.success) { toast('CPM rates updated!', 'success'); }
        else { toast(data.error, 'error'); }
    } catch(err) { toast('Failed', 'error'); }
}

// ===== DRAG & DROP =====
document.querySelectorAll('.file-drop').forEach(drop => {
    drop.addEventListener('dragover', e => { e.preventDefault(); drop.classList.add('dragover'); });
    drop.addEventListener('dragleave', () => drop.classList.remove('dragover'));
    drop.addEventListener('drop', e => {
        e.preventDefault(); drop.classList.remove('dragover');
        const input = drop.querySelector('input[type="file"]') || drop.parentElement.querySelector('input[type="file"]');
        if (input && e.dataTransfer.files.length) {
            input.files = e.dataTransfer.files;
            const labelId = drop.querySelector('p') ? drop.querySelector('p').id : null;
            if (labelId) handleFileSelect(input, labelId);
            if (input.id === 'videoInput') showVideoSize(input);
        }
    });
});

// ===== RESPONSIVE CHART GRID =====
function handleResize() {
    const cg = document.getElementById('chartsGrid');
    if (cg) cg.style.gridTemplateColumns = window.innerWidth < 768 ? '1fr' : '1fr 1fr';
    const wg = document.getElementById('withdrawalGrid');
    if (wg) wg.style.gridTemplateColumns = window.innerWidth < 768 ? '1fr' : '1fr 1fr';
    const sg = document.getElementById('supportGrid');
    if (sg) sg.style.gridTemplateColumns = window.innerWidth < 768 ? '1fr' : '1fr 1fr';
}
window.addEventListener('resize', handleResize);
handleResize();

// ===== INIT PAGE =====
const currentPage = '<?= $currentPage ?>';
document.addEventListener('DOMContentLoaded', () => {
    if (currentPage === 'dashboard') loadDashboard();
    if (currentPage === 'my-files') loadMyFiles();
    if (currentPage === 'withdrawal') loadWithdrawal();
    if (currentPage === 'referral') loadReferral();
    if (currentPage === 'support') loadSupport();
    // Pre-fill CPM form if on CPM page
    if (currentPage === 'cpm') {
        fetch('?api=dashboard').then(r=>r.json()).then(d => {
            if (d.cpm) {
                document.getElementById('cpmLinkInput').value = d.cpm.link;
                document.getElementById('cpmVideoInput').value = d.cpm.video;
            }
        });
    }
    // Auto-fill video name from file name
    const vi = document.getElementById('videoInput');
    if (vi) vi.addEventListener('change', function() {
        if (this.files && this.files[0] && !document.getElementById('videoFileNameInput').value) {
            document.getElementById('videoFileNameInput').value = this.files[0].name.replace(/\.[^.]+$/, '');
        }
    });
});
</script>
</body>
</html>
