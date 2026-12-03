<?php

session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
]);

function form_token()
{
    if (empty($_SESSION['form_token'])) {
        $_SESSION['form_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['form_token'];
}

function form_token_field()
{
    return '<input type="hidden" name="form_token" value="' . form_token() . '">';
}

function check_form_token()
{
    $sentToken = $_POST['form_token'] ?? '';
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($sentToken) || !hash_equals(form_token(), $sentToken)) {
        http_response_code(400);
        die('This form has expired. Please go back, reload the page and try again.');
    }
}

function signed_in_account()
{
    return $_SESSION['account'] ?? null;
}

function sign_in($accountRow)
{
    session_regenerate_id(true);
    $roleName = 'player';
    if ((int) $accountRow['RoleID'] === 2) {
        $roleName = 'manager';
    }
    $_SESSION['account'] = [
        'id'    => (int) $accountRow['AccountID'],
        'name'  => $accountRow['FullName'],
        'email' => $accountRow['EmailAddress'],
        'role'  => $roleName,
        'photo' => $accountRow['PhotoFile'],
    ];
}

function sign_out()
{
    $_SESSION = [];
    session_regenerate_id(true);
}

function home_page_for($role)
{
    if ($role === 'manager') {
        return 'admin_home.php';
    }
    return 'my_schedule.php';
}

function safe_back_link()
{
    $wanted = $_SESSION['back_after_login'] ?? '';
    unset($_SESSION['back_after_login']);
    if (!is_string($wanted) || $wanted === '') {
        return '';
    }
    if (substr($wanted, 0, strlen(SITE_ROOT)) !== SITE_ROOT || substr($wanted, 0, 2) === '//' || strpos($wanted, '://') !== false) {
        return '';
    }
    return substr($wanted, strlen(SITE_ROOT));
}

function must_sign_in()
{
    if (signed_in_account() === null) {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
            $_SESSION['back_after_login'] = $_SERVER['REQUEST_URI'] ?? '';
        }
        add_message('error', 'Please log in first.');
        go_to('login.php');
    }
}

function must_be($role)
{
    must_sign_in();
    $account = signed_in_account();
    if ($account['role'] !== $role) {
        add_message('error', 'That page is not available for your account.');
        go_to(home_page_for($account['role']));
    }
}
