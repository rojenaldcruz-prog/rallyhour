<?php
require_once __DIR__ . '/../config/connection.php';
require_once __DIR__ . '/../config/functions.php';
require_once __DIR__ . '/../config/security.php';

check_form_token();

sign_out();
add_message('success', 'You are logged out. See you on the court!');
go_to('index.php');
