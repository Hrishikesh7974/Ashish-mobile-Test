<?php
declare(strict_types=1);

// Start buffering before session headers; this project does not emit output before this point.
if (!ob_get_level()) { ob_start(); }

/*
- Standalone bootstrap: no config.php required.
- Shared settings and helper functions are embedded in each PHP entry point.
 */
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!defined('SHOP_NAME')) define('SHOP_NAME', 'Ashish Mobile');
if (!defined('SHOP_PHONE')) define('SHOP_PHONE', '9826520214');
if (!defined('SHOP_ADDRESS')) define('SHOP_ADDRESS', 'Main Road, near IDBI Bank, Saraipali, Chhattisgarh 493558');
if (!defined('DATA_FILE')) define('DATA_FILE', __DIR__ . '/data/products.json');
if (!defined('UPLOAD_DIR')) define('UPLOAD_DIR', __DIR__ . '/uploads/');

/* Google AI Studio (free tier) se mili Gemini API Key yahan paste karein */
if (!defined('GEMINI_API_KEY')) define('GEMINI_API_KEY', '');
if (!defined('GEMINI_MODEL')) define('GEMINI_MODEL', 'gemini-2.5-flash');

/* Change these credentials before publishing the website. */
if (!defined('ADMIN_USERNAME')) define('ADMIN_USERNAME', 'admin');
if (!defined('ADMIN_PASSWORD')) define('ADMIN_PASSWORD', '123');

if (!is_dir(__DIR__ . '/data')) {
    @mkdir(__DIR__ . '/data', 0775, true);
}
if (!is_dir(__DIR__ . '/uploads/products')) {
    @mkdir(__DIR__ . '/uploads/products', 0775, true);
}
if (!is_dir(__DIR__ . '/uploads/videos')) {
    @mkdir(__DIR__ . '/uploads/videos', 0775, true);
}
if (!is_dir(__DIR__ . '/uploads/tmp')) {
    @mkdir(__DIR__ . '/uploads/tmp', 0775, true);
}
if (!file_exists(DATA_FILE)) {
    @file_put_contents(DATA_FILE, "[]", LOCK_EX);
}

if (!function_exists('h')) {
    function h($value): string {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
if (!function_exists('products')) {
    function products(): array {
        if (!is_file(DATA_FILE) || !is_readable(DATA_FILE)) return [];
        $raw = file_get_contents(DATA_FILE);
        if ($raw === false || trim($raw) === '') return [];
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }
}
if (!function_exists('save_products')) {
    function save_products(array $items): bool {
        $dir = dirname(DATA_FILE);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) return false;
        $json = json_encode(array_values($items), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) return false;
        $tmp = DATA_FILE . '.tmp';
        if (file_put_contents($tmp, $json) === false) return false;
        return @rename($tmp, DATA_FILE) || (@copy($tmp, DATA_FILE) && @unlink($tmp));
    }
}
if (!function_exists('csrf_token')) {
    function csrf_token(): string {
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
        return (string)$_SESSION['csrf'];
    }
}
if (!function_exists('verify_csrf')) {
    function verify_csrf(): void {
        $sessionToken = (string)($_SESSION['csrf'] ?? '');
        $postedToken = (string)($_POST['csrf'] ?? '');
        if ($sessionToken === '' || $postedToken === '' || !hash_equals($sessionToken, $postedToken)) {
            http_response_code(419);
            exit('Invalid request token. Please go back and try again.');
        }
    }
}
if (!function_exists('admin_logged_in')) {
    function admin_logged_in(): bool {
        return !empty($_SESSION['admin_logged_in']);
    }
}
if (!function_exists('redirect')) {
    function redirect(string $url): never {
        header('Location: ' . $url);
        exit;
    }
}

// Helper to normalize single or multiple images on any product record
function get_product_images(array $product): array {
    $list = [];
    if (!empty($product['images']) && is_array($product['images'])) {
        foreach ($product['images'] as $img) {
            if (is_string($img) && trim($img) !== '') {
                $list[] = trim($img);
            }
        }
    }
    if (empty($list) && !empty($product['image']) && is_string($product['image'])) {
        $list[] = trim($product['image']);
    }
    return array_values(array_unique($list));
}

// Helper to check if a product is marked as Top Deal
function is_top_deal(array $product): bool {
    return !empty($product['top_deal']) && $product['top_deal'] !== '0' && $product['top_deal'] !== 'false';
}

// Helper to fetch remote JSON safely (cURL first, fallback to file_get_contents)
function admin_fetch_url(string $url): string {
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 6,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_USERAGENT => 'AshishMobileAdmin/1.0'
        ]);
        $res = curl_exec($ch);
        curl_close($ch);
        if (is_string($res) && $res !== '') return $res;
    }
    $ctx = stream_context_create([
        'http' => ['timeout' => 6, 'header' => "User-Agent: AshishMobileAdmin/1.0\r\n"],
        'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]
    ]);
    $res = @file_get_contents($url, false, $ctx);
    return is_string($res) ? $res : '';
}

// Helper to call Gemini API for full smart auto-fill
function admin_call_gemini_autofill(string $query, array $validBrands, array $validCategories, array $validConditions): ?array {
    $apiKey = defined('GEMINI_API_KEY') ? trim((string)GEMINI_API_KEY) : '';
    if ($apiKey === '') return null;

    $model = defined('GEMINI_MODEL') && trim((string)GEMINI_MODEL) !== ''
        ? trim((string)GEMINI_MODEL)
        : 'gemini-2.5-flash';

    $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/'
        . rawurlencode($model) . ':generateContent?key=' . rawurlencode($apiKey);

    $prompt = "You are a smartphone shop assistant in India for \"Ashish Mobile\".\n"
        . "Analyze this product entry: \"{$query}\"\n"
        . "Return ONLY a valid JSON object (no markdown fences, no extra text) with these exact keys:\n"
        . "{\n"
        . "  \"brand\": one of " . json_encode($validBrands) . ",\n"
        . "  \"category\": one of " . json_encode($validCategories) . ",\n"
        . "  \"model\": RAM & storage variant string (e.g. \"8GB / 128GB\" or \"256GB\"). If not in name, give the most common base variant,\n"
        . "  \"color\": colour from name if mentioned, otherwise the most popular colour for this phone (e.g. \"Black\", \"Blue\", \"Titanium\"),\n"
        . "  \"condition\": one of " . json_encode($validConditions) . " (use \"Second Hand\" if name mentions 2nd/used/old/refurbished, else \"New\"),\n"
        . "  \"price\": approximate Indian market price in INR as a plain number (no commas/symbols) or empty string if unknown,\n"
        . "  \"description\": crisp, attractive shop sales description with key specs (Display, Processor, Camera, Battery, Charging, 5G) in short bullet points separated by newlines, under 450 characters.\n"
        . "}";

    $payload = json_encode([
        'contents' => [
            ['parts' => [['text' => $prompt]]]
        ],
        'generationConfig' => [
            'temperature' => 0.2,
            'responseMimeType' => 'application/json'
        ]
    ]);

    if ($payload === false) return null;

    $raw = '';
    if (function_exists('curl_init')) {
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => false
        ]);
        $res = curl_exec($ch);
        curl_close($ch);
        if (is_string($res)) $raw = $res;
    } else {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => "Content-Type: application/json\r\n",
                'content' => $payload,
                'timeout' => 15
            ],
            'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]
        ]);
        $res = @file_get_contents($endpoint, false, $ctx);
        if (is_string($res)) $raw = $res;
    }

    if ($raw === '') return null;

    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) return null;

    $text = (string)($decoded['candidates'][0]['content']['parts'][0]['text'] ?? '');
    if (trim($text) === '') return null;

    $text = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($text));
    $data = json_decode((string)$text, true);
    if (!is_array($data)) return null;

    $brand = trim((string)($data['brand'] ?? ''));
    if (!in_array($brand, $validBrands, true)) $brand = '';

    $category = trim((string)($data['category'] ?? 'Smartphones'));
    if (!in_array($category, $validCategories, true)) $category = 'Smartphones';

    $condition = trim((string)($data['condition'] ?? 'New'));
    if (!in_array($condition, $validConditions, true)) $condition = 'New';

    $priceVal = $data['price'] ?? '';
    $price = '';
    if (is_numeric($priceVal) && (float)$priceVal > 0) {
        $price = (string)round((float)$priceVal);
    } elseif (is_string($priceVal)) {
        $digits = preg_replace('/[^0-9.]/', '', $priceVal);
        if ($digits !== '' && is_numeric($digits) && (float)$digits > 0) {
            $price = (string)round((float)$digits);
        }
    }

    return [
        'brand' => $brand,
        'category' => $category,
        'model' => trim((string)($data['model'] ?? '')),
        'color' => trim((string)($data['color'] ?? '')),
        'condition' => $condition,
        'price' => $price,
        'description' => trim((string)($data['description'] ?? ''))
    ];
}

// Confirm session
if (session_status() !== PHP_SESSION_ACTIVE) {
    die('Session is not active. Check config.php for BOM or output.');
}

// Redirect helper
function admin_redirect(string $url): void {
    header('Location: ' . $url);
    exit;
}

// Create upload directories
foreach ([__DIR__ . '/uploads/products/', __DIR__ . '/uploads/videos/', __DIR__ . '/uploads/tmp/'] as $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
}

$error = '';
$message = '';

// LOGOUT
if (isset($_GET['logout'])) {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
    admin_redirect('admin.php');
}

// LOGIN
if (
    !admin_logged_in() &&
    $_SERVER['REQUEST_METHOD'] === 'POST' &&
    ($_POST['action'] ?? '') === 'login'
) {
    $username = (string)($_POST['username'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    if (
        hash_equals(ADMIN_USERNAME, $username) &&
        hash_equals(ADMIN_PASSWORD, $password)
    ) {
        session_regenerate_id(true);
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        admin_redirect('admin.php');
    }

    $error = 'Incorrect username or password.';
}

// LOGIN PAGE
if (!admin_logged_in()):
    if (in_array(($_POST['action'] ?? ''), ['upload_single', 'upload_video', 'autofill_product'], true)) {
        while (ob_get_level()) { ob_end_clean(); }
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => 'Not logged in. Please refresh and login again.']);
        exit;
    }
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Admin Login | Ashish Mobile</title>
<style>
*{box-sizing:border-box}
body{
    margin:0;
    min-height:100vh;
    display:grid;
    place-items:center;
    background:#111827;
    font-family:Arial,sans-serif;
}
.login{
    background:white;
    padding:28px;
    width:min(370px,90%);
    border-radius:16px;
}
input,button{
    width:100%;
    padding:13px;
    margin:9px 0;
    border:1px solid #ddd;
    border-radius:8px;
}
button{
    background:#e11d2e;
    color:white;
    border:0;
    font-weight:bold;
    cursor:pointer;
}
.error{color:#dc2626}
</style>
</head>
<body>
<form method="post" class="login">
<h2>Ashish Mobile</h2>
<p>Admin Login</p>
<?php if ($error): ?>
<p class="error"><?= h($error) ?></p>
<?php endif; ?>
<input type="hidden" name="action" value="login">
<input name="username" placeholder="Username" required autocomplete="username">
<input type="password" name="password" placeholder="Password" required autocomplete="current-password">
<button type="submit">Login</button>
<a href="index.php">Back to Website</a>
</form>
</body>
</html>
<?php
exit;
endif;

// CSRF VERIFICATION
function admin_verify_csrf(): void {
    $token = (string)($_POST['csrf'] ?? '');
    $sessionToken = (string)($_SESSION['csrf'] ?? '');

    if (
        $token === '' ||
        $sessionToken === '' ||
        !hash_equals($sessionToken, $token)
    ) {
        http_response_code(419);
        exit('Security error: Invalid CSRF token. Refresh the page.');
    }
}

// VALIDATE SAFE IMAGE PATH
function admin_is_valid_image_path($image): bool {
    return is_string($image) &&
        preg_match('#^uploads/(?:products/)?[a-zA-Z0-9_-]+\.(jpg|jpeg|png|webp)$#i', $image) === 1;
}

// VALIDATE SAFE VIDEO PATH
function admin_is_valid_video_path($video): bool {
    return is_string($video) &&
        preg_match('#^uploads/videos/[a-zA-Z0-9_-]+\.(mp4|webm|mov)$#i', $video) === 1;
}

// DELETE SINGLE IMAGE FILE
function admin_delete_image($image): void {
    if (!admin_is_valid_image_path($image)) {
        return;
    }
    $path = __DIR__ . '/' . $image;
    if (is_file($path)) {
        @unlink($path);
    }
}

// DELETE SINGLE VIDEO FILE
function admin_delete_video($video): void {
    if (!admin_is_valid_video_path($video)) {
        return;
    }
    $path = __DIR__ . '/' . $video;
    if (is_file($path)) {
        @unlink($path);
    }
}

// SAVE SINGLE BASE64 DATA URL (HIGH RESOLUTION SUPPORT)
function admin_save_single_data_url(string $dataUrl): array {
    if (trim($dataUrl) === '') {
        return ['ok' => false, 'error' => 'Empty image data received.'];
    }

    if (strlen($dataUrl) > 15 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Image is too large (max 10MB).'];
    }

    if (!preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $matches)) {
        return ['ok' => false, 'error' => 'Choose valid JPG, PNG or WEBP images only.'];
    }

    $bytes = base64_decode($matches[2], true);
    if ($bytes === false || strlen($bytes) > 10 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Maximum size per image is 10MB.'];
    }

    $imageInfo = @getimagesizefromstring($bytes);
    if (!$imageInfo || empty($imageInfo['mime'])) {
        return ['ok' => false, 'error' => 'Selected file is not a valid image.'];
    }

    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (string)$imageInfo['mime'];
    if (!isset($extensions[$mime])) {
        return ['ok' => false, 'error' => 'Only JPG, PNG and WEBP images are allowed.'];
    }

    $dir = __DIR__ . '/uploads/products/';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        return ['ok' => false, 'error' => 'Cannot create uploads/products folder.'];
    }
    if (!is_writable($dir)) {
        return ['ok' => false, 'error' => 'uploads/products folder is not writable.'];
    }

    try {
        $filename = bin2hex(random_bytes(12)) . '.' . $extensions[$mime];
    } catch (Throwable $e) {
        return ['ok' => false, 'error' => 'Could not create image filename.'];
    }

    if (@file_put_contents($dir . $filename, $bytes, LOCK_EX) === false) {
        return ['ok' => false, 'error' => 'Could not save image. Check uploads folder permissions.'];
    }

    return ['ok' => true, 'image' => 'uploads/products/' . $filename];
}

// BRANDS, CATEGORIES & CONDITIONS
$brands = [
    'Apple','Samsung','Vivo','OPPO','Xiaomi','Redmi',
    'Realme','OnePlus','Motorola','iQOO','POCO',
    'Nothing','Infinix','Tecno','Nokia','Other'
];

$categories = [
    'Smartphones','iPhone','Android Phones',
    'Keypad Phones','Second Hand','Accessories','Tablets'
];

$conditions = ['New', 'Second Hand', 'Super Mint', 'Good'];

// AJAX AUTO-FILL PRODUCT DETAILS (GEMINI AI FIRST, SMART FALLBACK)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'autofill_product') {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');

    $token = (string)($_POST['csrf'] ?? '');
    $sessionToken = (string)($_SESSION['csrf'] ?? '');
    if ($token === '' || $sessionToken === '' || !hash_equals($sessionToken, $token)) {
        http_response_code(419);
        echo json_encode(['ok' => false, 'error' => 'Session expired. Refresh the page.']);
        exit;
    }

    $query = trim((string)($_POST['query'] ?? ''));
    if ($query === '') {
        echo json_encode(['ok' => false, 'error' => 'Pehle mobile ka naam likhein.']);
        exit;
    }

    $aiResult = admin_call_gemini_autofill($query, $brands, $categories, $conditions);
    if ($aiResult !== null) {
        echo json_encode(array_merge(['ok' => true, 'source' => 'ai'], $aiResult));
        exit;
    }

    $qLower = strtolower($query);

    $brandMap = [
        'Apple' => ['iphone', 'apple', 'ipad'],
        'Samsung' => ['samsung', 'galaxy'],
        'Vivo' => ['vivo'],
        'OPPO' => ['oppo', 'reno', 'find x'],
        'Redmi' => ['redmi'],
        'Xiaomi' => ['xiaomi', 'mi '],
        'Realme' => ['realme', 'narzo'],
        'OnePlus' => ['oneplus', 'one plus', 'nord'],
        'Motorola' => ['motorola', 'moto '],
        'iQOO' => ['iqoo'],
        'POCO' => ['poco'],
        'Nothing' => ['nothing', 'cmf'],
        'Infinix' => ['infinix'],
        'Tecno' => ['tecno'],
        'Nokia' => ['nokia']
    ];
    $detectedBrand = '';
    foreach ($brandMap as $bName => $keywords) {
        foreach ($keywords as $kw) {
            if (strpos($qLower, $kw) !== false) {
                $detectedBrand = $bName;
                break 2;
            }
        }
    }

    $detectedCategory = 'Smartphones';
    if ($detectedBrand === 'Apple' && strpos($qLower, 'ipad') === false) {
        $detectedCategory = 'iPhone';
    } elseif (strpos($qLower, 'pad') !== false || strpos($qLower, 'tab') !== false) {
        $detectedCategory = 'Tablets';
    } elseif (strpos($qLower, 'keypad') !== false || strpos($qLower, 'nokia 105') !== false || strpos($qLower, 'guru') !== false) {
        $detectedCategory = 'Keypad Phones';
    } elseif ($detectedBrand !== '') {
        $detectedCategory = 'Android Phones';
    }

    $detectedCondition = 'New';
    if (preg_match('/\b(2nd|second\s*hand|used|old|refurb|refurbished)\b/i', $query)) {
        $detectedCondition = 'Second Hand';
    }

    $detectedColor = '';
    $colorList = ['Titanium', 'Black', 'Blue', 'White', 'Silver', 'Gold', 'Green', 'Purple', 'Red', 'Pink', 'Grey', 'Gray', 'Yellow'];
    foreach ($colorList as $col) {
        if (stripos($query, $col) !== false) {
            $detectedColor = $col;
            break;
        }
    }

    $detectedModel = '';
    $ramMatches = [];
    if (preg_match('/\b(\d{1,2}\s*GB\s*(?:RAM)?)\b/i', $query, $ramMatches)) {
        $detectedModel = trim($ramMatches[1]);
    }
    $romMatches = [];
    if (preg_match('/\b(32|64|128|256|512|1024)\s*GB\b|\b(1\s*TB)\b/i', $query, $romMatches)) {
        $romText = trim($romMatches[0]);
        if ($detectedModel !== '' && stripos($detectedModel, $romText) === false) {
            $detectedModel .= ', ' . $romText;
        } elseif ($detectedModel === '') {
            $detectedModel = $romText;
        }
    }

    $description = '';
    $wikiTitle = str_replace(' ', '_', $query);
    $wikiRaw = admin_fetch_url('https://en.wikipedia.org/api/rest_v1/page/summary/' . rawurlencode($wikiTitle));
    if ($wikiRaw !== '') {
        $wikiJson = json_decode($wikiRaw, true);
        if (is_array($wikiJson) && !empty($wikiJson['extract']) && ($wikiJson['type'] ?? '') !== 'disambiguation') {
            $description = trim(strip_tags((string)$wikiJson['extract']));
        }
    }

    if ($description === '') {
        $ddgRaw = admin_fetch_url('https://api.duckduckgo.com/?q=' . urlencode($query . ' smartphone') . '&format=json&no_html=1&skip_disambig=1');
        if ($ddgRaw !== '') {
            $ddgJson = json_decode($ddgRaw, true);
            if (is_array($ddgJson) && !empty($ddgJson['AbstractText'])) {
                $description = trim((string)$ddgJson['AbstractText']);
            }
        }
    }

    if (strlen($description) > 360) {
        $description = substr($description, 0, 357) . '...';
    }

    $source = $description !== '' ? 'online' : 'smart';
    if ($description === '') {
        $label = trim(($detectedBrand ? $detectedBrand . ' ' : '') . $query);
        $description = $label . ' smartphone available at ' . SHOP_NAME . '. Original bill & warranty check ke liye contact karein.';
    }

    echo json_encode([
        'ok' => true,
        'brand' => $detectedBrand,
        'category' => $detectedCategory,
        'model' => $detectedModel,
        'color' => $detectedColor,
        'condition' => $detectedCondition,
        'price' => '',
        'description' => $description,
        'source' => $source
    ]);
    exit;
}

// AJAX SINGLE IMAGE UPLOAD ENDPOINT
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_single') {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');

    $token = (string)($_POST['csrf'] ?? '');
    $sessionToken = (string)($_SESSION['csrf'] ?? '');
    if ($token === '' || $sessionToken === '' || !hash_equals($sessionToken, $token)) {
        http_response_code(419);
        echo json_encode(['ok' => false, 'error' => 'Session expired. Please refresh the page.']);
        exit;
    }

    $res = admin_save_single_data_url((string)($_POST['image_data'] ?? ''));
    echo json_encode($res);
    exit;
}

// AJAX VIDEO UPLOAD ENDPOINT (MULTIPART BINARY)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload_video') {
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');

    $token = (string)($_POST['csrf'] ?? '');
    $sessionToken = (string)($_SESSION['csrf'] ?? '');
    if ($token === '' || $sessionToken === '' || !hash_equals($sessionToken, $token)) {
        http_response_code(419);
        echo json_encode(['ok' => false, 'error' => 'Session expired. Please refresh the page.']);
        exit;
    }

    if (empty($_FILES['video_file']) || !is_array($_FILES['video_file'])) {
        echo json_encode(['ok' => false, 'error' => 'No video file received.']);
        exit;
    }

    $file = $_FILES['video_file'];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        echo json_encode(['ok' => false, 'error' => 'Video upload failed (file size server limit se bada ho sakta hai).']);
        exit;
    }

    $maxBytes = 100 * 1024 * 1024; // 100MB
    if (($file['size'] ?? 0) > $maxBytes) {
        echo json_encode(['ok' => false, 'error' => 'Video size maximum 100MB hona chahiye.']);
        exit;
    }

    $ext = strtolower(pathinfo((string)($file['name'] ?? ''), PATHINFO_EXTENSION));
    $allowedExts = ['mp4', 'webm', 'mov'];
    if (!in_array($ext, $allowedExts, true)) {
        echo json_encode(['ok' => false, 'error' => 'Only MP4, WEBM or MOV videos are allowed.']);
        exit;
    }

    $dir = __DIR__ . '/uploads/videos/';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
        echo json_encode(['ok' => false, 'error' => 'Cannot create uploads/videos folder.']);
        exit;
    }
    if (!is_writable($dir)) {
        echo json_encode(['ok' => false, 'error' => 'uploads/videos folder is not writable.']);
        exit;
    }

    try {
        $filename = bin2hex(random_bytes(12)) . '.' . $ext;
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'error' => 'Could not generate video filename.']);
        exit;
    }

    if (!@move_uploaded_file((string)$file['tmp_name'], $dir . $filename)) {
        echo json_encode(['ok' => false, 'error' => 'Could not save video. Check folder permissions.']);
        exit;
    }

    echo json_encode(['ok' => true, 'video' => 'uploads/videos/' . $filename]);
    exit;
}

// LOAD PRODUCTS
$items = products();
if (!is_array($items)) {
    $items = [];
}

// HANDLE STANDARD POST ACTIONS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    admin_verify_csrf();
    $action = $_POST['action'] ?? '';

    // DELETE PRODUCT
    if ($action === 'delete') {
        $id = (string)($_POST['id'] ?? '');
        $newItems = $items;
        $deletedImages = [];
        $deletedVideo = '';

        foreach ($newItems as $i => $p) {
            if ((string)($p['id'] ?? '') === $id) {
                $deletedImages = get_product_images($p);
                $deletedVideo = (string)($p['video'] ?? '');
                unset($newItems[$i]);
                break;
            }
        }

        if (save_products(array_values($newItems))) {
            foreach ($deletedImages as $img) {
                admin_delete_image($img);
            }
            if ($deletedVideo !== '') {
                admin_delete_video($deletedVideo);
            }
            admin_redirect('admin.php?msg=deleted');
        }

        $message = 'Unable to delete product.';
    }

    // TOGGLE STOCK
    elseif ($action === 'toggle') {
        $id = (string)($_POST['id'] ?? '');

        foreach ($items as &$p) {
            if ((string)($p['id'] ?? '') === $id) {
                $p['status'] =
                    ($p['status'] ?? 'Available') === 'Sold'
                    ? 'Available'
                    : 'Sold';
                break;
            }
        }
        unset($p);

        if (save_products(array_values($items))) {
            admin_redirect('admin.php?msg=updated');
        }

        $message = 'Unable to update stock.';
    }

    // TOGGLE TOP DEAL (MAX 3 ALLOWED)
    elseif ($action === 'toggle_top_deal') {
        $id = (string)($_POST['id'] ?? '');
        $currentTopCount = count(array_filter($items, fn($item) => is_top_deal($item) && (string)($item['id'] ?? '') !== $id));
        $limitExceeded = false;

        foreach ($items as &$p) {
            if ((string)($p['id'] ?? '') === $id) {
                $currentlyTop = is_top_deal($p);
                if (!$currentlyTop && $currentTopCount >= 3) {
                    $limitExceeded = true;
                } else {
                    $p['top_deal'] = !$currentlyTop;
                }
                break;
            }
        }
        unset($p);

        if ($limitExceeded) {
            $message = 'Maximum 3 Top Deals allowed! Pehle kisi ek purane Top Deal ko hatayein.';
        } elseif (save_products(array_values($items))) {
            admin_redirect('admin.php?msg=topdeal');
        } else {
            $message = 'Unable to update Top Deal.';
        }
    }

    // SAVE PRODUCT
    elseif ($action === 'save') {
        $id = trim((string)($_POST['id'] ?? ''));
        $name = trim((string)($_POST['name'] ?? ''));
        $brand = trim((string)($_POST['brand'] ?? ''));
        $model = trim((string)($_POST['model'] ?? ''));
        $color = trim((string)($_POST['color'] ?? ''));
        $category = trim((string)($_POST['category'] ?? 'Smartphones'));
        $condition = trim((string)($_POST['condition'] ?? 'New'));
        $price = trim((string)($_POST['price'] ?? ''));

        $status = ($_POST['status'] ?? 'Available') === 'Sold'
            ? 'Sold'
            : 'Available';

        $topDeal = !empty($_POST['top_deal']);
        $description = trim((string)($_POST['description'] ?? ''));

        $otherTopCount = count(array_filter($items, function ($p) use ($id) {
            return is_top_deal($p) && ($id === '' || (string)($p['id'] ?? '') !== $id);
        }));

        if ($name === '' || $brand === '') {
            $message = 'Product name and brand are required.';
        } elseif (
            $price !== '' &&
            (!is_numeric($price) || (float)$price < 0)
        ) {
            $message = 'Enter a valid price.';
        } elseif ($topDeal && $otherTopCount >= 3) {
            $message = 'Maximum 3 Top Deals allowed! Pehle kisi ek purane Top Deal ko untick karein.';
        } else {
            $oldImages = [];
            $oldVideo = '';
            $foundIndex = null;
            $existingProduct = [];

            foreach ($items as $i => $p) {
                if ($id !== '' && (string)($p['id'] ?? '') === $id) {
                    $oldImages = get_product_images($p);
                    $oldVideo = (string)($p['video'] ?? '');
                    $existingProduct = $p;
                    $foundIndex = $i;
                    break;
                }
            }

            $postedKeep = isset($_POST['keep_images']) && is_array($_POST['keep_images'])
                ? $_POST['keep_images']
                : [];
            $keptImages = array_values(array_intersect($oldImages, $postedKeep));

            $uploadedJson = trim((string)($_POST['uploaded_images'] ?? ''));
            $uploadedPaths = [];
            if ($uploadedJson !== '') {
                $decoded = json_decode($uploadedJson, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $path) {
                        if (admin_is_valid_image_path($path) && is_file(__DIR__ . '/' . $path)) {
                            $uploadedPaths[] = $path;
                        }
                    }
                }
            }

            $finalImages = array_slice(array_values(array_unique(array_merge($keptImages, $uploadedPaths))), 0, 8);

            // Resolve Video
            $keepVideo = trim((string)($_POST['keep_video'] ?? ''));
            $uploadedVideo = trim((string)($_POST['uploaded_video'] ?? ''));
            $finalVideo = '';
            if ($uploadedVideo !== '' && admin_is_valid_video_path($uploadedVideo) && is_file(__DIR__ . '/' . $uploadedVideo)) {
                $finalVideo = $uploadedVideo;
            } elseif ($keepVideo !== '' && $keepVideo === $oldVideo && admin_is_valid_video_path($keepVideo)) {
                $finalVideo = $keepVideo;
            }

            try {
                $productId = $id !== ''
                    ? $id
                    : bin2hex(random_bytes(8));
            } catch (Throwable $e) {
                $message = 'Unable to generate product ID.';
                $productId = '';
            }

            if ($productId !== '') {
                $primaryImage = $finalImages[0] ?? '';

                $product = array_merge($existingProduct, [
                    'id' => $productId,
                    'name' => $name,
                    'brand' => $brand,
                    'model' => $model,
                    'color' => $color,
                    'category' => $category,
                    'condition' => $condition,
                    'price' => $price !== '' ? (float)$price : '',
                    'status' => $status,
                    'top_deal' => $topDeal,
                    'description' => $description,
                    'image' => $primaryImage,
                    'images' => $finalImages,
                    'video' => $finalVideo
                ]);

                $newItems = $items;
                if ($foundIndex !== null) {
                    $newItems[$foundIndex] = $product;
                } else {
                    $newItems[] = $product;
                }

                if (save_products(array_values($newItems))) {
                    foreach ($oldImages as $oldImg) {
                        if (!in_array($oldImg, $finalImages, true)) {
                            admin_delete_image($oldImg);
                        }
                    }
                    if ($oldVideo !== '' && $oldVideo !== $finalVideo) {
                        admin_delete_video($oldVideo);
                    }
                    admin_redirect('admin.php?msg=saved');
                } else {
                    foreach ($uploadedPaths as $newImg) {
                        admin_delete_image($newImg);
                    }
                    if ($uploadedVideo !== '') {
                        admin_delete_video($uploadedVideo);
                    }
                    $message = 'Unable to save products. Check data folder permissions.';
                }
            }
        }
    }
}

// SUCCESS MESSAGES
if (isset($_GET['msg'])) {
    $messages = [
        'saved' => 'Product saved successfully!',
        'deleted' => 'Product deleted successfully!',
        'updated' => 'Stock updated successfully!',
        'topdeal' => 'Top 3 Hero Deals updated successfully!'
    ];
    $message = $messages[$_GET['msg']] ?? '';
}

// RELOAD PRODUCTS
$items = products();
if (!is_array($items)) {
    $items = [];
}

$topDealsCount = count(array_filter($items, fn($p) => is_top_deal($p)));

// EDIT PRODUCT
$edit = null;
$editImages = [];
$editVideo = '';
if (isset($_GET['edit'])) {
    foreach ($items as $p) {
        if ((string)($p['id'] ?? '') === (string)$_GET['edit']) {
            $edit = $p;
            $editImages = get_product_images($p);
            $editVideo = (string)($p['video'] ?? '');
            break;
        }
    }
}

// Prepare lightweight array for instant live search & pagination in JS
$jsProducts = [];
foreach ($items as $p) {
    $jsProducts[] = [
        'id' => (string)($p['id'] ?? ''),
        'name' => (string)($p['name'] ?? ''),
        'brand' => (string)($p['brand'] ?? ''),
        'category' => (string)($p['category'] ?? ''),
        'model' => (string)($p['model'] ?? ''),
        'color' => (string)($p['color'] ?? ''),
        'condition' => (string)($p['condition'] ?? ''),
        'price' => isset($p['price']) && $p['price'] !== '' ? (float)$p['price'] : '',
        'status' => (string)($p['status'] ?? 'Available'),
        'top_deal' => is_top_deal($p),
        'photo_count' => count(get_product_images($p)),
        'has_video' => !empty($p['video'])
    ];
}

$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Ashish Mobile Admin</title>

<style>
*{box-sizing:border-box}
body{
    margin:0;
    background:#f3f5f9;
    font-family:Arial,sans-serif;
    color:#172033;
}
.bar{
    background:#111827;
    color:white;
    padding:16px 5%;
    display:flex;
    justify-content:space-between;
    gap:12px;
    flex-wrap:wrap;
}
.bar a{color:white;text-decoration:none}
.wrap{
    max-width:1100px;
    margin:25px auto;
    padding:0 15px;
}
.panel{
    background:white;
    border-radius:13px;
    padding:20px;
    margin-bottom:20px;
    box-shadow:0 4px 15px #00000008;
}
h2{margin-top:0}
.formgrid{
    display:grid;
    grid-template-columns:repeat(2,1fr);
    gap:12px;
}
input,select,textarea{
    width:100%;
    padding:12px;
    border:1px solid #d8dee9;
    border-radius:8px;
    margin-top:6px;
}
textarea{min-height:110px}
.autofill-row{
    display:flex;
    gap:8px;
    margin-top:6px;
}
.autofill-row input{margin-top:0;flex:1}
.autofill-btn{
    white-space:nowrap;
    padding:0 16px;
    background:#315efb;
    color:#fff;
    border:0;
    border-radius:8px;
    font-weight:bold;
    cursor:pointer;
}
.autofill-btn:disabled{opacity:.6;cursor:not-allowed}
.chips{
    display:flex;
    flex-wrap:wrap;
    gap:6px;
    margin-top:7px;
}
.chip{
    background:#f1f5f9;
    color:#334155;
    border:1px solid #cbd5e1;
    border-radius:16px;
    padding:4px 10px;
    font-size:12px;
    cursor:pointer;
}
.chip:hover{
    background:#e0e7ff;
    border-color:#93c5fd;
    color:#1d4ed8;
}
.top-deal-check{
    grid-column:1 / -1;
    display:flex;
    align-items:center;
    gap:10px;
    background:#f8faff;
    border:1px solid #dbe4ff;
    padding:12px 14px;
    border-radius:10px;
    cursor:pointer;
    font-weight:bold;
    color:#1e293b;
}
.top-deal-check input[type="checkbox"]{
    width:18px;
    height:18px;
    margin:0;
    accent-color:#315efb;
    cursor:pointer;
}
.top-deal-check small{
    font-weight:normal;
    margin-left:auto;
}
.condition-group{
    display:flex;
    flex-wrap:wrap;
    gap:10px;
    margin-top:6px;
}
.condition-option{
    display:flex;
    align-items:center;
    gap:7px;
    background:#f1f5f9;
    border:1px solid #cbd5e1;
    border-radius:10px;
    padding:9px 14px;
    font-size:13px;
    font-weight:bold;
    color:#334155;
    cursor:pointer;
}
.condition-option input[type="radio"]{
    width:17px;
    height:17px;
    margin:0;
    accent-color:#315efb;
    cursor:pointer;
}
.btn{
    display:inline-block;
    padding:10px 14px;
    background:#e11d2e;
    color:white;
    border:0;
    border-radius:8px;
    cursor:pointer;
    font-weight:bold;
    text-decoration:none;
}
.btn:disabled{
    opacity:0.6;
    cursor:not-allowed;
}
.secondary{background:#475569}
.danger{background:#991b1b}
.top-btn{background:#e2e8f0;color:#334155}
.top-btn.is-top{background:#f59e0b;color:#fff}
.actions{
    display:flex;
    gap:7px;
    flex-wrap:wrap;
}
.actions form{margin:0}
.list-toolbar{
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:12px;
    flex-wrap:wrap;
    margin-bottom:14px;
}
.search-box{
    display:flex;
    gap:8px;
    flex:1;
    max-width:460px;
}
.search-box input{
    margin-top:0;
    padding:10px 12px;
}
.search-box .btn{
    padding:10px 14px;
    white-space:nowrap;
}
.pagination{
    display:flex;
    flex-wrap:wrap;
    gap:6px;
    align-items:center;
    justify-content:center;
    margin-top:16px;
}
.page-btn{
    display:inline-block;
    padding:8px 13px;
    border-radius:8px;
    border:1px solid #d8dee9;
    background:#fff;
    color:#172033;
    text-decoration:none;
    font-weight:bold;
    font-size:14px;
    cursor:pointer;
}
.page-btn:hover:not(:disabled){
    background:#f1f5f9;
}
.page-btn.active{
    background:#315efb;
    border-color:#315efb;
    color:#fff;
}
.page-btn:disabled{
    opacity:.45;
    cursor:not-allowed;
}
.tablewrap{overflow:auto}
table{
    width:100%;
    border-collapse:collapse;
    min-width:650px;
}
td,th{
    text-align:left;
    padding:12px;
    border-bottom:1px solid #eee;
}
small{color:#64748b}
.msg{
    background:#dcfce7;
    color:#166534;
    padding:12px;
    border-radius:8px;
}
.err{
    background:#fee2e2;
    color:#991b1b;
    padding:12px;
    border-radius:8px;
}
.preview-grid{
    display:flex;
    flex-wrap:wrap;
    gap:10px;
    margin-top:10px;
}
.preview-box{
    position:relative;
    width:92px;
    height:92px;
    border:1px solid #d8dee9;
    border-radius:10px;
    background:#f8fafc;
    padding:6px;
    display:flex;
    align-items:center;
    justify-content:center;
}
.preview-box img{
    width:100%;
    height:100%;
    object-fit:contain;
}
.video-preview-box{
    position:relative;
    width:200px;
    max-width:100%;
    border:1px solid #d8dee9;
    border-radius:10px;
    background:#000;
    padding:4px;
    margin-top:10px;
}
.video-preview-box video{
    width:100%;
    max-height:140px;
    border-radius:6px;
    display:block;
}
.remove-img{
    position:absolute;
    top:-7px;
    right:-7px;
    width:22px;
    height:22px;
    border-radius:50%;
    border:0;
    background:#dc2626;
    color:#fff;
    font-size:13px;
    font-weight:bold;
    line-height:1;
    cursor:pointer;
    padding:0;
}
.photo-badge{
    display:inline-block;
    background:#eef2ff;
    color:#315efb;
    font-size:11px;
    font-weight:bold;
    padding:2px 7px;
    border-radius:12px;
    margin-left:5px;
}
.video-badge{
    display:inline-block;
    background:#f3e8ff;
    color:#7e22ce;
    font-size:11px;
    font-weight:bold;
    padding:2px 7px;
    border-radius:12px;
    margin-left:5px;
}
.deal-badge{
    display:inline-block;
    background:#fef3c7;
    color:#b45309;
    font-size:11px;
    font-weight:bold;
    padding:2px 8px;
    border-radius:12px;
    margin-left:5px;
}
@media(max-width:600px){
    .formgrid{grid-template-columns:1fr}
    .bar{padding:15px}
    .panel{padding:15px}
    .top-deal-check{flex-wrap:wrap}
    .top-deal-check small{margin-left:28px;width:100%}
    .autofill-row{flex-direction:column}
    .autofill-btn{padding:11px}
    .search-box{max-width:100%;width:100%}
}
</style>
</head>

<body>

<div class="bar">
<strong>ASHISH MOBILE · ADMIN PANEL</strong>
<span>
<a href="index.php">View Website</a>
&nbsp; | &nbsp;
<a href="admin.php?logout=1">Logout</a>
</span>
</div>

<div class="wrap">

<?php if ($message): ?>
<p class="<?= strpos($message, 'successfully') !== false ? 'msg' : 'err' ?>">
<?= h($message) ?>
</p>
<?php endif; ?>

<section class="panel">

<h2><?= $edit ? 'Edit Product' : 'Add New Product' ?></h2>

<form method="post" id="productForm">

<input type="hidden" name="csrf" id="csrfToken" value="<?= h($csrf) ?>">
<input type="hidden" name="action" value="save">
<input type="hidden" name="id" value="<?= h($edit['id'] ?? '') ?>">
<input type="hidden" name="uploaded_images" id="uploadedImages" value="">
<input type="hidden" name="uploaded_video" id="uploadedVideo" value="">

<div class="formgrid">

<label style="grid-column:1 / -1;">
Product Name *
<div class="autofill-row">
<input name="name" id="productName" required
value="<?= h($edit['name'] ?? '') ?>"
placeholder="Jaise: iPhone 15, Samsung S24 Ultra, Nord CE 4">
<button type="button" class="autofill-btn" id="autoFillBtn">✨ AI Auto-Fill</button>
</div>
<small id="autoFillStatus" style="display:block;margin-top:5px;color:#315efb;font-weight:bold;"></small>
</label>

<label>
Brand *
<select name="brand" id="productBrand" required>
<option value="">Select Brand</option>
<?php foreach ($brands as $b): ?>
<option value="<?= h($b) ?>"
<?= ($edit['brand'] ?? '') === $b ? 'selected' : '' ?>>
<?= h($b) ?>
</option>
<?php endforeach; ?>
</select>
</label>

<label>
Category
<select name="category" id="productCategory">
<?php foreach ($categories as $c): ?>
<option value="<?= h($c) ?>"
<?= ($edit['category'] ?? 'Smartphones') === $c ? 'selected' : '' ?>>
<?= h($c) ?>
</option>
<?php endforeach; ?>
</select>
</label>

<label>
Model / Variant
<input name="model" id="productModel"
value="<?= h($edit['model'] ?? '') ?>"
placeholder="128GB, 8GB RAM">
<div class="chips" data-target="productModel">
<span class="chip">4GB / 64GB</span>
<span class="chip">6GB / 128GB</span>
<span class="chip">8GB / 128GB</span>
<span class="chip">8GB / 256GB</span>
<span class="chip">12GB / 256GB</span>
<span class="chip">12GB / 512GB</span>
</div>
</label>

<label>
Product Colour
<input name="color" id="productColor" value="<?= h($edit['color'] ?? '') ?>" placeholder="Black, Blue, Silver, etc.">
<div class="chips" data-target="productColor">
<span class="chip">Black</span>
<span class="chip">Blue</span>
<span class="chip">White</span>
<span class="chip">Silver</span>
<span class="chip">Gold</span>
<span class="chip">Titanium</span>
<span class="chip">Green</span>
</div>
</label>

<label>
Price (₹)
<input type="number" min="0" step="0.01"
name="price" id="productPrice"
value="<?= h($edit['price'] ?? '') ?>">
</label>

<label>
Stock Status
<select name="status">
<option value="Available"
<?= ($edit['status'] ?? 'Available') === 'Available' ? 'selected' : '' ?>>
Available
</option>
<option value="Sold"
<?= ($edit['status'] ?? '') === 'Sold' ? 'selected' : '' ?>>
Sold
</option>
</select>
</label>

<div style="grid-column:1 / -1;">
<label><strong>Condition</strong></label>
<div class="condition-group">
<?php
$selectedCondition = $edit['condition'] ?? 'New';
foreach ($conditions as $cond):
?>
<label class="condition-option">
<input type="radio" name="condition" value="<?= h($cond) ?>" <?= $selectedCondition === $cond ? 'checked' : '' ?>>
<span><?= h($cond) ?></span>
</label>
<?php endforeach; ?>
</div>
</div>

<label class="top-deal-check">
<input type="checkbox" name="top_deal" value="1"
<?= ($edit && is_top_deal($edit)) ? 'checked' : '' ?>>
<span>Show in Top 3 Hero Deals ⭐</span>
<small>(<?= $topDealsCount ?>/3 selected for Home Slider)</small>
</label>

<label>
Product Photos (1 or more · JPG/PNG/WEBP)
<input type="file" id="productImages" accept="image/jpeg,image/png,image/webp" multiple>
<small>Select 1 or up to 8 photos. High resolution preserved.</small>
<p id="imageStatus" aria-live="polite" style="margin:6px 0 0;font-size:13px;color:#315efb;font-weight:bold;"></p>
<div id="newPreviewGrid" class="preview-grid"></div>
</label>

<label>
Product Video (Optional · MP4/WEBM/MOV)
<input type="file" id="productVideo" accept="video/mp4,video/webm,video/quicktime">
<small>1 short demo video (max 100MB).</small>
<p id="videoStatus" aria-live="polite" style="margin:6px 0 0;font-size:13px;color:#7e22ce;font-weight:bold;"></p>
<div id="newVideoPreview"></div>
</label>

<label style="grid-column:1 / -1;">
Description
<textarea name="description" id="productDescription"
placeholder="RAM, storage, condition, warranty..."><?= h($edit['description'] ?? '') ?></textarea>
<div class="chips" data-target="productDescription" data-append="1">
<span class="chip">Original Bill & Box</span>
<span class="chip">1 Year Brand Warranty</span>
<span class="chip">Super Mint Condition</span>
<span class="chip">All Accessories Included</span>
</div>
</label>

</div>

<?php if (!empty($editImages)): ?>
<div style="margin-top:14px;">
<strong>Saved Photos (click × to remove):</strong>
<div class="preview-grid" id="existingPreviewGrid">
<?php foreach ($editImages as $imgPath): ?>
<div class="preview-box">
<input type="hidden" name="keep_images[]" value="<?= h($imgPath) ?>">
<img src="<?= h($imgPath) ?>" alt="Product">
<button type="button" class="remove-img" title="Remove photo" onclick="this.parentElement.remove()">×</button>
</div>
<?php endforeach; ?>
</div>
</div>
<?php endif; ?>

<?php if ($editVideo !== ''): ?>
<div style="margin-top:14px;" id="existingVideoBox">
<strong>Saved Video (click × to remove):</strong>
<div class="video-preview-box">
<input type="hidden" name="keep_video" value="<?= h($editVideo) ?>">
<video src="<?= h($editVideo) ?>" controls preload="metadata"></video>
<button type="button" class="remove-img" title="Remove video" onclick="this.closest('#existingVideoBox').remove()">×</button>
</div>
</div>
<?php endif; ?>

<p>
<button class="btn" type="submit" id="saveBtn">Save Product</button>
<a href="admin.php" class="btn secondary">Clear</a>
</p>

</form>
</section>

<section class="panel" id="productList">

<div class="list-toolbar">
<h2 style="margin:0;">
Products (<span id="liveProductCount"><?= count($items) ?></span>)
· <small>Top Hero Deals: <?= $topDealsCount ?>/3</small>
</h2>

<div class="search-box">
<input type="search" id="liveSearchInput" placeholder="Type to search name, brand, model, colour..." autocomplete="off">
<button class="btn secondary" type="button" id="liveSearchClear" style="display:none;">Clear</button>
</div>
</div>

<div class="tablewrap">
<table>

<thead>
<tr>
<th>Product</th>
<th>Brand / Category</th>
<th>Price</th>
<th>Status</th>
<th>Actions</th>
</tr>
</thead>

<tbody id="productTableBody">
</tbody>
</table>
</div>

<nav class="pagination" id="livePagination" aria-label="Product list pages"></nav>
<p id="livePaginationInfo" style="text-align:center;margin:8px 0 0;"></p>

</section>
</div>

<script>
(function () {
  var csrfInput = document.getElementById('csrfToken');

  // --- LIVE INSTANT SEARCH & PAGINATION ---
  var allProducts = <?= json_encode($jsProducts, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]' ?>;
  var searchInput = document.getElementById('liveSearchInput');
  var searchClear = document.getElementById('liveSearchClear');
  var tableBody = document.getElementById('productTableBody');
  var countEl = document.getElementById('liveProductCount');
  var paginationEl = document.getElementById('livePagination');
  var paginationInfoEl = document.getElementById('livePaginationInfo');
  var perPage = 10;
  var currentPage = 1;

  function escapeHtml(str) {
    return String(str == null ? '' : str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#039;');
  }

  function formatPrice(val) {
    if (val === '' || val === null || val === undefined || isNaN(Number(val))) return '—';
    return '₹' + Number(val).toLocaleString('en-IN');
  }

  function renderProductList() {
    if (!tableBody) return;
    var q = searchInput ? searchInput.value.trim().toLowerCase() : '';
    if (searchClear) searchClear.style.display = q ? 'inline-block' : 'none';

    var filtered = q ? allProducts.filter(function (p) {
      var hay = (
        p.name + ' ' +
        p.brand + ' ' +
        p.category + ' ' +
        p.model + ' ' +
        p.color + ' ' +
        p.condition + ' ' +
        p.status
      ).toLowerCase();
      return hay.indexOf(q) !== -1;
    }) : allProducts;

    if (countEl) {
      countEl.textContent = q ? (filtered.length + ' of ' + allProducts.length) : String(allProducts.length);
    }

    var totalPages = Math.max(1, Math.ceil(filtered.length / perPage));
    if (currentPage > totalPages) currentPage = totalPages;
    if (currentPage < 1) currentPage = 1;

    var start = (currentPage - 1) * perPage;
    var paged = filtered.slice(start, start + perPage);
    var csrfVal = csrfInput ? escapeHtml(csrfInput.value) : '';

    if (!paged.length) {
      tableBody.innerHTML = '<tr><td colspan="5">' +
        (q ? 'Is search ke liye koi product nahi mila.' : 'No products available.') +
        '</td></tr>';
    } else {
      var html = '';
      for (var i = 0; i < paged.length; i++) {
        var p = paged[i];
        var badges = '';
        if (p.top_deal) badges += ' <span class="deal-badge">⭐ Top Deal</span>';
        if (p.photo_count > 1) badges += ' <span class="photo-badge">' + p.photo_count + ' photos</span>';
        if (p.has_video) badges += ' <span class="video-badge">🎬 Video</span>';

        var topBtnClass = 'btn top-btn' + (p.top_deal ? ' is-top' : '');
        var topBtnText = p.top_deal ? '★ Top Deal' : '☆ Top Deal';
        var toggleText = p.status === 'Sold' ? 'Mark Available' : 'Mark Sold';

        html += '<tr>' +
          '<td><strong>' + escapeHtml(p.name) + '</strong>' + badges + '<br><small>' + escapeHtml(p.model) + '</small></td>' +
          '<td>' + escapeHtml(p.brand) + ' / ' + escapeHtml(p.category) + '</td>' +
          '<td>' + formatPrice(p.price) + '</td>' +
          '<td>' + escapeHtml(p.status || 'Available') + '</td>' +
          '<td><div class="actions">' +
            '<a class="btn secondary" href="admin.php?edit=' + encodeURIComponent(p.id) + '">Edit</a>' +
            '<form method="post">' +
              '<input type="hidden" name="csrf" value="' + csrfVal + '">' +
              '<input type="hidden" name="action" value="toggle_top_deal">' +
              '<input type="hidden" name="id" value="' + escapeHtml(p.id) + '">' +
              '<button class="' + topBtnClass + '" type="submit" title="Toggle Top 3 Hero Deal">' + topBtnText + '</button>' +
            '</form>' +
            '<form method="post">' +
              '<input type="hidden" name="csrf" value="' + csrfVal + '">' +
              '<input type="hidden" name="action" value="toggle">' +
              '<input type="hidden" name="id" value="' + escapeHtml(p.id) + '">' +
              '<button class="btn" type="submit">' + toggleText + '</button>' +
            '</form>' +
            '<form method="post" onsubmit="return confirm(\'Delete this product?\')">' +
              '<input type="hidden" name="csrf" value="' + csrfVal + '">' +
              '<input type="hidden" name="action" value="delete">' +
              '<input type="hidden" name="id" value="' + escapeHtml(p.id) + '">' +
              '<button class="btn danger" type="submit">Delete</button>' +
            '</form>' +
          '</div></td>' +
        '</tr>';
      }
      tableBody.innerHTML = html;
    }

    if (paginationEl && paginationInfoEl) {
      if (totalPages <= 1) {
        paginationEl.innerHTML = '';
        paginationInfoEl.innerHTML = '';
      } else {
        var pHtml = '<button type="button" class="page-btn" data-page="' + (currentPage - 1) + '"' +
          (currentPage <= 1 ? ' disabled' : '') + '>‹ Prev</button>';
        for (var n = 1; n <= totalPages; n++) {
          pHtml += '<button type="button" class="page-btn' + (n === currentPage ? ' active' : '') +
            '" data-page="' + n + '">' + n + '</button>';
        }
        pHtml += '<button type="button" class="page-btn" data-page="' + (currentPage + 1) + '"' +
          (currentPage >= totalPages ? ' disabled' : '') + '>Next ›</button>';
        paginationEl.innerHTML = pHtml;

        paginationInfoEl.innerHTML = '<small>Showing ' + (start + 1) + '–' +
          Math.min(start + perPage, filtered.length) + ' of ' + filtered.length +
          ' products (Page ' + currentPage + ' of ' + totalPages + ')</small>';
      }
    }
  }

  if (searchInput) {
    searchInput.addEventListener('input', function () {
      currentPage = 1;
      renderProductList();
    });
  }
  if (searchClear && searchInput) {
    searchClear.addEventListener('click', function () {
      searchInput.value = '';
      currentPage = 1;
      renderProductList();
      searchInput.focus();
    });
  }
  if (paginationEl) {
    paginationEl.addEventListener('click', function (e) {
      var btn = e.target.closest('.page-btn');
      if (!btn || btn.disabled) return;
      var targetPage = parseInt(btn.getAttribute('data-page'), 10);
      if (!isNaN(targetPage)) {
        currentPage = targetPage;
        renderProductList();
      }
    });
  }
  renderProductList();

  // --- AUTO-FILL & QUICK CHIPS ---
  var form = document.getElementById('productForm');
  var picker = document.getElementById('productImages');
  var videoPicker = document.getElementById('productVideo');
  var uploadedInput = document.getElementById('uploadedImages');
  var uploadedVideoInput = document.getElementById('uploadedVideo');
  var status = document.getElementById('imageStatus');
  var videoStatus = document.getElementById('videoStatus');
  var previewGrid = document.getElementById('newPreviewGrid');
  var videoPreviewWrap = document.getElementById('newVideoPreview');
  var saveBtn = document.getElementById('saveBtn');

  var nameInput = document.getElementById('productName');
  var brandSelect = document.getElementById('productBrand');
  var categorySelect = document.getElementById('productCategory');
  var modelInput = document.getElementById('productModel');
  var colorInput = document.getElementById('productColor');
  var priceInput = document.getElementById('productPrice');
  var descInput = document.getElementById('productDescription');
  var autoFillBtn = document.getElementById('autoFillBtn');
  var autoFillStatus = document.getElementById('autoFillStatus');

  var instantBrandRules = [
    ['Apple', ['iphone', 'apple', 'ipad']],
    ['Samsung', ['samsung', 'galaxy']],
    ['Vivo', ['vivo']],
    ['OPPO', ['oppo', 'reno']],
    ['Redmi', ['redmi']],
    ['Xiaomi', ['xiaomi', 'mi ']],
    ['Realme', ['realme', 'narzo']],
    ['OnePlus', ['oneplus', 'one plus', 'nord']],
    ['Motorola', ['motorola', 'moto ']],
    ['iQOO', ['iqoo']],
    ['POCO', ['poco']],
    ['Nothing', ['nothing', 'cmf']],
    ['Infinix', ['infinix']],
    ['Tecno', ['tecno']],
    ['Nokia', ['nokia']]
  ];

  if (nameInput && brandSelect && categorySelect) {
    nameInput.addEventListener('input', function () {
      var val = nameInput.value.toLowerCase();
      if (!val.trim()) return;
      for (var i = 0; i < instantBrandRules.length; i++) {
        var brand = instantBrandRules[i][0];
        var keys = instantBrandRules[i][1];
        for (var j = 0; j < keys.length; j++) {
          if (val.indexOf(keys[j]) !== -1) {
            brandSelect.value = brand;
            if (brand === 'Apple' && val.indexOf('ipad') === -1) {
              categorySelect.value = 'iPhone';
            } else if (val.indexOf('pad') !== -1 || val.indexOf('tab') !== -1) {
              categorySelect.value = 'Tablets';
            } else {
              categorySelect.value = 'Android Phones';
            }
            return;
          }
        }
      }
    });
  }

  document.querySelectorAll('.chips').forEach(function (group) {
    var targetId = group.getAttribute('data-target');
    var append = group.getAttribute('data-append') === '1';
    var target = document.getElementById(targetId);
    if (!target) return;
    group.querySelectorAll('.chip').forEach(function (chip) {
      chip.addEventListener('click', function () {
        var text = chip.textContent.trim();
        if (append) {
          var current = target.value.trim();
          if (current.indexOf(text) === -1) {
            target.value = current ? current + ' • ' + text : text;
          }
        } else {
          target.value = text;
        }
      });
    });
  });

  if (autoFillBtn && nameInput) {
    autoFillBtn.addEventListener('click', async function () {
      var query = nameInput.value.trim();
      if (!query) {
        autoFillStatus.style.color = '#dc2626';
        autoFillStatus.textContent = 'Pehle mobile ka naam likhein.';
        nameInput.focus();
        return;
      }

      autoFillBtn.disabled = true;
      autoFillStatus.style.color = '#315efb';
      autoFillStatus.textContent = 'AI details nikal raha hai...';

      try {
        var body = new URLSearchParams();
        body.append('csrf', csrfInput.value);
        body.append('action', 'autofill_product');
        body.append('query', query);

        var res = await fetch('admin.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
          body: body.toString()
        });
        var data = await res.json();
        if (!data.ok) {
          throw new Error(data.error || 'Auto-fill failed.');
        }

        if (data.brand && brandSelect) brandSelect.value = data.brand;
        if (data.category && categorySelect) categorySelect.value = data.category;
        if (data.model && modelInput) modelInput.value = data.model;
        if (data.color && colorInput) colorInput.value = data.color;
        if (data.price && priceInput && !priceInput.value.trim()) priceInput.value = data.price;
        if (data.description && descInput) descInput.value = data.description;

        if (data.condition) {
          var condRadio = document.querySelector('input[name="condition"][value="' + data.condition + '"]');
          if (condRadio) condRadio.checked = true;
        }

        autoFillStatus.style.color = '#166534';
        if (data.source === 'ai') {
          autoFillStatus.textContent = '✨ AI se saari details fill ho gayi — price check karein aur photo/video add karein.';
        } else if (data.source === 'online') {
          autoFillStatus.textContent = 'Done! Online se details fill ho gayi (Gemini key add karne par aur smart results milenge).';
        } else {
          autoFillStatus.textContent = 'Brand & Category auto-select ho gaya! Variant/Color chips tap karein.';
        }
      } catch (err) {
        autoFillStatus.style.color = '#dc2626';
        autoFillStatus.textContent = 'Auto-fill nahi ho saka. Chips se select karein.';
      } finally {
        autoFillBtn.disabled = false;
      }
    });
  }

  // --- IMAGE & VIDEO UPLOAD LOGIC ---
  if (!form || !picker || !uploadedInput) return;

  var allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
  var selectedFiles = [];
  var selectedVideo = null;
  var selectedVideoUrl = '';
  var isSubmitting = false;

  function renderNewPreviews() {
    previewGrid.innerHTML = '';
    selectedFiles.forEach(function (file, index) {
      var box = document.createElement('div');
      box.className = 'preview-box';

      var img = document.createElement('img');
      img.src = URL.createObjectURL(file);
      img.onload = function () { URL.revokeObjectURL(img.src); };

      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'remove-img';
      btn.title = 'Remove selected photo';
      btn.textContent = '×';
      btn.onclick = function () {
        if (isSubmitting) return;
        selectedFiles.splice(index, 1);
        renderNewPreviews();
        status.style.color = '#315efb';
        status.textContent = selectedFiles.length
          ? selectedFiles.length + ' new photo(s) ready.'
          : '';
      };

      box.appendChild(img);
      box.appendChild(btn);
      previewGrid.appendChild(box);
    });
  }

  function clearNewVideo() {
    if (selectedVideoUrl) {
      URL.revokeObjectURL(selectedVideoUrl);
      selectedVideoUrl = '';
    }
    selectedVideo = null;
    if (videoPreviewWrap) videoPreviewWrap.innerHTML = '';
    if (videoStatus) videoStatus.textContent = '';
  }

  if (videoPicker) {
    videoPicker.addEventListener('change', function () {
      var file = (videoPicker.files && videoPicker.files[0]) ? videoPicker.files[0] : null;
      videoPicker.value = '';
      clearNewVideo();
      if (!file) return;

      if (file.size > 100 * 1024 * 1024) {
        videoStatus.style.color = '#dc2626';
        videoStatus.textContent = 'Video size 100MB se kam hona chahiye.';
        return;
      }

      selectedVideo = file;
      selectedVideoUrl = URL.createObjectURL(file);
      videoStatus.style.color = '#7e22ce';
      videoStatus.textContent = 'Video ready (' + (file.size / (1024 * 1024)).toFixed(1) + ' MB).';

      var box = document.createElement('div');
      box.className = 'video-preview-box';

      var vid = document.createElement('video');
      vid.src = selectedVideoUrl;
      vid.controls = true;
      vid.preload = 'metadata';

      var btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'remove-img';
      btn.title = 'Remove selected video';
      btn.textContent = '×';
      btn.onclick = function () {
        if (isSubmitting) return;
        clearNewVideo();
      };

      box.appendChild(vid);
      box.appendChild(btn);
      videoPreviewWrap.appendChild(box);
    });
  }

  picker.addEventListener('change', function () {
    var incoming = Array.prototype.slice.call(picker.files || []);
    picker.value = '';
    if (!incoming.length) return;

    var existingCount = document.querySelectorAll('#existingPreviewGrid .preview-box').length;
    for (var i = 0; i < incoming.length; i++) {
      var file = incoming[i];
      if (allowedTypes.indexOf(file.type) === -1) {
        status.textContent = 'Only JPG, PNG or WEBP images are allowed.';
        continue;
      }
      if (existingCount + selectedFiles.length >= 8) {
        status.textContent = 'Maximum 8 photos allowed per product.';
        break;
      }
      selectedFiles.push(file);
    }

    renderNewPreviews();
    if (selectedFiles.length) {
      status.style.color = '#315efb';
      status.textContent = selectedFiles.length + ' new photo(s) ready.';
    }
  });

  function compressImageToDataURL(file) {
    return new Promise(function (resolve, reject) {
      var reader = new FileReader();
      reader.onerror = function () { reject(new Error('Could not read ' + file.name)); };
      reader.onload = function () {
        var originalDataUrl = String(reader.result || '');
        var img = new Image();
        img.onerror = function () { reject(new Error('Invalid image: ' + file.name)); };
        img.onload = function () {
          var maxDim = 1920;
          var w = img.width;
          var h = img.height;

          if (w <= maxDim && h <= maxDim && file.size <= 4 * 1024 * 1024) {
            resolve(originalDataUrl);
            return;
          }

          if (w > maxDim || h > maxDim) {
            if (w > h) {
              h = Math.round((h * maxDim) / w);
              w = maxDim;
            } else {
              w = Math.round((w * maxDim) / h);
              h = maxDim;
            }
          }

          var canvas = document.createElement('canvas');
          canvas.width = w;
          canvas.height = h;
          var ctx = canvas.getContext('2d');
          ctx.imageSmoothingEnabled = true;
          ctx.imageSmoothingQuality = 'high';

          if (file.type === 'image/png') {
            ctx.drawImage(img, 0, 0, w, h);
            resolve(canvas.toDataURL('image/png'));
          } else {
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, w, h);
            ctx.drawImage(img, 0, 0, w, h);
            resolve(canvas.toDataURL('image/jpeg', 0.92));
          }
        };
        img.src = originalDataUrl;
      };
      reader.readAsDataURL(file);
    });
  }

  async function uploadSinglePhoto(dataUrl) {
    var body = new URLSearchParams();
    body.append('csrf', csrfInput.value);
    body.append('action', 'upload_single');
    body.append('image_data', dataUrl);

    var response = await fetch('admin.php', {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded;charset=UTF-8' },
      body: body.toString()
    });

    var text = await response.text();
    var json;
    try {
      json = JSON.parse(text);
    } catch (e) {
      var cleanMsg = text.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 140);
      throw new Error('Server response: ' + (cleanMsg || 'Empty response'));
    }

    if (!json.ok || !json.image) {
      throw new Error(json.error || 'Photo upload failed.');
    }
    return json.image;
  }

  async function uploadVideoFile(file) {
    var fd = new FormData();
    fd.append('csrf', csrfInput.value);
    fd.append('action', 'upload_video');
    fd.append('video_file', file);

    var response = await fetch('admin.php', {
      method: 'POST',
      credentials: 'same-origin',
      body: fd
    });

    var text = await response.text();
    var json;
    try {
      json = JSON.parse(text);
    } catch (e) {
      var cleanMsg = text.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 140);
      throw new Error('Video server response: ' + (cleanMsg || 'Empty response'));
    }

    if (!json.ok || !json.video) {
      throw new Error(json.error || 'Video upload failed.');
    }
    return json.video;
  }

  form.addEventListener('submit', async function (event) {
    if (isSubmitting) {
      event.preventDefault();
      return;
    }

    if (!selectedFiles.length && !selectedVideo) {
      uploadedInput.value = '';
      if (uploadedVideoInput) uploadedVideoInput.value = '';
      return;
    }

    event.preventDefault();
    isSubmitting = true;
    if (saveBtn) saveBtn.disabled = true;

    try {
      if (selectedFiles.length) {
        status.style.color = '#315efb';
        var savedPaths = [];
        for (var i = 0; i < selectedFiles.length; i++) {
          status.textContent = 'Uploading photo ' + (i + 1) + ' of ' + selectedFiles.length + '...';
          var compressed = await compressImageToDataURL(selectedFiles[i]);
          var savedPath = await uploadSinglePhoto(compressed);
          savedPaths.push(savedPath);
        }
        uploadedInput.value = JSON.stringify(savedPaths);
      }

      if (selectedVideo) {
        videoStatus.style.color = '#7e22ce';
        videoStatus.textContent = 'Uploading video... Please wait.';
        var savedVideoPath = await uploadVideoFile(selectedVideo);
        if (uploadedVideoInput) uploadedVideoInput.value = savedVideoPath;
      }

      status.textContent = 'Saving product details...';
      form.submit();
    } catch (err) {
      isSubmitting = false;
      if (saveBtn) saveBtn.disabled = false;
      var msg = (err && err.message) ? err.message : 'Upload failed. Please try again.';
      if (selectedVideo && msg.toLowerCase().indexOf('video') !== -1) {
        videoStatus.style.color = '#dc2626';
        videoStatus.textContent = msg;
      } else {
        status.style.color = '#dc2626';
        status.textContent = msg;
      }
    }
  });
})();
</script>

</body>
</html>