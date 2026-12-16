<?php
/**
 * CreativeOps Studio — Private Workspace Login
 */
require_once __DIR__ . '/includes/auth.php';
$resume = [];
foreach (['draft', 'version'] as $field) {
    $number = filter_input(INPUT_GET, $field, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($number) $resume[$field] = $number;
}
$work = $_GET['work'] ?? '';
if (is_string($work) && preg_match('/\A[a-f0-9]{32}\z/', $work)) $resume['work'] = $work;
$afterLogin = $resume ? 'videos/create.php?' . http_build_query($resume) : 'dashboard.php';
if (signed_in_admin() !== null) {
    redirect_to($afterLogin);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    try {
        $dbCheck = main_database();
        if ((int) $dbCheck->query('SELECT COUNT(*) FROM admin_users')->fetchColumn() === 0) {
            redirect_to('setup.php');
        }
    } catch (Throwable $e) {
        redirect_to('setup.php');
    }
}

$loginError = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $email = strtolower(trim(post_value('identity')));
    $password = post_value('password');
    try {
        $db = main_database();
        if (!reserve_login_attempt($db, valid_admin_email($email) ? $email : 'invalid')) {
            http_response_code(429);
            header('Retry-After: 900');
            $loginError = 'Too many sign-in attempts. Please try again in 15 minutes.';
        } elseif (valid_admin_email($email) && valid_admin_password($password) && login_admin($db, $email, $password)) {
            redirect_to($afterLogin);
        } else {
            $loginError = 'The email or password is incorrect.';
        }
    } catch (Throwable $error) {
        error_log('CreativeOps sign-in unavailable (' . get_class($error) . ').');
        http_response_code(503);
        $loginError = 'Sign-in is temporarily unavailable. Please try again later.';
    }
}
$pageTitle = 'Sign In';
$isAuthPage = true;
include __DIR__ . '/includes/header.php';
?>

<div class="co-auth-split">
    <!-- Desktop Creative Showcase (Hidden on Mobile so form stays above the fold) -->
    <section class="co-auth-showcase d-none d-lg-flex" aria-label="Platform Overview">
        <div class="d-flex align-items-center gap-2">
            <img src="<?= e(asset_url('images/logo.svg')) ?>" alt="CreativeOps Studio" width="38" height="38">
            <div>
                <div class="fw-bold fs-6 lh-1">CreativeOps Studio</div>
                <small class="text-white-50" style="font-size: 0.72rem;">AI Creative Automation</small>
            </div>
        </div>

        <div class="my-auto py-4">
            <h2 class="h3 fw-bold mb-2" style="letter-spacing: -0.02em; max-width: 420px;">
                Turn product catalogs into vertical marketing videos in minutes.
            </h2>
            <p class="text-white-50 small mb-4" style="max-width: 420px;">
                Write AI scripts, synthesize natural voiceovers, pair cached media, and render 9:16 Reels and Shorts from one focused studio.
            </p>

            <!-- Lightweight CSS/SVG Creative Stage Composition -->
            <div class="co-auth-stage">
                <div class="d-flex align-items-center justify-content-between mb-3">
                    <span class="badge bg-white bg-opacity-10 text-white fw-normal"><i class="bi bi-film me-1"></i>9:16 Vertical Studio</span>
                    <span class="small text-white-50">00:35</span>
                </div>
                <div class="row g-3 align-items-center">
                    <div class="col-5">
                        <div class="rounded-3 p-2 text-center border border-white border-opacity-10" style="aspect-ratio: 9/14; background: linear-gradient(160deg, rgba(79,70,229,0.45), rgba(15,23,42,0.8)); display:flex; flex-direction:column; justify-content:space-between;">
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="badge bg-white bg-opacity-25" style="font-size:0.6rem;">BRAND</span>
                                <i class="bi bi-soundwave text-info small"></i>
                            </div>
                            <i class="bi bi-play-circle fs-3 text-white opacity-75"></i>
                            <div class="rounded bg-white text-dark fw-semibold py-1" style="font-size:0.62rem;">Shop Now</div>
                        </div>
                    </div>
                    <div class="col-7 d-flex flex-column gap-2">
                        <div class="p-2 rounded-2 bg-white bg-opacity-10">
                            <div class="small fw-semibold mb-1" style="font-size:0.74rem;"><i class="bi bi-stars text-info me-1"></i>AI Script</div>
                            <div class="rounded bg-white bg-opacity-25 mb-1" style="height:5px; width:92%;"></div>
                            <div class="rounded bg-white bg-opacity-20" style="height:5px; width:68%;"></div>
                        </div>
                        <div class="p-2 rounded-2 bg-white bg-opacity-10">
                            <div class="small fw-semibold mb-2" style="font-size:0.74rem;"><i class="bi bi-mic text-info me-1"></i>Voiceover Waveform</div>
                            <div class="d-flex align-items-end gap-1" style="height:22px;">
                                <span class="co-wave-bar" style="height:40%;"></span>
                                <span class="co-wave-bar" style="height:85%;"></span>
                                <span class="co-wave-bar" style="height:55%;"></span>
                                <span class="co-wave-bar" style="height:95%;"></span>
                                <span class="co-wave-bar" style="height:60%;"></span>
                                <span class="co-wave-bar" style="height:78%;"></span>
                                <span class="co-wave-bar" style="height:45%;"></span>
                                <span class="co-wave-bar" style="height:90%;"></span>
                                <span class="co-wave-bar" style="height:50%;"></span>
                                <span class="co-wave-bar" style="height:70%;"></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="small text-white-50">
            &copy; <?= date('Y') ?> <?= e(APP_NAME) ?> &middot; Private Workspace
        </div>
    </section>

    <!-- Login Form Column -->
    <section class="co-auth-form-pane">
        <div class="co-auth-card">
            <div class="text-center mb-4">
                <img src="<?= e(asset_url('images/logo.svg')) ?>" alt="CreativeOps Studio" width="44" height="44" class="mb-2 d-lg-none">
                <h1 class="h4 fw-bold mb-1" style="letter-spacing: -0.02em;">Sign in to your studio</h1>
                <p class="text-muted small mb-0">Authorized personnel only</p>
            </div>

            <?php if ($loginError !== ''): ?>
                <div id="loginErrorAlert" class="alert alert-danger small" role="alert"><?= e($loginError) ?></div>
            <?php elseif (isset($_GET['setup'])): ?>
                <div class="alert alert-success small" role="status">Administrator account created. Sign in to continue.</div>
            <?php elseif (isset($_GET['expired'])): ?>
                <div class="alert alert-info small" role="status">Your session expired. Please sign in again.</div>
            <?php endif; ?>

            <form id="loginForm" method="post" action="<?= e(app_url('index.php' . ($resume ? '?' . http_build_query($resume) : ''))) ?>">
                <?php csrf_field(); ?>
                <div class="mb-3">
                    <label for="loginIdentity" class="form-label small fw-semibold">Email Address</label>
                    <div class="input-group">
                        <span class="input-group-text bg-white"><i class="bi bi-person text-muted"></i></span>
                        <input type="email" class="form-control" id="loginIdentity" name="identity" value="<?= e(strlen($email) <= 254 ? $email : '') ?>" maxlength="254" placeholder="name@company.com" autocomplete="username" required>
                    </div>
                    <div class="invalid-feedback">Please enter your email address.</div>
                </div>

                <div class="mb-3">
                    <label for="loginPassword" class="form-label small fw-semibold">Password</label>
                    <div class="input-group">
                        <span class="input-group-text bg-white"><i class="bi bi-key text-muted"></i></span>
                        <input type="password" class="form-control" id="loginPassword" name="password" maxlength="72" placeholder="Enter your password" autocomplete="current-password" required>
                        <button class="btn btn-outline-secondary" type="button" id="togglePasswordBtn" aria-label="Show password">
                            <i class="bi bi-eye" id="togglePasswordIcon"></i>
                        </button>
                    </div>
                    <div class="invalid-feedback">Please enter your password.</div>
                </div>

                <button type="submit" class="btn btn-primary w-100 co-btn-primary" id="loginSubmitBtn">Sign In</button>
            </form>
        </div>

        <footer class="text-center py-3 px-3 small text-muted d-lg-none">
            &copy; <?= date('Y') ?> <?= e(APP_NAME) ?>
        </footer>
    </section>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var password = document.getElementById('loginPassword');
    var toggleBtn = document.getElementById('togglePasswordBtn');
    var toggleIcon = document.getElementById('togglePasswordIcon');

    toggleBtn.addEventListener('click', function () {
        var isHidden = password.type === 'password';
        password.type = isHidden ? 'text' : 'password';
        toggleIcon.className = isHidden ? 'bi bi-eye-slash' : 'bi bi-eye';
        toggleBtn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
    });

});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>
