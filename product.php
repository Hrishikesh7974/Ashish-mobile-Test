<?php
declare(strict_types=1);

if (!ob_get_level()) { ob_start(); }

/*
- Standalone bootstrap: no config.php required.
- Shared settings and helper functions are embedded in each PHP entry point.
 */
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!defined('SHOP_NAME')) define('SHOP_NAME', 'Ashish Mobile');
if (!defined('SHOP_LOGO')) define('SHOP_LOGO', 'uploads/logo.png'); // <-- Apne shop logo ka path (PNG/JPG/WebP/SVG)
if (!defined('SHOP_PHONE')) define('SHOP_PHONE', '9826520214');
if (!defined('SHOP_ADDRESS')) define('SHOP_ADDRESS', 'Main Road, near IDBI Bank, Saraipali, Chhattisgarh 493558');
if (!defined('DATA_FILE')) define('DATA_FILE', __DIR__ . '/data/products.json');
if (!defined('UPLOAD_DIR')) define('UPLOAD_DIR', __DIR__ . '/uploads/');

/* Change these credentials before publishing the website. */
if (!defined('ADMIN_USERNAME')) define('ADMIN_USERNAME', 'admin');
if (!defined('ADMIN_PASSWORD')) define('ADMIN_PASSWORD', 'ChangeThis@123');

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
        if (file_put_contents($tmp, $json, LOCK_EX) === false) return false;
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

// Helper: Check if URL is external (e.g., https://i.ibb.co/...)
function isExternalUrl(string $url): bool {
    return (bool)preg_match('#^https?://#i', trim($url));
}

$all = products();

// Get selected product ID
$id = trim((string)($_GET['id'] ?? ''));

$product = null;

foreach ($all as $p) {
    if ((string)($p['id'] ?? '') === $id && $id !== '') {
        $product = $p;
        break;
    }
}

// Product not found
if (!$product) {
    http_response_code(404);
}

// Store contact
$phone = preg_replace('/\D+/', '', SHOP_PHONE);
$whatsapp = strlen($phone) === 10 ? '91'.$phone : $phone;

// Single image helper (for related products) - supports local & external URLs
function detailImage(array $p): string {
    $candidates = [];
    if (!empty($p['image'])) {
        $candidates[] = (string)$p['image'];
    }
    if (!empty($p['images']) && is_array($p['images'])) {
        foreach ($p['images'] as $img) {
            $candidates[] = (string)$img;
        }
    }

    foreach ($candidates as $img) {
        $imgStr = trim($img);
        if ($imgStr === '') continue;
        if (isExternalUrl($imgStr)) {
            return $imgStr;
        }
        $clean = ltrim($imgStr, '/');
        if ($clean !== '' && is_file(__DIR__ . '/' . $clean)) {
            return $imgStr;
        }
    }
    return '';
}

// Multiple images helper (for main product slider) - supports local & external URLs
function detailImages(array $p): array {
    $valid = [];
    $rawList = [];

    if (!empty($p['images']) && is_array($p['images'])) {
        $rawList = $p['images'];
    } elseif (!empty($p['image'])) {
        $rawList = [(string)$p['image']];
    }

    foreach ($rawList as $img) {
        $imgStr = trim((string)$img);
        if ($imgStr === '') continue;
        if (isExternalUrl($imgStr)) {
            if (!in_array($imgStr, $valid, true)) {
                $valid[] = $imgStr;
            }
            continue;
        }
        $clean = ltrim($imgStr, '/');
        if ($clean !== '' && is_file(__DIR__ . '/' . $clean) && !in_array($imgStr, $valid, true)) {
            $valid[] = $imgStr;
        }
    }

    return $valid;
}

// Product video helper - supports local & external URLs
function detailVideo(array $p): string {
    $vid = trim((string)($p['video'] ?? ''));
    if ($vid === '') return '';
    if (isExternalUrl($vid)) {
        return $vid;
    }
    $clean = ltrim($vid, '/');
    if ($clean !== '' && is_file(__DIR__ . '/' . $clean)) {
        return $vid;
    }
    return '';
}

// Product data
$name = $product['name'] ?? 'Mobile Phone';
$brand = $product['brand'] ?? 'Mobile';
$model = trim((string)($product['model'] ?? ''));
$category = $product['category'] ?? 'Smartphones';
$color = !empty($product['color']) ? $product['color'] : (!empty($product['colour']) ? $product['colour'] : 'Not specified');

// RAM aur Storage nikalne ka smart logic (agar alag se save na ho to 'model' field se nikalega)
$ram = !empty($product['ram']) ? trim((string)$product['ram']) : '';
$storage = !empty($product['storage']) ? trim((string)$product['storage']) : '';

if (($ram === '' || $storage === '') && $model !== '') {
    $parts = preg_split('/\s*[\/,\|\-]\s*/', $model);
    if (count($parts) >= 2) {
        if ($ram === '') $ram = trim($parts[0]);
        if ($storage === '') $storage = trim($parts[1]);
    } elseif ($storage === '' && preg_match('/\b(32|64|128|256|512|1024)\s*GB\b|\b1\s*TB\b/i', $model, $m)) {
        $storage = trim($m[0]);
    } elseif ($ram === '') {
        $ram = $model;
    }
}

$ram = $ram !== '' ? $ram : 'Not specified';
$storage = $storage !== '' ? $storage : 'Not specified';

$condition = !empty($product['condition']) ? $product['condition'] : 'Not specified';
$status = $product['status'] ?? 'Available';
$price = $product['price'] ?? 0;
$priceText = !empty($price) ? '₹' . number_format((float)$price) : 'Price on request';
$description = !empty($product['description']) ? $product['description'] : 'Contact Ashish Mobile for more information.';

$productImages = $product ? detailImages($product) : [];
$productVideo = $product ? detailVideo($product) : '';

// Combined Media Array (Photos + Video in same slider)
$mediaItems = [];
foreach ($productImages as $imgSrc) {
    $mediaItems[] = ['type' => 'image', 'src' => $imgSrc];
}
if ($productVideo !== '') {
    $mediaItems[] = ['type' => 'video', 'src' => $productVideo];
}

// Current live URL & Photo URL for WhatsApp preview
$protocol = ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) ? 'https://' : 'http://';
$host = $_SERVER['HTTP_HOST'] ?? '';
$basePath = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '')), '/');
$baseUrl = ($host !== '') ? ($protocol . $host . $basePath) : '';

$productUrl = $baseUrl . '/product.php?id=' . urlencode($id);

$mainImageUrl = '';
if (!empty($productImages[0])) {
    if (isExternalUrl($productImages[0])) {
        $mainImageUrl = $productImages[0];
    } elseif ($baseUrl !== '') {
        $mainImageUrl = $baseUrl . '/' . ltrim($productImages[0], '/');
    }
}

// WhatsApp Enquiry Message
$waText  = "Hello Ashish Mobile!\n";
$waText .= "Kya yeh product available hai?\n\n";
$waText .= "📱 *Model:* {$name}\n";
$waText .= "🎨 *Colour:* {$color}\n";
$waText .= "⚙️ *RAM / ROM:* {$ram} / {$storage}\n";
$waText .= "💰 *Price:* {$priceText}\n";
$waText .= "✨ *Condition:* {$condition}\n";

if ($productUrl !== '' && strpos($host, 'localhost') === false && strpos($host, '127.0.0.1') === false) {
    $waText .= "\n🔗 {$productUrl}\n";
}

$waText .= "\nPlease share availability and details.";

$waMessage = rawurlencode($waText);

// Related products
$related = [];

if ($product) {
    foreach ($all as $p) {
        if ((string)($p['id'] ?? '') === $id) {
            continue;
        }

        if (
            strcasecmp($p['brand'] ?? '', $brand) === 0 ||
            strcasecmp($p['category'] ?? '', $category) === 0
        ) {
            $related[] = $p;
        }

        if (count($related) >= 4) {
            break;
        }
    }

    // If no matching products, show other products
    if (!$related) {
        foreach ($all as $p) {
            if ((string)($p['id'] ?? '') !== $id) {
                $related[] = $p;
            }

            if (count($related) >= 4) {
                break;
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>

<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>
<?= $product ? h($name).' | '.h(SHOP_NAME) : 'Product Not Found | '.h(SHOP_NAME) ?>
</title>

<meta name="description" content="<?= $product ? h($description) : 'Explore smartphones at Ashish Mobile.' ?>">

<meta name="theme-color" content="#090e1b">

<?php if ($product): ?>
<meta property="og:site_name" content="<?= h(SHOP_NAME) ?>">
<meta property="og:title" content="<?= h($name) ?> (<?= h($ram) ?>/<?= h($storage) ?>) - <?= h($priceText) ?>">
<meta property="og:description" content="Colour: <?= h($color) ?> | Condition: <?= h($condition) ?> | <?= h(SHOP_NAME) ?>">
<meta property="og:type" content="product">
<?php if ($productUrl !== ''): ?>
<meta property="og:url" content="<?= h($productUrl) ?>">
<?php endif; ?>
<?php if ($mainImageUrl !== ''): ?>
<meta property="og:image" content="<?= h($mainImageUrl) ?>">
<meta property="og:image:secure_url" content="<?= h($mainImageUrl) ?>">
<meta property="og:image:width" content="600">
<meta property="og:image:height" content="600">
<?php endif; ?>
<?php endif; ?>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>

<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>

:root {
    --ink:#0b1020;
    --navy:#101a31;
    --blue:#315efb;
    --gold:#d6b779;
    --muted:#718096;
    --line:#e9edf4;
    --paper:#f6f8fc;
    --white:#fff;
}

* {
    box-sizing:border-box;
}

html {
    scroll-behavior:smooth;
}

body {
    margin:0;
    background:var(--paper);
    color:var(--ink);
    font-family:'DM Sans',Arial,sans-serif;
}

a {
    text-decoration:none;
    color:inherit;
}

/* Announcement */

.announce {
    background:#080d19;
    color:#dbe4ff;
    padding:10px 5%;
    display:flex;
    justify-content:center;
    gap:22px;
    flex-wrap:wrap;
    font-size:11px;
    letter-spacing:.08em;
    text-transform:uppercase;
}

.announce b {
    color:var(--gold);
}

/* Header */

header {
    background:#fff;
    border-bottom:1px solid var(--line);
    position:sticky;
    top:0;
    z-index:20;
}

.head-inner {
    max-width:1240px;
    margin:auto;
    padding:17px 24px;
    display:flex;
    align-items:center;
    justify-content:space-between;
    gap:24px;
}

.brandmark {
    display:flex;
    align-items:center;
    gap:11px;
}

.brand-icon {
    width:42px;
    height:42px;
    border-radius:13px;
    background:linear-gradient(145deg,#172747,#315efb);
    display:grid;
    place-items:center;
    color:#fff;
    font-size:22px;
    box-shadow:0 7px 18px #315efb30;
    overflow:hidden;
    flex-shrink:0;
}

.brand-icon.has-logo {
    background:#fff;
    border:1px solid var(--line);
    box-shadow:0 4px 12px rgba(11,16,32,.06);
}

.brand-icon img {
    width:100%;
    height:100%;
    object-fit:contain;
    padding:3px;
    display:block;
}

.brand-name {
    font-family:Manrope,sans-serif;
    font-weight:800;
    font-size:19px;
}

.brand-name span {
    display:block;
    font-family:'DM Sans';
    font-size:9px;
    letter-spacing:.24em;
    color:#8490a6;
    margin-top:2px;
}

nav {
    display:flex;
    align-items:center;
    gap:27px;
    font-size:13px;
    font-weight:700;
    color:#45516a;
}

nav a:hover {
    color:var(--blue);
}

.call {
    border:1px solid #e3e8f1;
    border-radius:30px;
    padding:10px 15px;
    font-size:12px;
    font-weight:800;
}

.wrap {
    max-width:1240px;
    margin:auto;
    padding:0 24px;
}

/* Breadcrumb */

.breadcrumb {
    display:flex;
    gap:9px;
    align-items:center;
    flex-wrap:wrap;
    font-size:11px;
    color:#8995a9;
    padding:22px 0 15px;
}

.breadcrumb a {
    color:#315efb;
    font-weight:700;
}

/* Product hero */

.product-hero {
    background:radial-gradient(
        ellipse at 80% 35%,
        #263f7c 0,
        #15284d 35%,
        #0b1429 70%,
        #080e1d 100%
    );
    color:white;
    border-radius:25px;
    overflow:hidden;
    display:grid;
    grid-template-columns:1.1fr 0.9fr;
    align-items:center;
    padding:42px 4%;
    min-height:490px;
    box-shadow:0 25px 55px #10234b22;
}

.product-visual {
    position:relative;
    min-height:430px;
    display:flex;
    flex-direction:column;
    align-items:center;
    justify-content:center;
    background:radial-gradient(circle,#ffffff18,transparent 68%);
    border-radius:20px;
    overflow:hidden;
}

/* Fullscreen Hint Badge */
.expand-btn {
    position:absolute;
    top:12px;
    right:12px;
    z-index:4;
    background:rgba(255,255,255,0.14);
    backdrop-filter:blur(6px);
    -webkit-backdrop-filter:blur(6px);
    border:1px solid rgba(255,255,255,0.22);
    color:#fff;
    width:36px;
    height:36px;
    border-radius:50%;
    display:grid;
    place-items:center;
    cursor:pointer;
    font-size:15px;
    transition:background 0.2s, transform 0.2s;
}

.expand-btn:hover {
    background:rgba(255,255,255,0.28);
    transform:scale(1.06);
}

/* Slider Styles */
.slider-track {
    display:flex;
    width:100%;
    height:420px;
    overflow-x:auto;
    scroll-snap-type:x mandatory;
    scroll-behavior:smooth;
    scrollbar-width:none;
    -ms-overflow-style:none;
    position:relative;
    z-index:2;
}

.slider-track::-webkit-scrollbar {
    display:none;
}

.slide-item {
    flex:0 0 100%;
    width:100%;
    height:100%;
    scroll-snap-align:center;
    display:flex;
    align-items:center;
    justify-content:center;
    padding:6px;
}

.slide-item img,
.product-visual > img {
    width:100%;
    height:415px;
    object-fit:contain;
    position:relative;
    z-index:2;
    filter:drop-shadow(0 25px 25px #0007);
    user-select:none;
    -webkit-user-drag:none;
    cursor:zoom-in;
    transition:transform 0.2s ease;
}

.slide-item video,
.product-visual > video {
    width:100%;
    max-width:100%;
    height:405px;
    object-fit:contain;
    border-radius:14px;
    background:#000;
    position:relative;
    z-index:2;
    box-shadow:0 20px 35px #0008;
}

.slider-dots {
    display:flex;
    align-items:center;
    justify-content:center;
    gap:7px;
    margin-top:14px;
    position:relative;
    z-index:3;
}

.slider-dot {
    width:7px;
    height:7px;
    border-radius:50%;
    border:none;
    padding:0;
    background:rgba(255,255,255,0.32);
    cursor:pointer;
    transition:all 0.25s ease;
}

.slider-dot.video-dot {
    width:auto;
    height:16px;
    padding:0 6px;
    border-radius:10px;
    font-size:8px;
    line-height:16px;
    color:#fff;
    background:rgba(126,34,206,0.75);
}

.slider-dot.active {
    background:#ffffff;
    color:#0b1020;
    transform:scale(1.2);
}

.image-placeholder {
    font-size:150px;
    position:relative;
    z-index:2;
    filter:drop-shadow(0 20px 20px #0008);
}

.orbit {
    position:absolute;
    width:310px;
    height:310px;
    border:1px solid #ffffff30;
    border-radius:50%;
    box-shadow:0 0 0 38px #ffffff09,0 0 0 76px #ffffff05;
    pointer-events:none;
}

.product-copy {
    padding:20px 25px;
}

.eyebrow {
    font-size:10px;
    letter-spacing:.22em;
    text-transform:uppercase;
    color:#d8bd82;
    font-weight:800;
}

.product-copy h1 {
    font-family:Manrope,sans-serif;
    font-size:clamp(32px,4vw,48px);
    line-height:1.13;
    letter-spacing:-.045em;
    margin:18px 0 10px;
}

.product-model {
    font-size:13px;
    color:#b6c4df;
}

.product-price {
    font-size:36px;
    font-weight:900;
    margin:23px 0 12px;
}

.product-status {
    display:inline-flex;
    padding:8px 13px;
    border-radius:30px;
    background:#d9fbe8;
    color:#137343;
    font-size:10px;
    font-weight:900;
    text-transform:uppercase;
}

.product-status.sold {
    background:#ffe0e0;
    color:#a33333;
}

.hero-description {
    font-size:13px;
    color:#c3cde1;
    line-height:1.8;
    max-width:480px;
    margin-top:20px;
}

.hero-buttons {
    display:flex;
    flex-wrap:wrap;
    gap:11px;
    margin-top:25px;
}

.primary {
    display:inline-flex;
    align-items:center;
    justify-content:center;
    background:linear-gradient(135deg,#4773ff,#2c55e8);
    color:#fff;
    padding:14px 20px;
    border-radius:9px;
    font-size:12px;
    font-weight:800;
}

.whatsapp {
    background:#16a34a;
}

.ghost {
    border:1px solid #ffffff45;
    color:white;
    padding:13px 18px;
    border-radius:9px;
    font-size:12px;
    font-weight:700;
}

/* Full-Screen Amazon-Style Lightbox */
.fs-modal {
    position:fixed;
    inset:0;
    z-index:9999;
    background:#060a14;
    color:#fff;
    display:none;
    flex-direction:column;
    justify-content:space-between;
    user-select:none;
}

.fs-modal.open {
    display:flex;
}

.fs-top {
    display:flex;
    align-items:center;
    justify-content:space-between;
    padding:14px 18px;
    background:rgba(8,14,29,0.92);
    border-bottom:1px solid rgba(255,255,255,0.08);
    z-index:2;
}

.fs-counter {
    font-size:13px;
    font-weight:700;
    color:#dbe4ff;
    letter-spacing:0.04em;
}

.fs-actions {
    display:flex;
    align-items:center;
    gap:10px;
}

.fs-btn {
    background:rgba(255,255,255,0.12);
    border:1px solid rgba(255,255,255,0.18);
    color:#fff;
    border-radius:50px;
    padding:8px 14px;
    font-size:13px;
    font-weight:700;
    cursor:pointer;
    display:inline-flex;
    align-items:center;
    justify-content:center;
}

.fs-btn:hover {
    background:rgba(255,255,255,0.22);
}

.fs-track {
    flex:1;
    display:flex;
    overflow-x:auto;
    scroll-snap-type:x mandatory;
    scroll-behavior:smooth;
    scrollbar-width:none;
    -ms-overflow-style:none;
    align-items:center;
}

.fs-track::-webkit-scrollbar {
    display:none;
}

.fs-slide {
    flex:0 0 100%;
    width:100%;
    height:100%;
    scroll-snap-align:center;
    display:flex;
    align-items:center;
    justify-content:center;
    padding:16px;
    overflow:auto;
}

.fs-slide img {
    max-width:100%;
    max-height:74vh;
    object-fit:contain;
    transition:transform 0.25s ease;
    cursor:zoom-in;
}

.fs-slide video {
    max-width:100%;
    max-height:74vh;
    border-radius:12px;
    background:#000;
}

.fs-slide img.zoomed {
    transform:scale(1.85);
    cursor:zoom-out;
}

.fs-bottom {
    padding:12px 16px 18px;
    background:rgba(8,14,29,0.95);
    border-top:1px solid rgba(255,255,255,0.08);
    display:flex;
    flex-direction:column;
    align-items:center;
    gap:10px;
}

.fs-hint {
    font-size:11px;
    color:#8e9cb8;
}

.fs-thumbs {
    display:flex;
    gap:10px;
    overflow-x:auto;
    max-width:100%;
    padding:2px 4px;
}

.fs-thumb {
    width:54px;
    height:54px;
    border-radius:10px;
    border:2px solid rgba(255,255,255,0.18);
    background:#101a31;
    padding:4px;
    cursor:pointer;
    flex-shrink:0;
    opacity:0.6;
    transition:all 0.2s ease;
    color:#fff;
    font-size:10px;
    font-weight:700;
    display:flex;
    align-items:center;
    justify-content:center;
}

.fs-thumb.active {
    border-color:#315efb;
    opacity:1;
    transform:scale(1.06);
}

.fs-thumb img {
    width:100%;
    height:100%;
    object-fit:contain;
}

/* Trust */

.trust {
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:12px;
    margin:22px 0 40px;
}

.trust-item {
    background:white;
    border:1px solid var(--line);
    border-radius:13px;
    padding:17px 20px;
    display:flex;
    align-items:center;
    gap:13px;
}

.trust-icon {
    width:37px;
    height:37px;
    display:grid;
    place-items:center;
    background:#edf2ff;
    color:var(--blue);
    border-radius:10px;
    font-size:17px;
}

.trust-item strong {
    display:block;
    font-size:12px;
}

.trust-item span {
    font-size:10px;
    color:var(--muted);
}

/* Sections */

.section {
    padding-bottom:45px;
}

.section-top {
    margin-bottom:20px;
}

.kicker {
    font-size:9px;
    letter-spacing:.2em;
    color:var(--blue);
    font-weight:800;
    text-transform:uppercase;
}

.section h2 {
    font-family:Manrope,sans-serif;
    font-size:27px;
    margin:7px 0 0;
}

.sub {
    color:var(--muted);
    font-size:12px;
    margin-top:6px;
}

/* Specifications */

.spec-card {
    background:white;
    border:1px solid var(--line);
    border-radius:17px;
    padding:25px;
}

.spec-grid {
    display:grid;
    grid-template-columns:repeat(3,1fr);
    gap:13px;
}

.spec-item {
    background:#f6f8fc;
    border:1px solid #edf0f6;
    padding:19px;
    border-radius:12px;
}

.spec-item span {
    display:block;
    color:#8290a5;
    font-size:10px;
    text-transform:uppercase;
    letter-spacing:.1em;
    font-weight:800;
}

.spec-item strong {
    display:block;
    font-size:15px;
    margin-top:8px;
    color:#17233c;
    overflow-wrap:anywhere;
}

/* Description */

.description-card {
    background:white;
    border:1px solid var(--line);
    border-radius:17px;
    padding:28px;
}

.description-card p {
    color:#64748b;
    font-size:13px;
    line-height:1.9;
    margin:12px 0 0;
    white-space:pre-line;
}

/* Related Products */

.product-grid {
    display:grid;
    grid-template-columns:repeat(4,minmax(0,1fr));
    gap:17px;
}

.product {
    background:white;
    border:1px solid var(--line);
    border-radius:15px;
    overflow:hidden;
    transition:.22s;
}

.product:hover {
    transform:translateY(-4px);
    box-shadow:0 16px 35px #182c5415;
}

.product-link {
    display:block;
}

.product-media {
    height:190px;
    background:linear-gradient(145deg,#f7f9fd,#edf1f8);
    display:flex;
    align-items:center;
    justify-content:center;
    position:relative;
    overflow:hidden;
}

.product-media img {
    width:100%;
    height:100%;
    object-fit:contain;
    padding:13px;
    transition:.25s;
}

.product:hover .product-media img {
    transform:scale(1.04);
}

.placeholder {
    font-size:58px;
}

.stock {
    position:absolute;
    left:12px;
    top:12px;
    font-size:9px;
    font-weight:900;
    padding:6px 9px;
    border-radius:30px;
    background:#e5f8ee;
    color:#167348;
}

.stock.sold {
    background:#ffe9e9;
    color:#a33333;
}

.product-info {
    padding:15px;
}

.product-brand {
    font-size:9px;
    letter-spacing:.16em;
    color:#8290a8;
    font-weight:900;
    text-transform:uppercase;
}

.product-info h3 {
    font-family:Manrope,sans-serif;
    font-size:14px;
    margin:7px 0;
}

.product-model {
    color:#8290a0;
    font-size:10px;
}

.related-price {
    font-size:18px;
    font-weight:900;
    margin:12px 0;
    color:var(--ink);
}

.enquire {
    display:flex;
    justify-content:center;
    padding:11px;
    border-radius:8px;
    background:#eff3ff;
    color:#315efb;
    font-size:11px;
    font-weight:900;
}

/* About */

.about {
    background:#fff;
    border:1px solid var(--line);
    border-radius:18px;
    padding:28px;
    display:grid;
    grid-template-columns:1fr 1fr;
    gap:25px;
    margin-bottom:48px;
}

.about h2 {
    font-family:Manrope,sans-serif;
    margin:8px 0;
    font-size:25px;
}

.about p {
    font-size:12px;
    color:var(--muted);
    line-height:1.8;
}

.contact-card {
    background:#f5f7fc;
    border-radius:13px;
    padding:19px;
}

.contact-card div {
    margin:8px 0;
    font-size:12px;
    color:#536078;
}

.contact-card b {
    color:#172033;
}

/* Not Found */

.not-found {
    background:white;
    padding:65px 20px;
    text-align:center;
    border-radius:20px;
    margin:35px 0;
    border:1px solid var(--line);
}

.not-found h1 {
    font-size:30px;
}

.not-found p {
    color:var(--muted);
    font-size:13px;
    margin-bottom:25px;
}

/* Footer */

footer {
    background:#080e1d;
    color:#dce4f5;
    padding:35px 24px;
}

.foot-inner {
    max-width:1240px;
    margin:auto;
    display:flex;
    justify-content:space-between;
    gap:20px;
    flex-wrap:wrap;
}

.foot-brand {
    font-family:Manrope;
    font-weight:900;
    font-size:18px;
}

.foot-note {
    font-size:11px;
    color:#93a0b8;
    line-height:1.8;
    margin-top:8px;
}

.foot-links {
    display:flex;
    gap:18px;
    align-items:center;
    font-size:11px;
    color:#bdc8dc;
}

/* Responsive */

@media(max-width:900px) {

    nav {
        gap:13px;
    }

    .product-grid {
        grid-template-columns:repeat(3,1fr);
    }

    .product-hero {
        padding:35px 3%;
    }

}

@media(max-width:650px) {

    .announce {
        font-size:9px;
        gap:9px;
    }

    .head-inner {
        padding:12px 16px;
        flex-wrap:wrap;
    }

    .brand-name {
        font-size:17px;
    }

    nav {
        order:3;
        width:100%;
        overflow:auto;
        gap:20px;
        padding:7px 0 2px;
    }

    nav a {
        white-space:nowrap;
    }

    .wrap {
        padding:0 15px;
    }

    .breadcrumb {
        padding:16px 0 12px;
    }

    .product-hero {
        display:flex;
        flex-direction:column;
        padding:20px 14px;
        border-radius:18px;
        gap:10px;
    }

    .product-visual {
        width:100%;
        min-height:330px;
        order:1;
    }

    .slider-track,
    .slide-item img,
    .product-visual > img,
    .slide-item video,
    .product-visual > video {
        height:320px;
    }

    .slider-dots {
        margin-top:12px;
    }

    .image-placeholder {
        font-size:110px;
    }

    .orbit {
        width:230px;
        height:230px;
    }

    .product-copy {
        width:100%;
        padding:12px 4px 10px;
        order:2;
    }

    .product-copy h1 {
        font-size:29px;
    }

    .product-price {
        font-size:29px;
        margin:18px 0 12px;
    }

    .hero-description {
        font-size:12px;
    }

    .hero-buttons {
        display:grid;
        grid-template-columns:1fr;
    }

    .primary,
    .ghost {
        text-align:center;
    }

    .trust {
        gap:7px;
        margin:12px 0 35px;
    }

    .trust-item {
        padding:11px 7px;
        gap:6px;
    }

    .trust-icon {
        width:27px;
        height:27px;
        font-size:12px;
        flex-shrink:0;
    }

    .trust-item strong {
        font-size:9px;
    }

    .trust-item span {
        font-size:8px;
    }

    .section h2 {
        font-size:22px;
    }

    .spec-card {
        padding:13px;
    }

    .spec-grid {
        grid-template-columns:repeat(2,minmax(0,1fr));
        gap:8px;
    }

    .spec-item {
        padding:13px 10px;
    }

    .spec-item strong {
        font-size:12px;
    }

    .description-card {
        padding:20px;
    }

    .product-grid {
        grid-template-columns:repeat(2,minmax(0,1fr));
        gap:9px;
    }

    .product-media {
        height:145px;
    }

    .product-info {
        padding:11px;
    }

    .product-info h3 {
        font-size:13px;
    }

    .related-price {
        font-size:16px;
    }

    .about {
        grid-template-columns:1fr;
        padding:20px;
        gap:10px;
    }

    .foot-inner {
        display:block;
    }

    .foot-links {
        margin-top:16px;
        flex-wrap:wrap;
    }

}

</style>
</head>

<body>

<!-- ANNOUNCEMENT -->

<div class="announce">
    <span><b>ASHISH MOBILE</b> &nbsp; Saraipali's mobile destination</span>
    <span>● Product availability updated by store</span>
</div>

<!-- HEADER -->

<header>

<div class="head-inner">

<a class="brandmark" href="index.php">
<?php $hasCustomLogo = (SHOP_LOGO !== '' && is_file(__DIR__ . '/' . SHOP_LOGO)); ?>
<span class="brand-icon <?=($hasCustomLogo ? 'has-logo' : '')?>">
<?php if ($hasCustomLogo): ?>
<img src="<?=h(SHOP_LOGO)?>" alt="<?=h(SHOP_NAME)?> Logo">
<?php else: ?>
✦
<?php endif; ?>
</span>

<span class="brand-name">
ASHISH MOBILE
<span>SMARTER CHOICE. BETTER VALUE.</span>
</span>

</a>

<nav>
   <a href="index.php">Home</a>
   <a href="index.php?condition=New#collection">New Mobile</a>
   <a href="index.php?condition=Second+Hand#collection">Old Mobile</a>
   <a href="index.php?category=Accessories#collection">Accessories</a>
   <a href="#about">More ▾</a>
</nav>

</div>

</header>

<main class="wrap">

<?php if (!$product): ?>

    <div class="not-found">
        <h1>Product Not Found!</h1>
        <p>This product is not available in our collection.</p>
        <a class="primary" href="index.php">← Back to Home</a>
    </div>

<?php else: ?>

<!-- BREADCRUMB -->

<div class="breadcrumb">
    <a href="index.php">Home</a>
    <span>›</span>
    <a href="index.php#collection">Mobiles</a>
    <span>›</span>
    <span><?=h($name)?></span>
</div>

<!-- PRODUCT HERO -->

<section class="product-hero">

    <div class="product-visual">

        <div class="orbit"></div>

        <?php if (!empty($mediaItems)): ?>
            <button type="button" class="expand-btn" id="openFullscreenBtn" title="Full Screen" aria-label="View full screen">⛶</button>
        <?php endif; ?>

        <?php if (count($mediaItems) > 1): ?>

            <div class="slider-track" id="productSlider">
                <?php foreach ($mediaItems as $idx => $media): ?>
                    <div class="slide-item">
                        <?php if ($media['type'] === 'video'): ?>
                            <video src="<?=h($media['src'])?>"
                                   controls
                                   playsinline
                                   preload="metadata"
                                   class="slider-video"></video>
                        <?php else: ?>
                            <img src="<?=h($media['src'])?>"
                                 data-index="<?= $idx ?>"
                                 class="zoomable-product-img"
                                 alt="<?=h($name)?> - Image <?=($idx + 1)?>"
                                 loading="<?= $idx === 0 ? 'eager' : 'lazy' ?>">
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="slider-dots" id="sliderDots" aria-label="Product media">
                <?php foreach ($mediaItems as $idx => $media): ?>
                    <button type="button"
                            class="slider-dot <?= $media['type'] === 'video' ? 'video-dot' : '' ?> <?= $idx === 0 ? 'active' : '' ?>"
                            data-index="<?= $idx ?>"
                            aria-label="<?= $media['type'] === 'video' ? 'Video' : 'Slide ' . ($idx + 1) ?>">
                        <?= $media['type'] === 'video' ? '▶' : '' ?>
                    </button>
                <?php endforeach; ?>
            </div>

        <?php elseif (count($mediaItems) === 1): ?>

            <?php if ($mediaItems[0]['type'] === 'video'): ?>
                <video src="<?=h($mediaItems[0]['src'])?>"
                       controls
                       playsinline
                       preload="metadata"
                       class="slider-video"></video>
            <?php else: ?>
                <img src="<?=h($mediaItems[0]['src'])?>"
                     data-index="0"
                     class="zoomable-product-img"
                     alt="<?=h($name)?>">
            <?php endif; ?>

        <?php else: ?>

            <div class="image-placeholder">📱</div>

        <?php endif; ?>

    </div>

    <div class="product-copy">

        <div class="eyebrow">
            <?=h($brand)?> · Premium Collection
        </div>

        <h1><?=h($name)?></h1>

        <div class="product-model">
            <?=h($model !== '' ? $model : $name)?>
        </div>

        <div class="product-price">
            <?=!empty($price)
                ? '₹'.number_format((float)$price)
                : 'Price on request'?>
        </div>

        <span class="product-status <?=$status === 'Sold' ? 'sold' : ''?>">
            <?=h($status)?>
        </span>

        <div class="hero-description">
            <?=nl2br(h($description))?>
        </div>

        <div class="hero-buttons">

            <?php if ($status !== 'Sold'): ?>

            <a class="primary whatsapp"
               href="https://wa.me/<?=h($whatsapp)?>?text=<?=$waMessage?>"
               target="_blank" rel="noopener">
                WhatsApp Enquiry ↗
            </a>

            <?php endif; ?>

            <a class="ghost" href="tel:+<?=h($whatsapp)?>">
                ☎ Call Store
            </a>

        </div>

    </div>

</section>

<!-- FULL SCREEN AMAZON-STYLE MEDIA VIEWER (PHOTOS + VIDEO) -->
<?php if (!empty($mediaItems)): ?>
<div class="fs-modal" id="fsModal" role="dialog" aria-modal="true" aria-label="Full screen product gallery">
    <div class="fs-top">
        <span class="fs-counter" id="fsCounter">1 / <?= count($mediaItems) ?></span>
        <div class="fs-actions">
            <button type="button" class="fs-btn" id="fsZoomBtn">🔍 Zoom</button>
            <button type="button" class="fs-btn" id="fsCloseBtn">✕ Close</button>
        </div>
    </div>

    <div class="fs-track" id="fsTrack">
        <?php foreach ($mediaItems as $idx => $media): ?>
            <div class="fs-slide" data-type="<?= h($media['type']) ?>">
                <?php if ($media['type'] === 'video'): ?>
                    <video src="<?=h($media['src'])?>" controls playsinline preload="metadata" class="fs-video"></video>
                <?php else: ?>
                    <img src="<?=h($media['src'])?>" alt="<?=h($name)?> full view <?=($idx + 1)?>">
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="fs-bottom">
        <div class="fs-hint">Tap image to zoom · Swipe to change</div>
        <?php if (count($mediaItems) > 1): ?>
            <div class="fs-thumbs" id="fsThumbs">
                <?php foreach ($mediaItems as $idx => $media): ?>
                    <button type="button"
                            class="fs-thumb <?= $idx === 0 ? 'active' : '' ?>"
                            data-index="<?= $idx ?>"
                            aria-label="<?= $media['type'] === 'video' ? 'View video' : 'View image ' . ($idx + 1) ?>">
                        <?php if ($media['type'] === 'video'): ?>
                            ▶ Video
                        <?php else: ?>
                            <img src="<?=h($media['src'])?>" alt="">
                        <?php endif; ?>
                    </button>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- TRUST SECTION -->

<div class="trust">

    <div class="trust-item">
        <div class="trust-icon">✓</div>
        <div>
            <strong>Stock Status</strong>
            <span><?=h($status)?></span>
        </div>
    </div>

    <div class="trust-item">
        <div class="trust-icon">⌕</div>
        <div>
            <strong>Product Details</strong>
            <span>Specifications available</span>
        </div>
    </div>

    <div class="trust-item">
        <div class="trust-icon">↗</div>
        <div>
            <strong>Direct Enquiry</strong>
            <span>Connect with our store</span>
        </div>
    </div>

</div>

<!-- SPECIFICATIONS -->

<section class="section">

    <div class="section-top">
        <div class="kicker">Product information</div>
        <h2>Technical Specifications</h2>
        <div class="sub">
            Complete information about <?=h($name)?>
        </div>
    </div>

    <div class="spec-card">

        <div class="spec-grid">

            <div class="spec-item">
                <span>Brand</span>
                <strong><?=h($brand)?></strong>
            </div>

            <div class="spec-item">
                <span>Product Name</span>
                <strong><?=h($name)?></strong>
            </div>

            <div class="spec-item">
                <span>RAM</span>
                <strong><?=h($ram)?></strong>
            </div>

            <div class="spec-item">
                <span>Storage</span>
                <strong><?=h($storage)?></strong>
            </div>

            <div class="spec-item">
                <span>Category</span>
                <strong><?=h($category)?></strong>
            </div>

            <div class="spec-item">
                <span>Condition</span>
                <strong><?=h($condition)?></strong>
            </div>

            <div class="spec-item">
                <span>Availability</span>
                <strong><?=h($status)?></strong>
            </div>

            <div class="spec-item">
                <span>Price</span>
                <strong>
                    <?=!empty($price)
                        ? '₹'.number_format((float)$price)
                        : 'Contact Store'?>
                </strong>
            </div>

        </div>

    </div>

</section>

<!-- DESCRIPTION -->

<section class="section">

    <div class="section-top">
        <div class="kicker">Know more</div>
        <h2>About This Product</h2>
    </div>

    <div class="description-card">

        <h3><?=h($name)?></h3>

        <p><?=h($description)?></p>

    </div>

</section>

<!-- RELATED PRODUCTS -->

<?php if (!empty($related)): ?>

<section class="section" id="related">

    <div class="section-top">

        <div class="kicker">You may also like</div>

        <h2>Related Smartphones</h2>

        <div class="sub">
            Explore more products from Ashish Mobile.
        </div>

    </div>

    <div class="product-grid">

        <?php foreach ($related as $rp): ?>

        <?php
            $relatedImage = detailImage($rp);
            $relatedId = trim((string)($rp['id'] ?? ''));
            $relatedStatus = $rp['status'] ?? 'Available';
        ?>

        <article class="product">

            <a class="product-link"
               href="./product.php?id=<?=urlencode($relatedId)?>">

                <div class="product-media">

                    <?php if ($relatedImage): ?>

                        <img src="<?=h($relatedImage)?>"
                             alt="<?=h($rp['name'] ?? 'Mobile Phone')?>"
                             loading="lazy">

                    <?php else: ?>

                        <div class="placeholder">📱</div>

                    <?php endif; ?>

                    <span class="stock <?=$relatedStatus === 'Sold' ? 'sold' : ''?>">
                        <?=h($relatedStatus)?>
                    </span>

                </div>

                <div class="product-info">

                    <div class="product-brand">
                        <?=h($rp['brand'] ?? 'Mobile')?>
                    </div>

                    <h3><?=h($rp['name'] ?? 'Mobile Phone')?></h3>

                    <div class="product-model">
                        <?=h($rp['model'] ?? $rp['category'] ?? 'Smartphone')?>
                    </div>

                    <div class="related-price">
                        <?=!empty($rp['price'])
                            ? '₹'.number_format((float)$rp['price'])
                            : 'Price on request'?>
                    </div>

                    <div class="enquire">
                        View Details →
                    </div>

                </div>

            </a>

        </article>

        <?php endforeach; ?>

    </div>

</section>

<?php endif; ?>

<?php endif; ?>

<!-- ABOUT AND CONTACT -->

<section class="about" id="about">

    <div>

        <div class="kicker">Come say hello</div>

        <h2>Visit Ashish Mobile</h2>

        <p>
            Looking for a smartphone?
            Contact our store to confirm current availability,
            colour, variant and final price before visiting.
        </p>

        <a class="primary"
           href="https://wa.me/<?=h($whatsapp)?>"
           target="_blank" rel="noopener">
            Message the Store ↗
        </a>

    </div>

    <div class="contact-card">

        <div>
            📍 &nbsp; <b>Address</b><br>
            <?=h(SHOP_ADDRESS)?>
        </div>

        <div>
            ☎ &nbsp; <b>Phone</b><br>
            +<?=h($whatsapp)?>
        </div>

        <div>
            ◷ &nbsp; <b>Store Hours</b><br>
            Please call to confirm today's timings.
        </div>

    </div>

</section>

</main>

<!-- FOOTER -->

<footer>

<div class="foot-inner">

    <div>

        <div class="foot-brand">✦ ASHISH MOBILE</div>

        <div class="foot-note">
            A smarter way to discover your next smartphone.<br>
            <?=h(SHOP_ADDRESS)?>
        </div>

    </div>

    <div class="foot-links">

        <a href="index.php">Home</a>
        <a href="index.php#collection">Collection</a>
        <a href="#about">Contact</a>

    </div>

</div>

</footer>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const slider = document.getElementById('productSlider');
    const dotsContainer = document.getElementById('sliderDots');
    const dots = dotsContainer ? Array.from(dotsContainer.querySelectorAll('.slider-dot')) : [];
    const inlineVideos = Array.from(document.querySelectorAll('.slider-video'));
    let currentIndex = 0;

    function pauseAllVideos(containerList) {
        containerList.forEach(v => {
            try { v.pause(); } catch (e) {}
        });
    }

    function setActiveDot(index) {
        if (currentIndex !== index) {
            pauseAllVideos(inlineVideos);
        }
        currentIndex = index;
        dots.forEach((dot, i) => {
            dot.classList.toggle('active', i === index);
        });
    }

    if (slider && dots.length > 0) {
        slider.addEventListener('scroll', function () {
            const width = slider.clientWidth;
            if (width > 0) {
                const index = Math.round(slider.scrollLeft / width);
                setActiveDot(index);
            }
        }, { passive: true });

        dots.forEach((dot, index) => {
            dot.addEventListener('click', function () {
                slider.scrollTo({
                    left: slider.clientWidth * index,
                    behavior: 'smooth'
                });
                setActiveDot(index);
            });
        });
    }

    // Full-Screen Amazon-Style Viewer Logic (Photos + Video)
    const fsModal = document.getElementById('fsModal');
    const fsTrack = document.getElementById('fsTrack');
    const fsCounter = document.getElementById('fsCounter');
    const fsCloseBtn = document.getElementById('fsCloseBtn');
    const fsZoomBtn = document.getElementById('fsZoomBtn');
    const openFullscreenBtn = document.getElementById('openFullscreenBtn');
    const zoomableImgs = Array.from(document.querySelectorAll('.zoomable-product-img'));
    const fsThumbs = Array.from(document.querySelectorAll('.fs-thumb'));
    const fsSlideEls = fsTrack ? Array.from(fsTrack.querySelectorAll('.fs-slide')) : [];
    const fsImgs = fsTrack ? Array.from(fsTrack.querySelectorAll('.fs-slide img')) : [];
    const fsVideos = fsTrack ? Array.from(fsTrack.querySelectorAll('.fs-slide video')) : [];

    if (!fsModal || !fsTrack || fsSlideEls.length === 0) return;

    function resetAllZoom() {
        fsImgs.forEach(img => img.classList.remove('zoomed'));
        if (fsZoomBtn) fsZoomBtn.textContent = '🔍 Zoom';
    }

    function updateFsState(index) {
        const total = fsSlideEls.length;
        if (fsCounter) fsCounter.textContent = (index + 1) + ' / ' + total;
        fsThumbs.forEach((thumb, i) => {
            thumb.classList.toggle('active', i === index);
        });
        const activeSlide = fsSlideEls[index];
        const isVideo = activeSlide && activeSlide.getAttribute('data-type') === 'video';
        if (fsZoomBtn) {
            fsZoomBtn.style.display = isVideo ? 'none' : 'inline-flex';
        }
        pauseAllVideos(fsVideos);
    }

    function openFullscreen(startIndex) {
        pauseAllVideos(inlineVideos);
        fsModal.classList.add('open');
        document.body.style.overflow = 'hidden';
        resetAllZoom();
        fsTrack.scrollLeft = fsTrack.clientWidth * startIndex;
        updateFsState(startIndex);
    }

    function closeFullscreen() {
        pauseAllVideos(fsVideos);
        fsModal.classList.remove('open');
        document.body.style.overflow = '';
        resetAllZoom();
    }

    zoomableImgs.forEach((img) => {
        img.addEventListener('click', function () {
            const idx = parseInt(this.getAttribute('data-index') || '0', 10);
            openFullscreen(idx);
        });
    });

    if (openFullscreenBtn) {
        openFullscreenBtn.addEventListener('click', function () {
            openFullscreen(currentIndex);
        });
    }

    if (fsCloseBtn) {
        fsCloseBtn.addEventListener('click', closeFullscreen);
    }

    // Toggle zoom on image tap
    fsImgs.forEach((img) => {
        img.addEventListener('click', function () {
            const willZoom = !this.classList.contains('zoomed');
            resetAllZoom();
            if (willZoom) {
                this.classList.add('zoomed');
                if (fsZoomBtn) fsZoomBtn.textContent = '⊖ Reset';
            }
        });
    });

    if (fsZoomBtn) {
        fsZoomBtn.addEventListener('click', function () {
            const width = fsTrack.clientWidth;
            const idx = width > 0 ? Math.round(fsTrack.scrollLeft / width) : 0;
            const activeSlide = fsSlideEls[idx];
            if (!activeSlide || activeSlide.getAttribute('data-type') === 'video') return;
            const activeImg = activeSlide.querySelector('img');
            if (!activeImg) return;
            const willZoom = !activeImg.classList.contains('zoomed');
            resetAllZoom();
            if (willZoom) {
                activeImg.classList.add('zoomed');
                fsZoomBtn.textContent = '⊖ Reset';
            }
        });
    }

    // Sync thumbnails & counter when swiping in full screen
    let lastFsIndex = -1;
    fsTrack.addEventListener('scroll', function () {
        const width = fsTrack.clientWidth;
        if (width > 0) {
            const idx = Math.round(fsTrack.scrollLeft / width);
            if (idx !== lastFsIndex) {
                lastFsIndex = idx;
                updateFsState(idx);
            }
        }
    }, { passive: true });

    // Click thumbnail in full screen
    fsThumbs.forEach((thumb, index) => {
        thumb.addEventListener('click', function () {
            resetAllZoom();
            fsTrack.scrollTo({
                left: fsTrack.clientWidth * index,
                behavior: 'smooth'
            });
            lastFsIndex = index;
            updateFsState(index);
        });
    });

    // Close on Escape key
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && fsModal.classList.contains('open')) {
            closeFullscreen();
        }
    });
});
</script>

</body>
</html>