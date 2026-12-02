<?php
declare(strict_types=1);

/** Client MIME and filenames never select the stored content type. */
function coreInspectImageFile(string $path, bool $allowIcon = false): string
{
    $size = is_file($path) && !is_link($path) ? filesize($path) : false;
    if ($size === false || $size < 1 || $size > 10 * 1024 * 1024) {
        throw new InvalidArgumentException('A imagem deve ter até 10 MB.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    if ($allowIcon && in_array($mime, ['image/x-icon', 'image/vnd.microsoft.icon'], true)) {
        $bytes = file_get_contents($path);
        if ($size < 22) throw new InvalidArgumentException('Arquivo ICO inválido.');
        $header = unpack('vreserved/vtype/vcount', substr($bytes, 0, 6));
        if (!$header || $header['reserved'] !== 0 || $header['type'] !== 1
            || $header['count'] < 1 || $header['count'] > 256 || $size < 6 + 16 * $header['count']) {
            throw new InvalidArgumentException('Arquivo ICO inválido.');
        }
        for ($i = 0; $i < $header['count']; $i++) {
            $entry = unpack('Vsize/Voffset', substr($bytes, 6 + 16 * $i + 8, 8));
            if ($entry['size'] < 1 || $entry['offset'] < 6 + 16 * $header['count'] || $entry['offset'] + $entry['size'] > $size) {
                throw new InvalidArgumentException('Arquivo ICO inválido.');
            }
        }
        return 'ico';
    }
    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $info = @getimagesize($path);
    if (!isset($types[$mime]) || !$info || ($info['mime'] ?? '') !== $mime
        || $info[0] < 1 || $info[1] < 1 || $info[0] > 10000 || $info[1] > 10000
        || $info[0] * $info[1] > 20000000) {
        throw new InvalidArgumentException('Use uma imagem JPG, PNG ou WebP válida, com até 20 megapixels.');
    }
    $decoded = @imagecreatefromstring((string)file_get_contents($path));
    if ($decoded === false) throw new InvalidArgumentException('A imagem está danificada ou incompleta.');
    imagedestroy($decoded);
    return $types[$mime];
}

function coreStoreImageUpload(array $file, string $directory, string $prefix, bool $allowIcon = false): string
{
    $temporary = $file['tmp_name'] ?? null;
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($temporary) || !is_uploaded_file($temporary)) {
        throw new InvalidArgumentException('Upload inválido.');
    }
    $extension = coreInspectImageFile($temporary, $allowIcon);
    $originalExtension = strtolower(pathinfo(is_string($file['name'] ?? null) ? $file['name'] : '', PATHINFO_EXTENSION));
    if (!in_array($originalExtension, $extension === 'jpg' ? ['jpg', 'jpeg'] : [$extension], true)) {
        throw new InvalidArgumentException('A extensão da imagem não corresponde ao conteúdo.');
    }
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Não foi possível preparar o armazenamento.');
    }
    $name = preg_replace('/[^a-zA-Z0-9_-]/', '_', $prefix) . '_' . bin2hex(random_bytes(16)) . '.' . $extension;
    if (!move_uploaded_file($temporary, rtrim($directory, '/\\') . '/' . $name)) {
        throw new RuntimeException('Não foi possível salvar a imagem.');
    }
    return $name;
}

function coreRemoveImageFile(string $directory, ?string $name): void
{
    if (!$name || basename($name) !== $name || str_contains($name, '\\')) return;
    $path = rtrim($directory, '/\\') . '/' . $name;
    if (is_file($path) && !is_link($path) && !unlink($path)) {
        throw new RuntimeException('Não foi possível remover a imagem anterior.');
    }
}
