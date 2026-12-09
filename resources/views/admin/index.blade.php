<?php
declare(strict_types=1);
require __DIR__ . '/../includes/bootstrap.php';

Util::redirect(Auth::user() !== null ? 'admin/dashboard' : 'admin/login');
