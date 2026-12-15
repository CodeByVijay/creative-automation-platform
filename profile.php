<?php
require_once __DIR__ . '/includes/auth.php';
$admin = require_admin();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $db = main_database();
    $action = post_value('action');
    try {
        $db->beginTransaction();
        if ($action === 'profile') {
            $name = trim(post_value('name'));
            $email = strtolower(trim(post_value('email')));
            if ($name === '' || mb_strlen($name, 'UTF-8') > 120 || !mb_check_encoding($name, 'UTF-8') || !valid_admin_email($email)) {
                throw new InvalidArgumentException('Enter a valid name and email address.');
            }
            if ($email !== $admin['email']) {
                $query = $db->prepare('SELECT password_hash FROM admin_users WHERE id = ? AND auth_version = ? AND active = 1');
                $query->execute([$admin['id'], $admin['auth_version']]);
                $hash = $query->fetchColumn();
                $confirmation = post_value('profile_password');
                if (!$hash || !valid_admin_password($confirmation) || !password_verify($confirmation, $hash)) {
                    throw new InvalidArgumentException('Enter your current password to change your email address.');
                }
            }
            $fields = array_keys(array_diff_assoc(['name' => $name, 'email' => $email], $admin));
            if ($fields) {
                $update = $db->prepare('UPDATE admin_users SET name = ?, email = ? WHERE id = ? AND auth_version = ? AND active = 1');
                $update->execute([$name, $email, $admin['id'], $admin['auth_version']]);
                if ($update->rowCount() > 0) {
                    audit_change($db, (int) $admin['id'], 'updated', 'admin_user', (int) $admin['id'], $fields);
                }
            }
            $message = 'Profile saved.';
        } elseif ($action === 'password') {
            $current = post_value('current_password');
            $password = post_value('new_password');
            if (!valid_admin_password($password) || $password !== post_value('confirm_password')) {
                throw new InvalidArgumentException('New passwords must match and contain at least 8 characters and at most 72 bytes.');
            }
            $query = $db->prepare('SELECT password_hash FROM admin_users WHERE id = ? AND auth_version = ? AND active = 1');
            $query->execute([$admin['id'], $admin['auth_version']]);
            $hash = $query->fetchColumn();
            if (!$hash || !valid_admin_password($current) || !password_verify($current, $hash)) {
                throw new InvalidArgumentException('The current password is incorrect.');
            }
            $update = $db->prepare('UPDATE admin_users SET password_hash = ?, auth_version = auth_version + 1
                WHERE id = ? AND auth_version = ? AND active = 1');
            $update->execute([password_hash($password, PASSWORD_BCRYPT, STUDIO_PASSWORD_OPTIONS), $admin['id'], $admin['auth_version']]);
            if ($update->rowCount() !== 1) {
                throw new InvalidArgumentException('Your account changed. Sign in again and retry.');
            }
            audit_change($db, (int) $admin['id'], 'updated', 'admin_user', (int) $admin['id'], ['password']);
            $message = 'Password updated.';
        } else {
            throw new InvalidArgumentException('Select a valid profile action.');
        }
        $db->commit();
        if ($action === 'password') {
            if (!session_regenerate_id(true)) {
                throw new RuntimeException('Session regeneration failed.');
            }
            $_SESSION['auth_version']++;
            unset($_SESSION['csrf']);
        }
        flash_success($message);
        redirect_to('profile.php');
    } catch (InvalidArgumentException $exception) {
        $error = $exception->getMessage();
    } catch (PDOException $exception) {
        $error = $exception->getCode() === '23000' ? 'That email address is already in use.' : 'Your changes could not be saved.';
        if ($exception->getCode() !== '23000') {
            error_log('CreativeOps profile update failed.');
        }
    }
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    http_response_code(422);
}
$pageTitle = 'My Profile';
$pageSubtitle = 'Manage your administrator account and security preferences';
$activePage = 'profile';
include __DIR__ . '/includes/header.php';
?>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger small" role="alert"><?= e($error) ?></div>
<?php endif; ?>
<div class="row g-4">
    <div class="col-12 col-lg-4">
        <div class="co-card">
            <div class="co-card-body text-center py-4">
                <div class="co-avatar-btn mx-auto mb-3" style="width: 68px; height: 68px; font-size: 1.25rem;"><?= e(admin_initial($admin)) ?></div>
                <h2 class="h6 fw-bold mb-1"><?= e($admin['name']) ?></h2>
                <p class="small text-muted mb-3">Signed-in administrator account details</p>
                <span class="co-badge co-badge-indigo"><i class="bi bi-shield-check"></i>Admin Role</span>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-8 d-flex flex-column gap-4">
        <div class="co-card">
            <div class="co-card-header">
                <h3 class="h6 fw-bold mb-0">Account Details</h3>
            </div>
            <div class="co-card-body">
                <form class="row g-3" method="post">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="action" value="profile">
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="profileName">Full Name</label>
                        <input type="text" class="form-control" id="profileName" name="name" maxlength="120" required value="<?= e($admin['name']) ?>">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="profileEmail">Email Address</label>
                        <input type="email" class="form-control" id="profileEmail" name="email" maxlength="254" required value="<?= e($admin['email']) ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="profilePassword">Current Password (Required to Change Email)</label>
                        <input type="password" class="form-control" id="profilePassword" name="profile_password" maxlength="72" autocomplete="current-password">
                    </div>
                    <div class="col-12">
                        <button type="submit" class="btn btn-primary co-btn-primary">
                            <i class="bi bi-check2 me-1"></i>Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <div class="co-card">
            <div class="co-card-header">
                <h3 class="h6 fw-bold mb-0">Change Password</h3>
            </div>
            <div class="co-card-body">
                <form class="row g-3" method="post">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="action" value="password">
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="currentPassword">Current Password</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="currentPassword" name="current_password" maxlength="72" required autocomplete="current-password">
                            <button class="btn btn-outline-secondary co-pw-toggle" type="button" data-target="currentPassword" aria-label="Show password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="newPassword">New Password</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="newPassword" name="new_password" minlength="8" maxlength="72" required autocomplete="new-password">
                            <button class="btn btn-outline-secondary co-pw-toggle" type="button" data-target="newPassword" aria-label="Show password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                        <div class="form-text">Use at least 8 characters.</div>
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small fw-semibold" for="confirmPassword">Confirm New Password</label>
                        <div class="input-group">
                            <input type="password" class="form-control" id="confirmPassword" name="confirm_password" minlength="8" maxlength="72" required autocomplete="new-password">
                            <button class="btn btn-outline-secondary co-pw-toggle" type="button" data-target="confirmPassword" aria-label="Show password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                    <script>
                    document.querySelectorAll('.co-pw-toggle').forEach(function (btn) {
                        btn.addEventListener('click', function () {
                            var input = document.getElementById(btn.getAttribute('data-target'));
                            var icon = btn.querySelector('i');
                            var show = input.type === 'password';
                            input.type = show ? 'text' : 'password';
                            icon.className = show ? 'bi bi-eye-slash' : 'bi bi-eye';
                            btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
                        });
                    });
                    </script>
                    <div class="col-12">
                        <button type="submit" class="btn btn-outline-secondary">
                            <i class="bi bi-key me-1"></i>Update Password
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>
