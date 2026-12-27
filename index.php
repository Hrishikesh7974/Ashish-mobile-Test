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
if (!defined('SHOP_MAP_URL')) define('SHOP_MAP_URL', 'https://maps.app.goo.gl/NyozD9VeCKnR7Bbr8');
if (!defined('OWNER_NAME')) define('OWNER_NAME', 'Ashish Agrawal');
if (!defined('OWNER_ROLE')) define('OWNER_ROLE', 'Founder & Proprietor · Ashish Mobile');
if (!defined('OWNER_PHOTO')) define('OWNER_PHOTO', 'uploads/owner.jpg'); // <-- Owner ki photo ka path
if (!defined('SHOP_PHOTO')) define('SHOP_PHOTO', 'uploads/shop.jpg');    // <-- Shop ki photo ka path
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

// Built-in crisp Brand Logos for all 16 brands (works 100% offline/online without broken CDN icons)
function render_brand_logo(string $brandName): string {
    $key = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $brandName));
    foreach (['svg', 'png', 'webp', 'jpg'] as $ext) {
        $localPath = 'uploads/brands/' . $key . '.' . $ext;
        if (is_file(__DIR__ . '/' . $localPath)) {
            return '<img src="' . h($localPath) . '" alt="' . h($brandName) . ' logo" loading="lazy">';
        }
    }

    $logos = [
        'Apple' => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M18.71 19.5c-.83 1.24-1.71 2.45-3.05 2.47-1.34.03-1.77-.79-3.29-.79-1.53 0-2 .77-3.27.82-1.31.05-2.3-1.32-3.14-2.53C4.25 17 2.94 12.45 4.7 9.39c.87-1.52 2.43-2.48 4.12-2.51 1.28-.02 2.5.87 3.29.87.78 0 2.26-1.07 3.81-.91.65.03 2.47.26 3.64 1.98-.09.06-2.17 1.28-2.15 3.81.03 3.02 2.65 4.03 2.68 4.04-.03.07-.42 1.44-1.38 2.83M15.96 6.32c.67-.81 1.12-1.94 1-3.07-.96.04-2.13.64-2.82 1.45-.61.7-.115 1.85-1.01 2.96 1.07.08 2.16-.53 2.83-1.34z"/></svg>',

        'Samsung' => '<svg viewBox="0 0 64 22" fill="currentColor" aria-hidden="true"><ellipse cx="32" cy="11" rx="30" ry="9.5" transform="rotate(-8 32 11)"/><text x="32" y="13.8" fill="#ffffff" font-family="Arial,sans-serif" font-weight="900" font-size="7.4" letter-spacing="0.6" text-anchor="middle">SAMSUNG</text></svg>',

        'Vivo' => '<svg viewBox="0 0 56 20" fill="currentColor" aria-hidden="true"><text x="28" y="15.5" font-family="Arial,sans-serif" font-weight="800" font-size="16" letter-spacing="1" text-anchor="middle">vivo</text></svg>',

        'OPPO' => '<svg viewBox="0 0 60 20" fill="currentColor" aria-hidden="true"><text x="30" y="15" font-family="Arial,sans-serif" font-weight="700" font-size="14.5" letter-spacing="1.4" text-anchor="middle">oppo</text></svg>',

        'Xiaomi' => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><rect x="2" y="2" width="20" height="20" rx="5.5"/><path fill="#ffffff" d="M6.5 8.5h5.2c1.5 0 2.3.8 2.3 2.3v4.7h-2v-4.3c0-.5-.3-.8-.8-.8H8.5v5.1h-2V8.5zm3.1 2.9h1.6v4.1H9.6v-4.1zm5.9-2.9h2v7h-2v-7z"/></svg>',

        'Redmi' => '<svg viewBox="0 0 60 20" fill="currentColor" aria-hidden="true"><text x="30" y="15" font-family="Arial,sans-serif" font-weight="900" font-size="13.5" letter-spacing="0.4" text-anchor="middle">Redmi</text></svg>',

        'Realme' => '<svg viewBox="0 0 62 20" fill="currentColor" aria-hidden="true"><text x="31" y="15" font-family="Arial,sans-serif" font-weight="800" font-size="13.2" letter-spacing="0.3" text-anchor="middle">realme</text></svg>',

        'OnePlus' => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M4 6h11v2H6v10h10v-5h2v7H4V6zm13-3h2v3h3v2h-3v3h-2V8h-3V6h3V3zm-7.5 6.5h2V16h-2v-4.7l-1.3.8-.9-1.5 2.2-1.1z"/></svg>',

        'Motorola' => '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path fill="#ffffff" d="M8.7 6.3L6.2 17h1.4l1.3-4.6c.3-1 .9-1.5 1.5-1.5.6 0 1 .5 1.3 1.5l.3 1 .3-1c.3-1 .7-1.5 1.3-1.5.6 0 1.2.5 1.5 1.5l1.3 4.6h1.4L15.3 6.3 12 13.7 8.7 6.3z"/></svg>',

        'iQOO' => '<svg viewBox="0 0 56 20" fill="currentColor" aria-hidden="true"><text x="28" y="15.2" font-family="Arial,sans-serif" font-weight="900" font-size="14.5" letter-spacing="0.8" text-anchor="middle">iQOO</text></svg>',

        'POCO' => '<svg viewBox="0 0 60 20" fill="currentColor" aria-hidden="true"><text x="30" y="15" font-family="Arial,sans-serif" font-weight="900" font-size="14" letter-spacing="1.2" text-anchor="middle">POCO</text></svg>',

        'Nothing' => '<svg viewBox="0 0 64 20" fill="currentColor" aria-hidden="true"><text x="32" y="14.2" font-family="monospace" font-weight="700" font-size="11.2" letter-spacing="0.8" text-anchor="middle">NOTHING</text></svg>',

        'Infinix' => '<svg viewBox="0 0 62 20" fill="currentColor" aria-hidden="true"><text x="31" y="15" font-family="Arial,sans-serif" font-weight="800" font-size="13.5" letter-spacing="0.4" text-anchor="middle">Infinix</text></svg>',

        'Tecno' => '<svg viewBox="0 0 62 20" fill="currentColor" aria-hidden="true"><text x="31" y="15" font-family="Arial,sans-serif" font-weight="900" font-size="13.5" letter-spacing="0.9" text-anchor="middle">TECNO</text></svg>',

        'Nokia' => '<svg viewBox="0 0 62 20" fill="currentColor" aria-hidden="true"><text x="31" y="15" font-family="Arial,sans-serif" font-weight="900" font-size="13.2" letter-spacing="1.4" text-anchor="middle">NOKIA</text></svg>',
    ];

    if (isset($logos[$brandName])) {
        return $logos[$brandName];
    }

    return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2.5"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>';
}

// Latest added products will always appear first
$all = array_reverse(products());
$brands = ['Apple','Samsung','Vivo','OPPO','Xiaomi','Redmi','Realme','OnePlus','Motorola','iQOO','POCO','Nothing','Infinix','Tecno','Nokia','Other'];
$categories = ['Smartphones','iPhone','Android Phones','Keypad Phones','Second Hand','Accessories','Tablets'];
$brand = trim($_GET['brand'] ?? '');
$category = trim($_GET['category'] ?? '');
$status = trim($_GET['status'] ?? '');
$condition = trim($_GET['condition'] ?? '');
$q = trim($_GET['q'] ?? '');

$filteredItems = array_values(array_filter($all, function($p) use ($brand,$category,$status,$condition,$q) {
    if ($condition !== '' && strcasecmp($p['condition'] ?? '', $condition) !== 0) return false;
    if ($brand !== '' && strcasecmp($p['brand'] ?? '', $brand) !== 0) return false;
    if ($category !== '' && strcasecmp($p['category'] ?? '', $category) !== 0) return false;
    if ($status !== '' && ($p['status'] ?? '') !== $status) return false;
    if ($q !== '' && stripos(($p['name'] ?? '').' '.($p['brand'] ?? '').' '.($p['model'] ?? ''), $q) === false) return false;
    return true;
}));

// Pagination Logic (10 mobiles per page)
$perPage = 10;
$totalFiltered = count($filteredItems);
$totalPages = max(1, (int)ceil($totalFiltered / $perPage));
$currentPage = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
if ($currentPage > $totalPages) {
    $currentPage = $totalPages;
}
$offset = ($currentPage - 1) * $perPage;
$items = array_slice($filteredItems, $offset, $perPage);

// Helper to keep existing filters in pagination links
function page_url(int $pageNum): string {
    $params = $_GET;
    $params['page'] = $pageNum;
    return '?' . http_build_query($params) . '#collection';
}

// Prepare lightweight JSON data for instant search suggestions
$searchIndex = array_map(function($p) {
    $img = (!empty($p['image']) && is_file(__DIR__ . '/' . $p['image'])) ? $p['image'] : '';
    return [
        'id'     => (string)($p['id'] ?? ''),
        'name'   => (string)($p['name'] ?? ''),
        'brand'  => (string)($p['brand'] ?? ''),
        'model'  => (string)($p['model'] ?? ''),
        'price'  => !empty($p['price']) ? '₹' . number_format((float)$p['price']) : 'Price on request',
        'status' => (string)($p['status'] ?? 'Available'),
        'image'  => $img
    ];
}, $all);

$availableProducts = array_values(array_filter($all, fn($p) => ($p['status'] ?? '') === 'Available'));
$availableCount = count($availableProducts);
$soldCount = count(array_filter($all, fn($p) => ($p['status'] ?? '') === 'Sold'));

// Top 3 Deals for Hero Auto-Slider:
$markedTopDeals = array_values(array_filter($all, function($p) {
    return !empty($p['top_deal']) && $p['top_deal'] !== '0' && $p['top_deal'] !== 'false';
}));

if (count($markedTopDeals) > 0) {
    $topDeals = array_slice($markedTopDeals, 0, 3);
} else {
    $withImg = array_values(array_filter($availableProducts, fn($p) => !empty($p['image']) && is_file(__DIR__ . '/' . $p['image'])));
    $topDeals = array_slice(count($withImg) >= 3 ? $withImg : ($availableProducts ?: $all), 0, 3);
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=h(SHOP_NAME)?> | Premium Smartphones in Saraipali</title>
<meta name="description" content="Discover smartphones, latest models and accessories at Ashish Mobile, Saraipali. Browse available stock and enquire on WhatsApp.">
<meta name="theme-color" content="#090e1b">
<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700;800&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
:root{--ink:#0b1020;--navy:#101a31;--blue:#315efb;--blue2:#6b8cff;--gold:#d6b779;--muted:#718096;--line:#e9edf4;--paper:#f6f8fc;--white:#fff}
*{box-sizing:border-box}html{scroll-behavior:smooth}body{margin:0;background:var(--paper);color:var(--ink);font-family:'DM Sans',Arial,sans-serif}a{text-decoration:none;color:inherit}
.announce{background:#080d19;color:#dbe4ff;padding:9px 5%;display:flex;justify-content:center;gap:22px;flex-wrap:wrap;font-size:11px;letter-spacing:.08em;text-transform:uppercase}.announce b{color:var(--gold);font-weight:700}
header{background:#fff;border-bottom:1px solid var(--line);position:sticky;top:0;z-index:20}.head-inner{max-width:1240px;margin:auto;padding:17px 24px;display:flex;align-items:center;justify-content:space-between;gap:24px}
.brandmark{display:flex;align-items:center;gap:11px}.brand-icon{width:42px;height:42px;border-radius:13px;background:linear-gradient(145deg,#172747,#315efb);display:grid;place-items:center;color:#fff;font-size:22px;box-shadow:0 7px 18px #315efb30;overflow:hidden;flex-shrink:0}.brand-icon.has-logo{background:#fff;border:1px solid var(--line);box-shadow:0 4px 12px rgba(11,16,32,.06)}.brand-icon img{width:100%;height:100%;object-fit:contain;padding:3px;display:block}.brand-name{font-family:Manrope,sans-serif;font-weight:800;font-size:19px;letter-spacing:-.04em}.brand-name span{display:block;font-family:'DM Sans';font-size:9px;letter-spacing:.24em;color:#8490a6;text-transform:uppercase;margin-top:1px}
nav{display:flex;align-items:center;gap:27px;font-size:13px;font-weight:700;color:#45516a}nav a:hover{color:var(--blue)}.head-actions{display:flex;align-items:center;gap:10px}.call{border:1px solid #e3e8f1;border-radius:30px;padding:10px 15px;font-size:12px;font-weight:800}
.wrap{max-width:1240px;margin:auto;padding:0 24px}

/* Hero Section + Top 3 Deals Auto-Slider */
.hero{padding:36px 0 28px}
.hero-panel{min-height:430px;border-radius:25px;overflow:hidden;position:relative;background:radial-gradient(ellipse at 78% 42%,#263f7c 0,#15284d 28%,#0b1429 62%,#080e1d 100%);color:white;display:grid;grid-template-columns:1.05fr .95fr;align-items:center;gap:28px;padding:44px 5.5%;box-shadow:0 25px 55px #10234b22}
.hero-panel:before{content:"";position:absolute;width:480px;height:480px;border:1px solid #ffffff15;border-radius:50%;right:6%;top:-40px;box-shadow:0 0 0 35px #ffffff08,0 0 0 75px #ffffff05;pointer-events:none}
.hero-copy{position:relative;z-index:2;max-width:540px}
.eyebrow{font-size:10px;letter-spacing:.22em;text-transform:uppercase;color:#d8bd82;font-weight:800;display:flex;align-items:center;gap:10px}
.eyebrow:before{content:"";width:28px;height:1px;background:var(--gold)}
h1{font-family:Manrope,sans-serif;font-size:clamp(32px,4.4vw,54px);line-height:1.08;letter-spacing:-.045em;margin:16px 0 14px}
.hero-copy p{max-width:460px;color:#c2cce0;line-height:1.7;font-size:13.5px;margin:0}
.hero-actions-row{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:22px}
.primary{display:inline-flex;align-items:center;justify-content:center;gap:9px;background:linear-gradient(135deg,#4773ff,#2c55e8);color:#fff;padding:13px 20px;border-radius:11px;font-size:12px;font-weight:800;box-shadow:0 10px 22px #315efb45;transition:.2s}
.primary:hover{transform:translateY(-1px)}
.hero-icon-btn{width:42px;height:42px;border-radius:11px;background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.18);color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:16px;transition:.2s}
.hero-icon-btn:hover{background:rgba(255,255,255,.2);transform:translateY(-1px)}
.hero-emi-note{display:flex;align-items:center;gap:7px;font-size:11.5px;font-weight:700;color:#d8bd82;margin-top:16px}
.hero-stats{display:flex;align-items:center;gap:28px;margin-top:18px;padding-top:16px;border-top:1px solid rgba(255,255,255,.12)}
.hero-stat strong{display:block;font-family:Manrope,sans-serif;font-size:24px;font-weight:800;line-height:1.1;color:#fff}
.hero-stat span{display:block;font-size:11px;color:#9fb0d1;margin-top:3px}

/* Slider Visual & Floating Featured Deal Card */
.hero-slider-wrap{position:relative;z-index:2;width:100%;max-width:390px;margin:0 auto;user-select:none}
.deal-stage{position:relative;height:265px;display:flex;align-items:center;justify-content:center}
.deal-glow{position:absolute;width:270px;height:270px;border-radius:50%;background:radial-gradient(circle,rgba(71,115,255,.42) 0%,rgba(49,94,251,.12) 55%,transparent 75%);border:1px solid rgba(255,255,255,.12)}
.deal-slide-img{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;opacity:0;transform:scale(.94) translateY(6px);transition:opacity .45s ease,transform .45s ease;pointer-events:none}
.deal-slide-img.active{opacity:1;transform:scale(1) translateY(0);pointer-events:auto}
.deal-slide-img img{width:100%;height:100%;max-height:255px;max-width:100%;object-fit:contain;border-radius:16px;filter:drop-shadow(0 18px 26px rgba(0,0,0,.55))}
.deal-slide-img .deal-emoji{font-size:100px;filter:drop-shadow(0 14px 20px rgba(0,0,0,.45))}
.deal-dots{display:flex;justify-content:center;align-items:center;gap:6px;margin:8px 0 14px}
.deal-dot{width:7px;height:7px;border-radius:99px;background:rgba(255,255,255,.32);border:0;padding:0;cursor:pointer;transition:all .3s ease}
.deal-dot.active{width:22px;background:#6b8cff}
.deal-card{display:block;background:#fff;color:var(--ink);border-radius:16px;padding:15px 17px;box-shadow:0 18px 38px rgba(4,9,24,.45);border:1px solid rgba(255,255,255,.9)}
.deal-card-top{display:flex;align-items:center;justify-content:space-between;gap:10px}
.deal-kicker{font-size:9px;letter-spacing:.16em;text-transform:uppercase;color:var(--blue);font-weight:900}
.deal-view{font-size:11px;font-weight:800;color:#45516a;display:inline-flex;align-items:center;gap:3px}
.deal-view:hover{color:var(--blue)}
.deal-title{font-family:Manrope,sans-serif;font-size:17px;font-weight:800;letter-spacing:-.02em;margin:4px 0 2px;color:var(--ink);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.deal-sub{font-size:11px;color:var(--muted);margin-bottom:10px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.deal-price-row{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.deal-price{font-family:Manrope,sans-serif;font-size:20px;font-weight:900;letter-spacing:-.03em;color:var(--ink)}
.deal-pill{background:#eef3ff;color:var(--blue);font-size:10px;font-weight:800;padding:4px 10px;border-radius:20px}
.deal-pill.sold{background:#ffe9e9;color:#a33333}

.trust{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin:22px 0 48px}.trust-item{background:white;border:1px solid var(--line);border-radius:13px;padding:17px 20px;display:flex;align-items:center;gap:13px}.trust-icon{width:37px;height:37px;display:grid;place-items:center;background:#edf2ff;color:var(--blue);border-radius:10px;font-size:17px}.trust-item strong{display:block;font-size:12px}.trust-item span{font-size:10px;color:var(--muted)}
.section{padding:0 0 48px}.section-top{display:flex;align-items:end;justify-content:space-between;gap:15px;margin-bottom:20px}.kicker{font-size:9px;letter-spacing:.2em;color:var(--blue);font-weight:800;text-transform:uppercase}.section h2{font-family:Manrope,sans-serif;font-size:27px;letter-spacing:-.04em;margin:7px 0 0}.sub{color:var(--muted);font-size:12px;margin-top:6px}

/* Brand Grid with Built-in Crisp Brand Logos */
.brand-grid{display:grid;grid-template-columns:repeat(8,1fr);gap:10px}
.brand-chip{background:white;border:1px solid var(--line);border-radius:14px;text-align:center;padding:14px 6px;font-size:11px;font-weight:800;transition:.2s;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:8px}
.brand-chip:hover,.brand-chip.active{border-color:#aabaff;transform:translateY(-2px);box-shadow:0 8px 20px #315efb15;color:var(--blue)}
.brand-chip.active{background:#f3f6ff;border-color:var(--blue)}
.brand-logo-box{width:62px;height:34px;border-radius:10px;background:#f4f7fc;display:flex;align-items:center;justify-content:center;color:var(--navy);padding:0 6px;transition:.2s}
.brand-chip:hover .brand-logo-box,.brand-chip.active .brand-logo-box{background:#e6eeff;color:var(--blue)}
.brand-logo-box img{max-width:100%;max-height:22px;object-fit:contain;display:block}
.brand-logo-box svg{width:100%;height:21px;display:block}
.brand-label{line-height:1.2}

.toolbar{background:white;border:1px solid var(--line);border-radius:14px;padding:13px;display:flex;gap:9px;flex-wrap:wrap;margin:22px 0 18px}.toolbar input,.toolbar select{border:1px solid #e5e9f1;background:#fbfcff;border-radius:8px;padding:12px 13px;font:inherit;font-size:12px;min-width:140px;flex:1;outline:none}.toolbar input:focus,.toolbar select:focus{border-color:#8ca5ff}.filter-btn{background:var(--ink);color:#fff;border:0;border-radius:8px;padding:0 19px;font-weight:800;font-size:12px;cursor:pointer}.reset{padding:12px 14px;color:#526078;font-size:12px;font-weight:700}

/* Search Suggestions Dropdown */
.search-box{position:relative;flex:1.4;min-width:210px;display:flex}
.search-box input{width:100%;flex:1}
.suggest-list{position:absolute;top:calc(100% + 6px);left:0;right:0;background:#fff;border:1px solid #d9e1f2;border-radius:12px;box-shadow:0 16px 38px #0b10201f;z-index:35;max-height:310px;overflow-y:auto;display:none}
.suggest-list.open{display:block}
.suggest-item{display:flex;align-items:center;gap:11px;padding:10px 13px;border-bottom:1px solid var(--line);transition:.15s;cursor:pointer}
.suggest-item:last-child{border-bottom:0}
.suggest-item:hover,.suggest-item.active{background:#f1f5ff}
.suggest-thumb{width:38px;height:38px;border-radius:8px;background:#f4f7fc;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden;font-size:18px}
.suggest-thumb img{width:100%;height:100%;object-fit:contain;padding:3px}
.suggest-meta{flex:1;min-width:0}
.suggest-title{font-size:12px;font-weight:800;color:var(--ink);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.suggest-sub{font-size:10px;color:var(--muted);margin-top:2px}
.suggest-right{text-align:right;flex-shrink:0}
.suggest-price{font-size:12px;font-weight:900;color:var(--blue)}
.suggest-badge{display:inline-block;font-size:8px;font-weight:800;text-transform:uppercase;padding:2px 6px;border-radius:20px;background:#e5f8ee;color:#167348;margin-top:2px}
.suggest-badge.sold{background:#ffe9e9;color:#a33333}
.suggest-footer{display:block;text-align:center;padding:9px;font-size:11px;font-weight:800;color:var(--blue);background:#f8faff;border-top:1px solid var(--line)}

.product-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:17px}.product{background:white;border:1px solid var(--line);border-radius:15px;overflow:hidden;transition:.22s;position:relative}.product:hover{transform:translateY(-4px);box-shadow:0 16px 35px #182c5415;border-color:#d4ddf3}.product-media{height:205px;background:linear-gradient(145deg,#f7f9fd,#edf1f8);display:flex;align-items:center;justify-content:center;position:relative;overflow:hidden}.product-media img{width:100%;height:100%;object-fit:contain;padding:13px;transition:.25s}.product:hover .product-media img{transform:scale(1.04)}.placeholder{font-size:58px;filter:drop-shadow(0 12px 10px #1a2a4b20)}.stock{position:absolute;left:12px;top:12px;font-size:9px;letter-spacing:.06em;text-transform:uppercase;font-weight:900;padding:6px 9px;border-radius:30px;background:#e5f8ee;color:#167348}.stock.sold{background:#ffe9e9;color:#a33333}.product-info{padding:15px}.product-brand{font-size:9px;letter-spacing:.16em;text-transform:uppercase;color:#8290a8;font-weight:900}.product h3{font-family:Manrope,sans-serif;font-size:15px;margin:6px 0 4px;letter-spacing:-.02em}.model{font-size:10px;color:#8290a0;min-height:14px}.price{font-size:19px;font-weight:900;letter-spacing:-.04em;margin:13px 0}.enquire{display:flex;justify-content:center;align-items:center;width:100%;padding:11px;border-radius:8px;background:#eff3ff;color:#315efb;font-size:11px;font-weight:900}.enquire:hover{background:var(--blue);color:white}.product-detail-link{display:block;color:inherit}.product-detail-link:hover h3{color:var(--blue)}.detail-cta{margin-top:10px;background:#eaf0ff;color:#244bd3}.product-contact{padding:0 15px 15px}.product-contact .enquire{background:#eff3ff}.empty{background:white;border:1px dashed #cbd5e1;border-radius:15px;text-align:center;padding:45px 15px;color:var(--muted)}.empty strong{display:block;color:var(--ink);font-size:17px;margin-bottom:7px}

/* Pagination Styles */
.pagination{display:flex;justify-content:center;align-items:center;gap:8px;flex-wrap:wrap;margin-top:32px}
.page-btn{min-width:38px;height:38px;padding:0 12px;border-radius:10px;background:#fff;border:1px solid var(--line);color:var(--ink);font-size:12px;font-weight:800;display:inline-flex;align-items:center;justify-content:center;transition:.2s}
.page-btn:hover{border-color:#aabaff;color:var(--blue);transform:translateY(-1px)}
.page-btn.active{background:var(--blue);border-color:var(--blue);color:#fff;box-shadow:0 8px 18px #315efb35}
.page-dots{color:var(--muted);font-size:13px;font-weight:700;padding:0 4px}

/* Visit Store + Shop Owner + Shop Photo Section */
.about{background:#fff;border:1px solid var(--line);border-radius:18px;padding:28px;display:grid;grid-template-columns:1.05fr .95fr;gap:28px;align-items:center;margin-bottom:48px}
.about h2{font-family:Manrope,sans-serif;margin:8px 0;font-size:25px}
.about p{font-size:12px;color:var(--muted);line-height:1.8}
.owner-box{display:flex;align-items:center;gap:18px;background:#f7f9fe;border:1px solid #e4eaf8;border-radius:16px;padding:14px 18px;margin:18px 0 22px}
.owner-avatar{width:96px;height:96px;border-radius:50%;object-fit:cover;object-position:center top;border:3.5px solid #fff;box-shadow:0 8px 22px #315efb2b;flex-shrink:0;background:#e8eefc;display:grid;place-items:center;font-size:36px}
.owner-info strong{display:block;font-family:Manrope,sans-serif;font-size:16px;font-weight:800;color:var(--ink)}
.owner-info span{display:block;font-size:12px;font-weight:700;color:var(--blue);margin-top:3px}
.owner-info small{display:block;font-size:11px;color:var(--muted);margin-top:4px;line-height:1.4}
.contact-card{background:#f5f7fc;border-radius:15px;padding:18px;border:1px solid #e8edf7}
.shop-photo-wrap{display:block;width:100%;height:195px;border-radius:12px;overflow:hidden;margin-bottom:15px;position:relative;background:#e8eefc;border:1px solid #dfe6f5}
.shop-photo-wrap img{width:100%;height:100%;object-fit:cover;display:block;transition:.3s}
.shop-photo-wrap:hover img{transform:scale(1.03)}
.shop-photo-badge{position:absolute;left:10px;bottom:10px;background:rgba(11,16,32,.78);backdrop-filter:blur(4px);color:#fff;font-size:10px;font-weight:800;letter-spacing:.05em;padding:5px 10px;border-radius:20px}
.contact-card .info-row{margin:10px 0;font-size:12px;color:#536078;line-height:1.6}
.contact-card .info-row:last-child{margin-bottom:0}
.contact-card b{color:#172033}
.inline-map-link{display:inline-flex;align-items:center;gap:4px;color:var(--blue);font-weight:800;font-size:11px;margin-top:4px}
.inline-map-link:hover{text-decoration:underline}

footer{background:#080e1d;color:#dce4f5;padding:35px 24px}.foot-inner{max-width:1240px;margin:auto;display:flex;justify-content:space-between;gap:20px;flex-wrap:wrap}.foot-brand{font-family:Manrope;font-weight:900;font-size:18px}.foot-note{font-size:11px;color:#93a0b8;line-height:1.8;margin-top:8px}.foot-links{display:flex;gap:18px;align-items:center;font-size:11px;color:#bdc8dc}
@media(max-width:900px){nav{gap:13px}.brand-grid{grid-template-columns:repeat(4,1fr)}.product-grid{grid-template-columns:repeat(3,1fr)}.hero-panel{grid-template-columns:1fr .95fr;padding:36px 5%}}
@media(max-width:650px){.announce{font-size:9px;gap:9px}.head-inner{padding:12px 16px;flex-wrap:wrap}.brand-name{font-size:17px}nav{order:3;width:100%;overflow:auto;gap:20px;padding:7px 0 2px}nav a{white-space:nowrap}.head-actions{margin-left:auto}.call{font-size:10px;padding:9px 11px}.wrap{padding:0 15px}.hero{padding:20px 0 18px}.hero-panel{display:block;min-height:0;padding:26px 20px 22px;border-radius:20px}.hero-copy{max-width:none}.hero-copy p{font-size:12px}.hero-actions-row{margin-top:16px}.hero-actions-row .primary{flex:1}.hero-stats{justify-content:space-between;margin-top:15px;padding-top:14px;margin-bottom:18px}.hero-slider-wrap{max-width:none}.deal-stage{height:245px}.deal-slide-img img{width:100%;height:100%;max-height:235px;max-width:100%}.deal-card{padding:14px 15px}.deal-title{font-size:16px}.deal-price{font-size:18px}.trust{gap:7px;margin:10px 0 38px}.trust-item{padding:11px 8px;gap:7px}.trust-icon{width:29px;height:29px;font-size:13px}.trust-item strong{font-size:9px}.trust-item span{font-size:8px}.section{padding-bottom:36px}.section h2{font-size:22px}.brand-grid{grid-template-columns:repeat(4,1fr);gap:7px}.brand-chip{padding:11px 4px;font-size:10px;gap:6px}.brand-logo-box{width:54px;height:30px;padding:0 4px}.brand-logo-box svg{height:18px}.toolbar{padding:9px;gap:7px}.search-box{flex-basis:100%}.toolbar select{min-width:calc(50% - 5px);font-size:10px}.filter-btn{padding:12px 15px;flex:1}.product-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}.product-media{height:145px}.product-info{padding:11px}.product h3{font-size:13px}.price{font-size:17px;margin:10px 0}.product-brand{font-size:8px}.pagination{margin-top:24px;gap:6px}.page-btn{min-width:34px;height:34px;padding:0 10px;font-size:11px}.about{grid-template-columns:1fr;padding:20px;gap:18px}.owner-box{gap:14px;padding:12px 14px}.owner-avatar{width:82px;height:82px;font-size:30px}.shop-photo-wrap{height:165px}.foot-inner{display:block}.foot-links{margin-top:16px;flex-wrap:wrap}}
</style>
</head>
<body>
<div class="announce"><span><b>ASHISH MOBILE</b> &nbsp; Saraipali's mobile destination</span><span>● Product availability updated by store</span></div>
<header><div class="head-inner">
 <a class="brandmark" href="index.php">
   <?php $hasCustomLogo = (SHOP_LOGO !== '' && is_file(__DIR__ . '/' . SHOP_LOGO)); ?>
   <span class="brand-icon <?=($hasCustomLogo ? 'has-logo' : '')?>">
     <?php if ($hasCustomLogo): ?>
       <img src="<?=h(SHOP_LOGO)?>" alt="<?=h(SHOP_NAME)?> Logo">
     <?php else: ?>
       ✦
     <?php endif; ?>
   </span>
   <span class="brand-name">ASHISH MOBILE<span>SMARTER CHOICE. BETTER VALUE.</span></span>
 </a>
<nav>
   <a href="index.php">Home</a>
   <a href="index.php?condition=New#collection">New Mobile</a>
   <a href="index.php?condition=Second+Hand#collection">Old Mobile</a>
   <a href="index.php?category=Accessories#collection">Accessories</a>
   <a href="#about">More ▾</a>
</nav>
</div></header>
<main class="wrap">
<section class="hero"><div class="hero-panel">
 <div class="hero-copy">
   <div class="eyebrow">Ashish Mobile · Saraipali</div>
   <h1>Latest Phones.<br>Trusted Deals.</h1>
   <p>New smartphones, certified second-hand phones &amp; accessories at best prices in Saraipali. Check live stock and book on WhatsApp.</p>
   <div class="hero-actions-row">
     <a class="primary" href="#collection">Browse Phones <span>→</span></a>
     <a class="hero-icon-btn" href="tel:+91<?=h(SHOP_PHONE)?>" title="Call Store">📞</a>
     <a class="hero-icon-btn" href="<?=h(SHOP_MAP_URL)?>" target="_blank" rel="noopener noreferrer" title="Store Location">📍</a>
     <a class="hero-icon-btn" href="https://wa.me/91<?=h(SHOP_PHONE)?>" title="Chat on WhatsApp">💬</a>
   </div>
   <div class="hero-emi-note">₹ &nbsp; Easy exchange &amp; finance options available at store</div>
   <div class="hero-stats">
   </div>
 </div>

 <?php if ($topDeals): ?>
 <div class="hero-slider-wrap" id="heroDealSlider">
   <div class="deal-stage" id="dealStage">
     <div class="deal-glow"></div>
     <?php foreach ($topDeals as $idx => $deal): ?>
       <a class="deal-slide-img <?=($idx === 0 ? 'active' : '')?>" href="product.php?id=<?=urlencode((string)($deal['id'] ?? ''))?>" data-slide="<?=$idx?>">
         <?php if (!empty($deal['image']) && is_file(__DIR__ . '/' . $deal['image'])): ?>
           <img src="<?=h($deal['image'])?>" alt="<?=h($deal['name'] ?? 'Top Deal')?>">
         <?php else: ?>
           <div class="deal-emoji">📱</div>
         <?php endif; ?>
       </a>
     <?php endforeach; ?>
   </div>

   <?php if (count($topDeals) > 1): ?>
   <div class="deal-dots" id="dealDots">
     <?php foreach ($topDeals as $idx => $deal): ?>
       <button type="button" class="deal-dot <?=($idx === 0 ? 'active' : '')?>" data-dot="<?=$idx?>" aria-label="Show deal <?=$idx + 1?>"></button>
     <?php endforeach; ?>
   </div>
   <?php endif; ?>

   <?php $firstDeal = $topDeals[0]; ?>
   <a class="deal-card" id="dealCard" href="product.php?id=<?=urlencode((string)($firstDeal['id'] ?? ''))?>">
     <div class="deal-card-top">
       <span class="deal-kicker">Featured Deal</span>
       <span class="deal-view">View &rsaquo;</span>
     </div>
     <div class="deal-title" id="dealTitle"><?=h($firstDeal['name'] ?? 'Smartphone')?></div>
     <div class="deal-sub" id="dealSub"><?=h(trim(($firstDeal['brand'] ?? '') . ' · ' . ($firstDeal['model'] ?? $firstDeal['category'] ?? 'Smartphone'), ' ·'))?></div>
     <div class="deal-price-row">
       <span class="deal-price" id="dealPrice"><?=!empty($firstDeal['price']) ? '₹' . number_format((float)$firstDeal['price']) : 'Price on request'?></span>
       <span class="deal-pill <?=((($firstDeal['status'] ?? 'Available') === 'Sold') ? 'sold' : '')?>" id="dealBadge"><?=h($firstDeal['status'] ?? 'Available')?></span>
     </div>
   </a>
 </div>
 <?php endif; ?>
</div></section>
<div class="trust">
 <div class="trust-item"><div class="trust-icon">✓</div><div><strong>Stock Status</strong><span>Available / Sold updates</span></div></div>
 <div class="trust-item"><div class="trust-icon">⌕</div><div><strong>Easy Discovery</strong><span>Search by brand or model</span></div></div>
 <div class="trust-item"><div class="trust-icon">↗</div><div><strong>Direct Enquiry</strong><span>Connect on WhatsApp</span></div></div>
</div>
<section class="section" id="brands"><div class="section-top"><div><div class="kicker">Find your favourite</div><h2>Explore by Brand</h2><div class="sub">Choose from popular smartphone brands.</div></div></div>
<div class="brand-grid">
  <?php foreach($brands as $b): ?>
    <a class="brand-chip <?=($brand === $b ? 'active' : '')?>" href="?brand=<?=urlencode($b)?>#collection">
      <span class="brand-logo-box"><?=render_brand_logo($b)?></span>
      <span class="brand-label"><?=h($b)?></span>
    </a>
  <?php endforeach; ?>
</div></section>
<section class="section" id="collection">
 <div class="section-top"><div><div class="kicker">The collection</div><h2>Featured Smartphones</h2><div class="sub"><?=$totalFiltered?> product(s) matching your selection · <?=$availableCount?> available · <?=$soldCount?> sold</div></div></div>
 <form class="toolbar" method="get" action="index.php#collection" id="filterForm">
   <div class="search-box">
     <input id="searchInput" name="q" value="<?=h($q)?>" placeholder="⌕  Search phone name or model" autocomplete="off">
     <div class="suggest-list" id="suggestList"></div>
   </div>
   <select name="brand"><option value="">All Brands</option><?php foreach($brands as $b):?><option value="<?=h($b)?>" <?=($brand===$b?'selected':'')?>><?=h($b)?></option><?php endforeach;?></select>
   <select name="category"><option value="">All Categories</option><?php foreach($categories as $c):?><option value="<?=h($c)?>" <?=($category===$c?'selected':'')?>><?=h($c)?></option><?php endforeach;?></select>
   <select name="status"><option value="">All Stock</option><option value="Available" <?=($status==='Available'?'selected':'')?>>Available</option><option value="Sold" <?=($status==='Sold'?'selected':'')?>>Sold</option></select>
   <button type="submit" class="filter-btn">Apply Filters</button><a class="reset" href="index.php#collection">Reset</a>
 </form>
 <?php if(!$items):?><div class="empty"><strong>Your next phone could be here.</strong>No products match this selection yet. Please check back or contact the store for current stock.</div>
 <?php else:?><div class="product-grid"><?php foreach($items as $p):?>
 <article class="product">
 <a class="product-detail-link" href="product.php?id=<?=urlencode((string)($p['id']??''))?>" aria-label="View full details for <?=h($p['name']??'product')?>">
 <div class="product-media"><?php if(!empty($p['image']) && is_file(__DIR__.'/'.$p['image'])):?><img src="<?=h($p['image'])?>" alt="<?=h($p['name'])?>"><?php else:?><div class="placeholder">📱</div><?php endif;?>
 <span class="stock <?=((($p['status']??'Available')==='Sold')?'sold':'')?>"><?=h($p['status']??'Available')?></span></div>
 <div class="product-info"><div class="product-brand"><?=h($p['brand']??'Mobile')?></div><h3><?=h($p['name']??'')?></h3><div class="model"><?=h($p['model']??$p['category']??'Smartphone')?></div>
 <div class="price"><?=!empty($p['price'])?'₹'.number_format((float)$p['price']):'Price on request'?></div>
 <span class="enquire detail-cta">View Full Details &nbsp; →</span></div></a>
 <div class="product-contact"><a class="enquire" href="https://wa.me/91<?=h(SHOP_PHONE)?>?text=<?=urlencode('Hello Ashish Mobile, I want to enquire about '.($p['name']??'this mobile'))?>">Enquire on WhatsApp &nbsp; ↗</a></div></article>
 <?php endforeach;?></div>

 <?php if ($totalPages > 1): ?>
 <nav class="pagination" aria-label="Product pages">
     <?php if ($currentPage > 1): ?>
         <a class="page-btn" href="<?=h(page_url($currentPage - 1))?>">← Prev</a>
     <?php endif; ?>

     <?php
     $range = 2;
     for ($i = 1; $i <= $totalPages; $i++):
         if ($i == 1 || $i == $totalPages || ($i >= $currentPage - $range && $i <= $currentPage + $range)):
     ?>
         <a class="page-btn <?=($i === $currentPage ? 'active' : '')?>" href="<?=h(page_url($i))?>"><?=$i?></a>
     <?php elseif ($i == $currentPage - $range - 1 || $i == $currentPage + $range + 1): ?>
         <span class="page-dots">...</span>
     <?php
         endif;
     endfor;
     ?>

     <?php if ($currentPage < $totalPages): ?>
         <a class="page-btn" href="<?=h(page_url($currentPage + 1))?>">Next →</a>
     <?php endif; ?>
 </nav>
 <?php endif; ?>
 <?php endif;?>
</section>
<section class="about" id="about">
  <div>
    <div class="kicker">Come say hello</div>
    <h2>Visit Ashish Mobile</h2>
    <p>Looking for a smartphone? Browse the products listed on this website and contact the store to confirm current availability, colour, variant and final price before visiting.</p>
    
    <div class="owner-box">
      <?php if (OWNER_PHOTO !== '' && is_file(__DIR__ . '/' . OWNER_PHOTO)): ?>
        <img class="owner-avatar" src="<?=h(OWNER_PHOTO)?>" alt="<?=h(OWNER_NAME)?>">
      <?php else: ?>
        <div class="owner-avatar" aria-hidden="true">👤</div>
      <?php endif; ?>
      <div class="owner-info">
        <strong><?=h(OWNER_NAME)?></strong>
        <span><?=h(OWNER_ROLE)?></span>
        <small>Trusted smartphone guidance &amp; best deals in Saraipali</small>
      </div>
    </div>

    <a class="primary" href="https://wa.me/91<?=h(SHOP_PHONE)?>">Message the Store ↗</a>
  </div>
  <div class="contact-card">
    <?php if (SHOP_PHOTO !== '' && is_file(__DIR__ . '/' . SHOP_PHOTO)): ?>
      <a class="shop-photo-wrap" href="<?=h(SHOP_MAP_URL)?>" target="_blank" rel="noopener noreferrer" title="Open <?=h(SHOP_NAME)?> on Google Maps">
        <img src="<?=h(SHOP_PHOTO)?>" alt="<?=h(SHOP_NAME)?> Storefront">
        <span class="shop-photo-badge">🏪 <?=h(SHOP_NAME)?> · View on Map ↗</span>
      </a>
    <?php endif; ?>
    <div class="info-row">
      📍 &nbsp; <b>Address</b><br>
      <?=h(SHOP_ADDRESS)?><br>
      <a class="inline-map-link" href="<?=h(SHOP_MAP_URL)?>" target="_blank" rel="noopener noreferrer">Open in Google Maps →</a>
    </div>
    <div class="info-row">☎ &nbsp; <b>Phone</b><br>+91 <?=h(SHOP_PHONE)?></div>
    <div class="info-row">◷ &nbsp; <b>Store hours</b><br>Please call to confirm today's timings.</div>
  </div>
</section>
</main>
<footer><div class="foot-inner"><div><div class="foot-brand">✦ ASHISH MOBILE</div><div class="foot-note">A smarter way to discover your next smartphone.<br><?=h(SHOP_ADDRESS)?></div></div><div class="foot-links"><a href="index.php">Home</a><a href="#collection">Collection</a><a href="#about">Contact</a><a href="<?=h(SHOP_MAP_URL)?>" target="_blank" rel="noopener noreferrer">Location</a></div></div></footer>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const collectionEl = document.getElementById('collection');
    if (window.location.hash === '#collection' && collectionEl) {
        setTimeout(function () {
            collectionEl.scrollIntoView({
                behavior: 'smooth',
                block: 'start'
            });
        }, 100);
    }

    // Top 3 Deals Auto-Slider
    const topDealsData = <?=json_encode(array_map(function($d) {
        return [
            'id'    => (string)($d['id'] ?? ''),
            'name'  => (string)($d['name'] ?? 'Smartphone'),
            'sub'   => trim(($d['brand'] ?? '') . ' · ' . ($d['model'] ?? $d['category'] ?? 'Smartphone'), ' ·'),
            'price' => !empty($d['price']) ? '₹' . number_format((float)$d['price']) : 'Price on request',
            'badge' => (string)($d['status'] ?? 'Available')
        ];
    }, $topDeals), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP)?>;

    if (topDealsData.length > 1) {
        const slides = document.querySelectorAll('.deal-slide-img');
        const dots = document.querySelectorAll('.deal-dot');
        const dealCard = document.getElementById('dealCard');
        const dealTitle = document.getElementById('dealTitle');
        const dealSub = document.getElementById('dealSub');
        const dealPrice = document.getElementById('dealPrice');
        const dealBadge = document.getElementById('dealBadge');
        const sliderWrap = document.getElementById('heroDealSlider');
        let currentSlide = 0;
        let slideTimer = null;

        function showSlide(index) {
            currentSlide = (index + topDealsData.length) % topDealsData.length;
            slides.forEach((el, i) => el.classList.toggle('active', i === currentSlide));
            dots.forEach((el, i) => el.classList.toggle('active', i === currentSlide));
            const item = topDealsData[currentSlide];
            if (dealCard) dealCard.href = 'product.php?id=' + encodeURIComponent(item.id);
            if (dealTitle) dealTitle.textContent = item.name;
            if (dealSub) dealSub.textContent = item.sub;
            if (dealPrice) dealPrice.textContent = item.price;
            if (dealBadge) {
                dealBadge.textContent = item.badge;
                dealBadge.classList.toggle('sold', item.badge === 'Sold');
            }
        }

        function startAutoSlide() {
            stopAutoSlide();
            slideTimer = setInterval(() => showSlide(currentSlide + 1), 3500);
        }

        function stopAutoSlide() {
            if (slideTimer) clearInterval(slideTimer);
        }

        dots.forEach((dot, idx) => {
            dot.addEventListener('click', () => {
                showSlide(idx);
                startAutoSlide();
            });
        });

        if (sliderWrap) {
            let touchStartX = 0;
            sliderWrap.addEventListener('touchstart', (e) => {
                touchStartX = e.changedTouches[0].screenX;
                stopAutoSlide();
            }, { passive: true });

            sliderWrap.addEventListener('touchend', (e) => {
                const diff = e.changedTouches[0].screenX - touchStartX;
                if (Math.abs(diff) > 35) {
                    showSlide(diff < 0 ? currentSlide + 1 : currentSlide - 1);
                }
                startAutoSlide();
            }, { passive: true });

            sliderWrap.addEventListener('mouseenter', stopAutoSlide);
            sliderWrap.addEventListener('mouseleave', startAutoSlide);
        }

        startAutoSlide();
    }

    // Live Search Suggestions
    const productsData = <?=json_encode(array_values($searchIndex), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP)?>;
    const searchInput = document.getElementById('searchInput');
    const suggestList = document.getElementById('suggestList');
    let activeIndex = -1;

    function escapeHtml(str) {
        return String(str).replace(/[&<>"']/g, function (m) {
            return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];
        });
    }

    function renderSuggestions(query) {
        if (!suggestList) return;
        const term = query.trim().toLowerCase();
        activeIndex = -1;
        if (!term) {
            suggestList.innerHTML = '';
            suggestList.classList.remove('open');
            return;
        }

        const matches = productsData.filter(function (item) {
            const hay = (item.name + ' ' + item.brand + ' ' + item.model).toLowerCase();
            return hay.includes(term);
        });

        if (matches.length === 0) {
            suggestList.innerHTML = '<div class="suggest-item" style="cursor:default;color:#718096;font-size:12px;">No matching mobile found for "' + escapeHtml(query) + '"</div>';
            suggestList.classList.add('open');
            return;
        }

        const topMatches = matches.slice(0, 6);
        let html = topMatches.map(function (item) {
            const thumb = item.image
                ? '<img src="' + escapeHtml(item.image) + '" alt="">'
                : '📱';
            const badgeClass = item.status === 'Sold' ? 'suggest-badge sold' : 'suggest-badge';
            const subText = [item.brand, item.model].filter(Boolean).join(' · ') || 'Smartphone';

            return '<a class="suggest-item" href="product.php?id=' + encodeURIComponent(item.id) + '">' +
                '<div class="suggest-thumb">' + thumb + '</div>' +
                '<div class="suggest-meta">' +
                    '<div class="suggest-title">' + escapeHtml(item.name) + '</div>' +
                    '<div class="suggest-sub">' + escapeHtml(subText) + '</div>' +
                '</div>' +
                '<div class="suggest-right">' +
                    '<div class="suggest-price">' + escapeHtml(item.price) + '</div>' +
                    '<span class="' + badgeClass + '">' + escapeHtml(item.status) + '</span>' +
                '</div>' +
            '</a>';
        }).join('');

        if (matches.length > 6) {
            html += '<a class="suggest-footer" href="index.php?q=' + encodeURIComponent(query.trim()) + '#collection">See all ' + matches.length + ' results →</a>';
        }

        suggestList.innerHTML = html;
        suggestList.classList.add('open');
    }

    if (searchInput && suggestList) {
        searchInput.addEventListener('input', function () {
            renderSuggestions(this.value);
        });

        searchInput.addEventListener('focus', function () {
            if (this.value.trim()) renderSuggestions(this.value);
        });

        searchInput.addEventListener('keydown', function (e) {
            const items = suggestList.querySelectorAll('a.suggest-item');
            if (!items.length || !suggestList.classList.contains('open')) return;

            if (e.key === 'ArrowDown') {
                e.preventDefault();
                activeIndex = (activeIndex + 1) % items.length;
                updateActive(items);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                activeIndex = (activeIndex - 1 + items.length) % items.length;
                updateActive(items);
            } else if (e.key === 'Enter' && activeIndex >= 0) {
                e.preventDefault();
                items[activeIndex].click();
            } else if (e.key === 'Escape') {
                suggestList.classList.remove('open');
            }
        });

        function updateActive(items) {
            items.forEach(function (el, idx) {
                el.classList.toggle('active', idx === activeIndex);
            });
        }

        document.addEventListener('click', function (e) {
            if (!e.target.closest('.search-box')) {
                suggestList.classList.remove('open');
            }
        });
    }
});
</script>
</body></html>