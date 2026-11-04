<?php
require_once __DIR__ . '/config/helpers.php';

// signed in goes straight to the wallet, everyone else sees the front page
if (is_logged_in()) {
    redirect('account.php');
}
include('views/landing.php');
