<?php
$testJson = '{"nombre":"Test","email":"test@test.com","password":"123456"}';
file_put_contents('php://input', $testJson);
$input = file_get_contents('php://input');
echo "Read: " . $input . "\n";
$data = json_decode($input, true);
echo "Parsed: " . json_encode($data) . "\n";
echo "Error: " . json_last_error_msg() . "\n";
