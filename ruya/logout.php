<?php
require_once __DIR__ . '/app/helpers.php';
if (usuario()) auditar('logout', 'usuarios', usuario()['id'], 'Cierre de sesión');
$_SESSION = [];
session_destroy();
ir('login.php');
