<?php
require_once __DIR__ . '/config/app.php';
$pdo = getDB();
$settings = getSettings();
$storeName = $settings['store_name'] ?? "Shantilal & Son's";
$storeTagline = $settings['store_tagline'] ?: 'Fresh Sabzi, Fresh Life';
$businessType = $settings['business_type'] ?? 'Fresh Vegetable Shop';
$shopArea = $settings['area'] ?? 'Vastrapur';
$shopCity = $settings['city'] ?? 'Ahmedabad';
$shopState = $settings['state'] ?? 'Gujarat';
$waEnabled = isWhatsappEnabled($settings);
$showPhone = ($settings['show_phone'] ?? '1') === '1';
$showEmail = ($settings['show_email'] ?? '1') === '1';
$showAddress = ($settings['show_address'] ?? '1') === '1';
$showLocationBtn = $showAddress && ($settings['show_location_button'] ?? '1') === '1' && isValidGoogleMapsUrl($settings['google_maps_url'] ?? '');
$showMapsEmbed = $showAddress && ($settings['show_location_button'] ?? '1') === '1' && isValidGoogleMapsEmbedUrl($settings['google_maps_embed_url'] ?? '');
$telHref = $showPhone ? formatTelHref($settings['store_phone'] ?? '') : null;
$altTelHref = $showPhone ? formatTelHref($settings['alternate_phone'] ?? '') : null;
$emailVal = trim((string)($settings['store_email'] ?? ''));

$pageTitle = $storeName . ' — ' . $storeTagline . ' | ' . $shopArea . ', ' . $shopCity;

$categories = $pdo->query("
    SELECT c.*, COUNT(p.id) AS product_count
    FROM categories c
    LEFT JOIN products p ON p.category_id = c.id AND p.is_active = 1
    WHERE c.is_active = 1
    GROUP BY c.id
    ORDER BY c.sort_order ASC, c.id ASC
")->fetchAll();

$featured = $pdo->query("
    SELECT p.*, c.name AS category_name
    FROM products p
    JOIN categories c ON c.id = p.category_id
    WHERE p.is_active = 1 AND c.is_active = 1 AND p.is_featured = 1
    ORDER BY p.stock_qty > 0 DESC, p.id ASC
    LIMIT 8
")->fetchAll();

$allProducts = $pdo->query("
    SELECT p.*, c.name AS category_name
    FROM products p
    JOIN categories c ON c.id = p.category_id
    WHERE p.is_active = 1 AND c.is_active = 1
    ORDER BY p.stock_qty > 0 DESC, p.is_featured DESC, p.id DESC
    LIMIT 12
")->fetchAll();

require __DIR__ . '/includes/header.php';
?>

<section class="hero">
    <div class="container">
        <div class="hero-card">
            <div>
                <div class="hero-pill">📍 <?= e($shopArea . ', ' . $shopCity) ?> &bull; Home Delivery &amp; Shop Pickup</div>
                <h1><span><?= e($storeName) ?></span><br><?= e($storeTagline) ?></h1>
                <p>
                    Your trusted <strong><?= e($businessType) ?></strong> in <strong><?= e($shopArea . ', ' . $shopCity . ', ' . $shopState) ?></strong>.
                    Order fresh daily sabzi by <strong>1 kg</strong>, <strong>500 g</strong>, or <strong>Per Piece</strong>
                    for quick Home Delivery or convenient Shop Pickup.
                </p>
                <div class="hero-cta">
                    <a href="<?= BASE_URL ?>/shop.php" class="btn btn-primary btn-lg">Shop Fresh Vegetables &rarr;</a>
                    <?php if ($waEnabled): ?>
                    <a href="<?= e(whatsappOrderUrl("Namaste {$storeName}! Please share today's vegetable rate list.", $settings)) ?>"
                       target="_blank" rel="noopener" class="btn btn-outline btn-lg">
                        💬 Order on WhatsApp
                    </a>
                    <?php endif; ?>
                </div>
                <div class="hero-stats">
                    <div class="hero-stat">
                        <strong>Home Delivery</strong>
                        <span>Fast across <?= e($shopCity) ?></span>
                    </div>
                    <div class="hero-stat">
                        <strong>Shop Pickup</strong>
                        <span>Free at <?= e($shopArea) ?> Shop</span>
                    </div>
                    <div class="hero-stat">
                        <strong>Free Delivery</strong>
                        <span>Above <?= formatINR((float)($settings['free_delivery_above'] ?? 499)) ?></span>
                    </div>
                </div>
            </div>
            <div class="hero-visual">
                <img src="<?= ASSETS_WEB_PATH ?>images/hero-veggies.jpg" alt="<?= e($storeName) ?> fresh vegetables basket">
                <div class="hero-float-badge">
                    <img src="<?= ASSETS_WEB_PATH ?>images/logo-shantilal.svg" alt="<?= e($storeName) ?>" style="width:36px; height:36px; border-radius:10px;">
                    <div>
                        <strong style="display:block; color: var(--green-900);"><?= e($storeTagline) ?></strong>
                        <span style="color: var(--gray-600); font-size: 0.78rem;"><?= e($shopArea . ', ' . $shopCity) ?> &bull; Morning Harvest</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="features-strip">
            <div class="feature-box">
                <div class="icon">🚚</div>
                <div>
                    <h4>Home Delivery</h4>
                    <p>Hygienic doorstep delivery from Vastrapur across nearby Ahmedabad areas.</p>
                </div>
            </div>
            <div class="feature-box">
                <div class="icon">🏪</div>
                <div>
                    <h4>Shop Pickup</h4>
                    <p>Order online and pick up fresh packed sabzi directly from our Vastrapur shop.</p>
                </div>
            </div>
            <div class="feature-box">
                <div class="icon">⚖️</div>
                <div>
                    <h4>1 kg, 500 g &amp; Piece</h4>
                    <p>Transparent Indian Rupee (₹) mandi rates with exact weights.</p>
                </div>
            </div>
            <div class="feature-box">
                <div class="icon">📲</div>
                <div>
                    <h4>UPI, COD &amp; WhatsApp</h4>
                    <p>Pay via UPI, Cards, Cash on Delivery, or order directly on WhatsApp.</p>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <h2>Shop by Category</h2>
                <p>Explore seasonal Indian sabzi, leafy greens, roots, and kitchen herbs</p>
            </div>
            <a href="<?= BASE_URL ?>/shop.php" class="btn btn-outline btn-sm">View Full Catalog</a>
        </div>
        <div class="category-grid">
            <?php foreach ($categories as $cat): ?>
                <a href="<?= BASE_URL ?>/shop.php?category=<?= (int)$cat['id'] ?>" class="category-card">
                    <div class="category-icon"><?= e($cat['icon']) ?></div>
                    <h3><?= e($cat['name']) ?></h3>
                    <span><?= (int)$cat['product_count'] ?> items</span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<?php if (!empty($featured)): ?>
<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <h2>Today's Fresh Picks</h2>
                <p>Handpicked daily vegetables at Shantilal &amp; Son's, Vastrapur</p>
            </div>
            <a href="<?= BASE_URL ?>/shop.php" class="btn btn-ghost btn-sm">See All &rarr;</a>
        </div>
        <div class="product-grid">
            <?php foreach ($featured as $p): ?>
                <?php require __DIR__ . '/includes/product_card.php'; ?>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>

<section class="section">
    <div class="container">
        <div class="section-header">
            <div>
                <h2>All Fresh Vegetables</h2>
                <p>Choose 1 kg, 500 g, or Per Piece directly on any vegetable card</p>
            </div>
            <a href="<?= BASE_URL ?>/shop.php" class="btn btn-primary btn-sm">Filter &amp; Search All</a>
        </div>
        <div class="product-grid">
            <?php foreach ($allProducts as $p): ?>
                <?php require __DIR__ . '/includes/product_card.php'; ?>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="section" id="contact-shop">
    <div class="container">
        <div class="card" style="background: linear-gradient(135deg, #ffffff 0%, #f0fdf4 100%); border-color: #bbf7d0;">
            <div class="section-header" style="margin-bottom: 1.15rem;">
                <div>
                    <h2>Visit <?= e($storeName) ?> — <?= e($shopArea . ', ' . $shopCity) ?></h2>
                    <p><?= e($businessType) ?> &bull; <?= e($storeTagline) ?> &bull; Home Delivery &amp; Free Shop Pickup</p>
                </div>
                <div style="display:flex; flex-wrap:wrap; gap:0.55rem;">
                    <?php if ($showLocationBtn): ?>
                        <a href="<?= e($settings['google_maps_url']) ?>" target="_blank" rel="noopener" class="btn btn-outline btn-sm">
                            📍 Open Shop Location
                        </a>
                    <?php endif; ?>
                    <?php if ($waEnabled): ?>
                        <a href="<?= e(whatsappOrderUrl("Namaste {$storeName}! I would like to inquire about fresh vegetables.", $settings)) ?>"
                           target="_blank" rel="noopener" class="btn btn-whatsapp btn-sm">
                            💬 Chat on WhatsApp
                        </a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="features-strip">
                <?php if ($showAddress && !empty($settings['store_address'])): ?>
                <div class="feature-box">
                    <div class="icon">📍</div>
                    <div>
                        <h4>Shop Address</h4>
                        <p><?= e($settings['store_address']) ?></p>
                        <?php if ($showLocationBtn): ?>
                            <div style="margin-top:0.55rem;">
                                <a href="<?= e($settings['google_maps_url']) ?>" target="_blank" rel="noopener" class="contact-link">
                                    Open in Google Maps &rarr;
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>

                <div class="feature-box">
                    <div class="icon">🚚</div>
                    <div>
                        <h4>Delivery &amp; Pickup Options</h4>
                        <p>
                            <strong>Home Delivery:</strong> Free above <?= formatINR((float)($settings['free_delivery_above'] ?? 499)) ?><br>
                            <strong>Shop Pickup:</strong> Always FREE at <?= e($shopArea) ?> counter
                        </p>
                    </div>
                </div>

                <?php if ($telHref !== null || ($showEmail && $emailVal !== '')): ?>
                <div class="feature-box">
                    <div class="icon">📞</div>
                    <div>
                        <h4>Contact Details</h4>
                        <p>
                            <?php if ($telHref !== null): ?>
                                Phone: <a href="<?= e($telHref) ?>" class="contact-link"><?= e($settings['store_phone']) ?></a><br>
                            <?php endif; ?>
                            <?php if ($altTelHref !== null): ?>
                                Alt Phone: <a href="<?= e($altTelHref) ?>" class="contact-link"><?= e($settings['alternate_phone']) ?></a><br>
                            <?php endif; ?>
                            <?php if ($showEmail && $emailVal !== ''): ?>
                                Email: <a href="mailto:<?= e($emailVal) ?>" class="contact-link"><?= e($emailVal) ?></a><br>
                            <?php endif; ?>
                            Open Daily: 7:00 AM – 9:30 PM
                        </p>
                    </div>
                </div>
                <?php endif; ?>
            </div>

            <?php if ($showMapsEmbed): ?>
                <div class="maps-embed-wrap">
                    <iframe src="<?= e($settings['google_maps_embed_url']) ?>"
                            loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade"
                            allowfullscreen
                            title="<?= e($storeName) ?> Location Map"></iframe>
                </div>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
