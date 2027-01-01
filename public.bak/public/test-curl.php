<?php
header('Content-Type: text/plain');

// Test 1: Cek versi cURL
echo "cURL Version: " . curl_version()['version'] . "\n";

// Test 2: Connect ke IP Langsung (Bypass DNS & Domain)
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, "https://52.74.6.109/api/regencies/35.json");
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false); // Matikan SSL verify sementara
curl_setopt($ch, CURLOPT_TIMEOUT, 10);
curl_setopt($ch, CURLOPT_VERBOSE, true); // Aktifkan debug output

$output = curl_exec($ch);
$error = curl_error($ch);
$info = curl_getinfo($ch);
curl_close($ch);

echo "\n--- DEBUG INFO ---\n";
print_r($info);
echo "\n--- ERROR ---\n";
echo $error . "\n";
echo "\n--- OUTPUT LENGTH ---\n";
echo strlen($output) . " bytes\n";
?>
