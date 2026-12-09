<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

// Logging out changes state, so it requires a POST with a CSRF token (a plain link could be triggered by any web page).
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    Auth::verifyCsrf();
    Auth::logout();
    Util::redirect('admin/login.php?logout=1');
}
// A GET (the sidebar link) shows a one-click confirmation.
Layout::authHeader('Sign out');
?>
<h1 class="h4 mb-3">Sign out?</h1>
<form method="post">
  <?= Auth::csrfField() ?>
  <button class="btn btn-primary w-100" type="submit">Sign out</button>
  <a class="btn btn-ghost w-100 mt-2" href="<?= Util::e(Util::url('admin/dashboard')) ?>">Stay signed in</a>
</form>
<?php Layout::authFooter();
