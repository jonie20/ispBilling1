<?php

declare(strict_types=1);

/**
 * Secure upload handling shared across modules (customer photos now;
 * ticket screenshots and technician job photos reuse this later).
 * Validates real image content (not just the extension/MIME the client
 * claims), enforces a size cap, and writes with a randomized filename.
 */
class FileUpload
{
    private const ALLOWED_IMAGE_TYPES = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_GIF => 'gif',
        IMAGETYPE_WEBP => 'webp',
    ];

    private const MAX_BYTES = 3 * 1024 * 1024; // 3MB

    /**
     * @return array{success: bool, path?: string, message?: string}
     */
    public static function handleImage(array $file, string $subDir): array
    {
        if (!isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return ['success' => false, 'message' => 'No file uploaded.'];
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => 'Upload failed (error code ' . $file['error'] . ').'];
        }

        if ($file['size'] > self::MAX_BYTES) {
            return ['success' => false, 'message' => 'File is too large. Maximum size is 3MB.'];
        }

        $imageInfo = @getimagesize($file['tmp_name']);
        if ($imageInfo === false || !isset(self::ALLOWED_IMAGE_TYPES[$imageInfo[2]])) {
            return ['success' => false, 'message' => 'Only JPG, PNG, GIF or WEBP images are allowed.'];
        }

        $extension = self::ALLOWED_IMAGE_TYPES[$imageInfo[2]];
        $targetDir = rtrim(UPLOADS_PATH, '/') . '/' . trim($subDir, '/');

        if (!is_dir($targetDir) && !mkdir($targetDir, 0755, true) && !is_dir($targetDir)) {
            return ['success' => false, 'message' => 'Could not create upload directory.'];
        }

        $filename = bin2hex(random_bytes(16)) . '.' . $extension;
        $destination = $targetDir . '/' . $filename;

        if (!move_uploaded_file($file['tmp_name'], $destination)) {
            return ['success' => false, 'message' => 'Could not save the uploaded file.'];
        }

        chmod($destination, 0644);

        return ['success' => true, 'path' => trim($subDir, '/') . '/' . $filename];
    }

    public static function delete(?string $relativePath): void
    {
        if (!$relativePath) {
            return;
        }
        $fullPath = rtrim(UPLOADS_PATH, '/') . '/' . ltrim($relativePath, '/');
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}
