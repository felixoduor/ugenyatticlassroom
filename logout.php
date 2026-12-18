<?php
require_once __DIR__ . '/functions.php';
log_activity('logout', 'User logged out');
logout_user();
flash('success', 'You have been logged out.');
redirect('index.php');