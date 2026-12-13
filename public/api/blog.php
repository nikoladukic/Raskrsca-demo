<?php
declare(strict_types=1);

ini_set('display_errors', '0');
umask(0077);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

function reply(int $status, array $data): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    exit;
}

function readRecord(string $path): array
{
    return json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
}

function writePost(string $directory, array $post): void
{
    $temporary = tempnam($directory, 'post-');
    if ($temporary === false) {
        throw new RuntimeException('Cannot create temporary post file');
    }
    try {
        $json = json_encode($post, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (file_put_contents($temporary, $json) !== strlen($json) ||
            !rename($temporary, "$directory/{$post['id']}.json")) {
            throw new RuntimeException('Cannot save post');
        }
    } finally {
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }
}

function field(string $name, int $limit, bool $required = true): string
{
    $value = $_POST[$name] ?? '';
    if (!is_string($value) || strlen($value) > $limit * 4) {
        reply(422, ['error' => 'Proverite dužinu i format unetih podataka.']);
    }
    $value = str_replace(["\r\n", "\r"], "\n", trim($value));
    $length = preg_match_all('/./us', $value);
    if ($length === false || $length > $limit || ($required && $length === 0)) {
        reply(422, ['error' => 'Popunite obavezna polja i proverite dužinu unosa.']);
    }
    return $value;
}

function publicPost(array $post): array
{
    $post['image'] = $post['imageFile'] === null ? null :
        '/api/blog.php?action=image&id=' . rawurlencode($post['id']);
    unset($post['imageFile'], $post['imageType']);
    return $post;
}

function limitLogin(string $storage): void
{
    $key = hash('sha256', $_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $file = fopen("$storage/login-$key", 'c+');
    if (!$file || !flock($file, LOCK_EX)) {
        throw new RuntimeException('Cannot lock login counter');
    }
    $now = time();
    $counter = json_decode(stream_get_contents($file), true);
    if (!is_array($counter) || $counter['until'] <= $now) {
        $counter = ['until' => $now + 900, 'attempts' => 0];
    }
    if ($counter['attempts'] >= 10) {
        fclose($file);
        header('Retry-After: ' . ($counter['until'] - $now));
        reply(429, ['error' => 'Previše pokušaja. Pokušajte ponovo za nekoliko minuta.']);
    }
    $counter['attempts']++;
    $data = json_encode($counter, JSON_THROW_ON_ERROR);
    rewind($file);
    if (!ftruncate($file, 0) || fwrite($file, $data) !== strlen($data) || !fflush($file)) {
        throw new RuntimeException('Cannot store login counter');
    }
    fclose($file);
}

function uploadedImage(): ?array
{
    $image = $_FILES['image'] ?? null;
    if ($image === null || $image['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($image['error'] !== UPLOAD_ERR_OK || $image['size'] > 4 * 1024 * 1024 ||
        !is_uploaded_file($image['tmp_name'])) {
        reply(422, ['error' => 'Fotografija mora biti manja od 4 MB.']);
    }
    $size = @getimagesize($image['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_WEBP => 'image/webp'];
    if ($size === false || !isset($types[$size[2]]) || $size[0] < 1 || $size[1] < 1 ||
        $size[0] > 6000 || $size[1] > 6000 || $size[0] * $size[1] > 24000000) {
        reply(422, ['error' => 'Izaberite JPG, PNG ili WebP fotografiju do 6.000 piksela po strani i ukupno 24 megapiksela.']);
    }
    return ['path' => $image['tmp_name'], 'type' => $types[$size[2]]];
}

try {
    $storage = getenv('RASKRSCA_BLOG_STORAGE') ?: dirname(__DIR__, 2) . '/.raskrsca-blog';
    $directory = "$storage/posts";
    $method = $_SERVER['REQUEST_METHOD'];
    $action = $_GET['action'] ?? 'posts';
    $id = $_GET['id'] ?? '';
    $validId = is_string($id) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $id) && strlen($id) <= 85;
    $postPath = $validId ? "$directory/$id.json" : '';

    if ($method === 'GET' && $action === 'posts') {
        $posts = [];
        foreach (glob("$directory/*.json") ?: [] as $path) {
            $post = publicPost(readRecord($path));
            unset($post['body']);
            $posts[] = $post;
        }
        usort($posts, fn($a, $b) => [$b['publishedAt'], $b['id']] <=> [$a['publishedAt'], $a['id']]);
        reply(200, ['posts' => $posts]);
    }

    if ($method === 'GET' && in_array($action, ['post', 'image'], true)) {
        if (!$validId || !is_file($postPath)) {
            reply(404, ['error' => 'Traženi tekst nije pronađen.']);
        }
        $post = readRecord($postPath);
        if ($action === 'post') {
            reply(200, ['post' => publicPost($post)]);
        }
        $image = $post['imageFile'] === null ? '' : "$directory/{$post['imageFile']}";
        if (!is_file($image)) {
            reply(404, ['error' => 'Fotografija nije pronađena.']);
        }
        header('Content-Type: ' . $post['imageType']);
        readfile($image);
        exit;
    }

    $adminAction = ($method === 'GET' && $action === 'session') ||
        ($method === 'POST' && in_array($action, ['login', 'logout', 'save'], true));
    if (!$adminAction) {
        reply(405, ['error' => 'Ova radnja nije dostupna.']);
    }
    header('X-Robots-Tag: noindex');
    $https = !empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off';
    $local = PHP_SAPI === 'cli-server' && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
    if (!$https && !$local) {
        reply(403, ['error' => 'Uredništvo zahteva HTTPS vezu.']);
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('raskrsca_editor');
    session_set_cookie_params(['path' => '/api/blog.php', 'secure' => $https, 'httponly' => true, 'samesite' => 'Strict']);
    if (!session_start()) {
        throw new RuntimeException('Cannot start editor session');
    }
    if ($_SESSION['expires'] ?? false) {
        if ($_SESSION['expires'] <= time()) {
            $_SESSION = [];
        }
    }
    $token = $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    $accountsFile = "$storage/owners.json";
    $owners = is_file($accountsFile) ? readRecord($accountsFile) : [];
    $owner = $_SESSION['owner'] ?? '';
    $signedIn = isset($owners[$owner]) && hash_equals($owners[$owner], $_SESSION['ownerHash'] ?? '');

    if ($action === 'session') {
        reply(200, ['owner' => $signedIn ? $owner : null, 'csrf' => $token, 'configured' => count($owners) > 0]);
    }
    if (!hash_equals($token, $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        reply(403, ['error' => 'Sesija je istekla. Osvežite stranicu i pokušajte ponovo.']);
    }
    if ($action === 'login') {
        if (!$owners) {
            reply(503, ['error' => 'Nalozi uredništva još nisu podešeni.']);
        }
        $email = strtolower(field('email', 254));
        $password = $_POST['password'] ?? '';
        limitLogin($storage);
        $hash = $owners[$email] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        if (!is_string($password) || strlen($password) > 72 || str_contains($password, "\0") ||
            !password_verify($password, $hash) || !isset($owners[$email])) {
            reply(401, ['error' => 'Mejl adresa ili lozinka nije ispravna.']);
        }
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Cannot rotate session');
        }
        $token = bin2hex(random_bytes(32));
        $_SESSION = ['owner' => $email, 'ownerHash' => $hash, 'csrf' => $token, 'expires' => time() + 28800];
        reply(200, ['owner' => $email, 'csrf' => $token, 'configured' => true]);
    }
    if (!$signedIn) {
        reply(401, ['error' => 'Prijavite se da biste uređivali blog.']);
    }
    if ($action === 'logout') {
        $_SESSION = [];
        session_destroy();
        setcookie(session_name(), '', ['expires' => 1, 'path' => '/api/blog.php', 'secure' => $https,
            'httponly' => true, 'samesite' => 'Strict']);
        reply(200, ['owner' => null]);
    }

    $title = field('title', 120);
    $excerpt = field('excerpt', 280);
    $body = field('body', 20000);
    $image = uploadedImage();
    $imageAlt = field('imageAlt', 180, $image !== null);
    if ($id !== '' && (!$validId || !is_file($postPath))) {
        reply(404, ['error' => 'Tekst za izmenu nije pronađen.']);
    }
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Cannot create post storage');
    }
    if ($id === '') {
        $slug = strtr($title, ['Č' => 'C', 'Ć' => 'C', 'Š' => 'S', 'Ž' => 'Z', 'Đ' => 'Dj',
            'č' => 'c', 'ć' => 'c', 'š' => 's', 'ž' => 'z', 'đ' => 'dj']);
        $slug = trim(substr(preg_replace('/[^a-z0-9]+/', '-', strtolower($slug)), 0, 60), '-');
        $id = ($slug ?: 'tekst') . '-' . bin2hex(random_bytes(8));
        $postPath = "$directory/$id.json";
    }

    $lock = fopen("$directory/$id.lock", 'c');
    if (!$lock || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('Cannot lock post');
    }
    $previous = is_file($postPath) ? readRecord($postPath) : null;
    if ($previous !== null && $previous['version'] !== ($_POST['version'] ?? null)) {
        reply(409, ['error' => 'Tekst je u međuvremenu izmenjen. Kopirajte svoje izmene i ponovo otvorite tekst.']);
    }
    if ($previous !== null && $previous['imageFile'] !== null && $imageAlt === '') {
        reply(422, ['error' => 'Unesite kratak opis fotografije.']);
    }
    $newImage = $image === null ? null : $id . '-' . bin2hex(random_bytes(8)) . '.image';
    if ($newImage !== null && !move_uploaded_file($image['path'], "$directory/$newImage")) {
        throw new RuntimeException('Cannot store uploaded image');
    }
    $post = [
        'id' => $id, 'title' => $title, 'excerpt' => $excerpt, 'body' => $body,
        'publishedAt' => $previous['publishedAt'] ?? gmdate(DATE_ATOM),
        'version' => bin2hex(random_bytes(8)),
        'imageFile' => $newImage ?? $previous['imageFile'] ?? null,
        'imageType' => $image['type'] ?? $previous['imageType'] ?? null,
        'imageAlt' => $imageAlt,
    ];
    try {
        writePost($directory, $post);
    } catch (Throwable $error) {
        if ($newImage !== null) {
            unlink("$directory/$newImage");
        }
        throw $error;
    }
    if ($newImage !== null && isset($previous['imageFile'])) {
        @unlink("$directory/{$previous['imageFile']}");
    }
    fclose($lock);
    reply($previous === null ? 201 : 200, ['post' => publicPost($post)]);
} catch (Throwable $error) {
    error_log($error->getMessage());
    reply(500, ['error' => 'Došlo je do greške. Pokušajte ponovo.']);
}
