<?php
declare(strict_types=1);

class MediaService {

    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /* =========================
    LISTAR
    ========================= */

    public function all(): array
    {
        $stmt = $this->pdo->query("
            SELECT * FROM core_media ORDER BY id DESC
        ");

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /* =========================
    UPLOAD
    ========================= */

    public function upload(array $file): void
    {
        require_once dirname(__DIR__, 2) . '/helpers/image_upload.php';

        $mediaDir  = STORAGE_PATH . '/media/';
        $thumbDir  = STORAGE_PATH . '/media/thumb/';


        /* garantir pastas */
        if (!is_dir($mediaDir)) {
            mkdir($mediaDir, 0755, true);
        }

        if (!is_dir($thumbDir)) {
            mkdir($thumbDir, 0755, true);
        }

        /* mover arquivo */
        $name = coreStoreImageUpload($file, $mediaDir, 'img');
        $originalPath = $mediaDir . $name;
        $thumbPath = $thumbDir . $name;

        /* gerar thumbnail */
        ImageService::createThumbnail(
            $originalPath,
            $thumbPath,
            400
        );

        /* salvar no banco */
        $stmt = $this->pdo->prepare("
            INSERT INTO core_media (file_name)
            VALUES (?)
        ");

        try {
            $stmt->execute([$name]);
        } catch (Throwable $e) {
            coreRemoveImageFile($mediaDir, $name);
            coreRemoveImageFile($thumbDir, $name);
            throw $e;
        }
    }

    /* =========================
    DELETE
    ========================= */

    public function delete(int $id): void
    {
        $stmt = $this->pdo->prepare("
            SELECT file_name FROM core_media WHERE id = ?
        ");
        $stmt->execute([$id]);

        $file = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$file) {
            return;
        }

        if (basename($file['file_name']) !== $file['file_name'] || str_contains($file['file_name'], '\\')) {
            throw new RuntimeException('Arquivo de mídia inválido.');
        }
        $original = STORAGE_PATH . '/media/' . $file['file_name'];
        $thumb    = STORAGE_PATH . '/media/thumb/' . $file['file_name'];

        if (file_exists($original)) {
            unlink($original);
        }

        if (file_exists($thumb)) {
            unlink($thumb);
        }

        $del = $this->pdo->prepare("
            DELETE FROM core_media WHERE id = ?
        ");
        $del->execute([$id]);
    }
}