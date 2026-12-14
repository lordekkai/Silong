<?php







if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Command line only.');
}
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/security.php';

if (!isEncryptionConfigured()) {
    exit("Encryption key missing or invalid. Run setup/GenerateKey.php and add it to the .env file.\n");
}


$demoNumbers = [];
for ($i = 1; $i <= 14; $i++) {
    $demoNumbers[sprintf('TNT-%04d', $i)] = sprintf('0900000%04d', 9000 + $i);
}

$db   = getDB();
$find = $db->prepare('SELECT id FROM tenants WHERE tenant_code = ? AND emergency_contact_enc IS NULL');
$save = $db->prepare('UPDATE tenants SET emergency_contact_enc = ?, emergency_contact_iv = ?, emergency_contact_tag = ? WHERE id = ?');

$done = 0;
foreach ($demoNumbers as $code => $number) {
    $find->execute([$code]);
    $row = $find->fetch();
    if (!$row) {
        continue;
    }
    $enc = encryptData($number);
    $save->execute([$enc['ciphertext'], $enc['iv'], $enc['tag'], $row['id']]);
    $done++;
}
echo "Encrypted emergency contact numbers for $done tenant(s).\n";
