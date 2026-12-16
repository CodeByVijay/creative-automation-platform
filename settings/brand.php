<?php
require_once __DIR__ . '/../includes/settings.php';
$admin = require_admin();
$db = main_database();
$error = '';
$settings = app_settings($db);
$images = $db->prepare("SELECT id,title FROM media_assets WHERE admin_id=? AND kind='image' AND active=1 ORDER BY title,id");
$images->execute([$admin['id']]);
$privateLogos = $images->fetchAll(PDO::FETCH_KEY_PAIR);


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    try {
        $values = [
            'business_name' => setting_text('business_name', 'Business name', 120),
            'website_url' => public_https_url(setting_text('website_url', 'Website URL', 512, false), 'Website URL'),
            'primary_color' => setting_text('primary_color', 'Primary color', 7),
            'secondary_color' => setting_text('secondary_color', 'Secondary color', 7),
            'cta' => setting_text('cta', 'Call to action', 100, false),
            'contact' => setting_text('contact', 'Contact info', 120, false),
            'subtitle_style' => setting_choice('subtitle_style', 'subtitle style', subtitle_styles() + ['none' => 'Disabled']),
            'logo_url' => public_https_url(setting_text('logo_url', 'Logo URL', 512, false), 'Logo URL'),
        ];
        $logoId = setting_integer('render_brand_logo', 'Private render logo', 1, 4294967295, true);
        if ($logoId !== null && !isset($privateLogos[$logoId])) throw new InvalidArgumentException('Choose an active image from your Media Library.');
        foreach (['primary_color', 'secondary_color'] as $key) {
            if (!preg_match('/\A#[a-fA-F0-9]{6}\z/', $values[$key])) {
                throw new InvalidArgumentException('Choose valid brand colors.');
            }
            $values[$key] = strtoupper($values[$key]);
        }
        $db->beginTransaction();
        $query = $db->prepare('SELECT * FROM brand_settings WHERE id = 1 FOR UPDATE');
        $query->execute();
        $changed = changed_fields($query->fetch(PDO::FETCH_ASSOC), $values);
        if ($changed) {
            $save = $db->prepare('UPDATE brand_settings SET business_name = ?, website_url = ?, primary_color = ?, secondary_color = ?,
                cta = ?, contact = ?, subtitle_style = ?, logo_url = ? WHERE id = 1');
            $save->execute(array_values($values));
            audit_change($db, (int) $admin['id'], 'updated', 'brand_settings', 1, $changed);
        }
        $logo = (string) ($logoId ?? '');
        if ($logo !== ($settings['render_brand_logo'] ?? '')) {
            $db->prepare('UPDATE app_settings SET setting_value=? WHERE setting_key=?')->execute([$logo, 'render_brand_logo']);
            audit_change($db, (int) $admin['id'], 'updated', 'brand_settings', 1, ['render_brand_logo']);
        }
        $db->commit();
        flash_success('Brand settings saved.');
        redirect_to('settings/brand.php');
    } catch (Throwable $exception) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        $error = settings_error($exception);
    }
}
$query = $db->prepare('SELECT * FROM brand_settings WHERE id = 1');
$query->execute();
$brand = $query->fetch(PDO::FETCH_ASSOC);
$pageTitle = 'Brand Settings';
$pageSubtitle = 'Business branding for your videos';
$activePage = 'set_brand';
include __DIR__ . '/../includes/header.php';
settings_alert($error);
?>
<div class="row g-4">
    <div class="col-12 col-lg-8">
        <div class="co-card">
            <div class="co-card-header">
                <h2 class="h6 fw-bold mb-0">Business Brand Profile</h2>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="resetBrandDefaultsBtn">Reset to Recommended Defaults</button>
            </div>
            <div class="co-card-body">
                <form class="row g-3" method="post">
                    <?php csrf_field(); ?>
                    <?php
                    settings_input('business_name', 'Business Name *', $brand['business_name'], 'text', 'maxlength="120" required placeholder="e.g., Fresh Harvest Co."', 'Shown on video watermarks and end cards.');
                    settings_input('website_url', 'Website URL (Optional)', $brand['website_url'], 'url', 'maxlength="512" placeholder="https://example.com"', 'Must be a public HTTPS URL.');
                    settings_input('primary_color', 'Primary Brand Color *', $brand['primary_color'], 'color', '', 'Used for CTA badges and highlights.');
                    settings_input('secondary_color', 'Secondary Brand Color *', $brand['secondary_color'], 'color', '', 'Used for accent borders and secondary text.');
                    settings_input('cta', 'Call to Action (Optional)', $brand['cta'], 'text', 'maxlength="100" placeholder="e.g., Order Now"', 'Short closing action phrase (<= 100 chars).');
                    settings_input('contact', 'Contact Info (Optional)', $brand['contact'], 'text', 'maxlength="120" placeholder="e.g., +91 98765 43210"', 'Optional phone, WhatsApp, or email for the closing frame.');
                    settings_select('subtitle_style', 'Subtitle Style *', $brand['subtitle_style'], subtitle_styles() + ['none' => 'Disabled']);
                    settings_input('logo_url', 'Business Logo URL (Optional)', $brand['logo_url'], 'url', 'maxlength="512" placeholder="https://example.com/logo.png"', 'Public HTTPS PNG/SVG/JPG image shown in the workspace.');
                    settings_select('render_brand_logo', 'Private Render Logo (Optional)', $settings['render_brand_logo'] ?? '', ['' => 'No private logo'] + $privateLogos);
                    ?>
                    <div class="col-12 form-text">Upload your logo in <a href="<?= e(app_url('libraries/media.php')) ?>">My Media</a> to include it in exported MP4 videos.</div>
                    <div class="col-12"><button type="submit" class="btn btn-primary co-btn-primary"><i class="bi bi-check2 me-1"></i>Save Brand Settings</button></div>
                </form>
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-4">
        <div class="co-card">
            <div class="co-card-header"><h3 class="h6 fw-bold mb-0">Overlay Preview</h3></div>
            <div class="co-card-body text-center">
                <div class="p-4 rounded-3 border bg-light">
                    <div class="small text-muted mb-2 text-break"><?= e($brand['business_name'] ?: 'Business Watermark') ?></div>
                    <?php if ($brand['cta'] !== ''): ?>
                        <span class="badge px-3 py-2 text-wrap" style="background-color: <?= e($brand['primary_color']) ?>"><?= e($brand['cta']) ?></span>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var btn = document.getElementById('resetBrandDefaultsBtn');
    if (btn) {
        btn.addEventListener('click', function () {
            if (!confirm('Reset brand colors, subtitle style, and sample CTA to recommended defaults? Click Save Brand Settings to apply.')) return;
            document.getElementById('primary_color').value = '#1E3A8A';
            document.getElementById('secondary_color').value = '#4F46E5';
            document.getElementById('subtitle_style').value = 'modern_bold';
            if (!document.getElementById('cta').value) document.getElementById('cta').value = 'Order Now';
        });
    }
});
</script>
<?php include __DIR__ . '/../includes/footer.php'; ?>
