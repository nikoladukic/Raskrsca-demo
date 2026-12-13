<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$email = strtolower(trim($argv[1] ?? ''));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Upotreba: php tools/blog-owner.php mejl@example.com [privatni-direktorijum]\n");
    exit(1);
}

umask(0077);
$storage = $argv[2] ?? (getenv('RASKRSCA_BLOG_STORAGE') ?: dirname(__DIR__) . '/.raskrsca-blog');
$temporary = null;
$lock = null;
try {
    if (!is_dir($storage) && !mkdir($storage, 0700, true) && !is_dir($storage)) {
        throw new RuntimeException('Kreiranje privatnog direktorijuma nije uspelo.');
    }
    $lock = fopen("$storage/owners.lock", 'c');
    if (!$lock || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('Zaključavanje datoteke naloga nije uspelo.');
    }
    $path = "$storage/owners.json";
    $owners = is_file($path) ? json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : [];
    $password = bin2hex(random_bytes(16));
    $owners[$email] = password_hash($password, PASSWORD_BCRYPT, ['cost' => 10]);
    $json = json_encode($owners, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . PHP_EOL;
    $temporary = tempnam($storage, 'owners-');
    if ($temporary === false || file_put_contents($temporary, $json) !== strlen($json) || !rename($temporary, $path)) {
        throw new RuntimeException('Upis naloga nije uspeo.');
    }
    echo "Nalog: $email\nLozinka: $password\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
} finally {
    if (is_string($temporary) && is_file($temporary)) {
        unlink($temporary);
    }
    if (is_resource($lock)) {
        fclose($lock);
    }
}
