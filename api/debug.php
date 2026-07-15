<?php
header('Content-Type: application/json; charset=utf-8');
$input = file_get_contents('php://input');
$data = json_decode($input, true);
echo json_encode([
    'input_raw' => $input,
    'input_parsed' => $data,
    'method' => $_SERVER['REQUEST_METHOD'],
    'uri' => $_SERVER['REQUEST_URI'],
    'headers' => getallheaders(),
    'post' => $_POST,
    'json_last_error' => json_last_error_msg()
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
