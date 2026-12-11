<?php
require_once __DIR__ . '/../includes/bootstrap.php';

logout_user();
session_start();
set_flash('info', 'Anda telah berhasil keluar dari sistem.');
redirect(base_url('auth/login.php'));
