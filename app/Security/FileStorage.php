<?php

declare(strict_types=1);

namespace App\Security;

use App\Helpers\Config;
use RuntimeException;

/**
 * Hardened private file upload & retrieval outside public webroot.
 */
final class FileStorage
{
    /** @var array<string, list<string>> */
    private const MIME_EXT_MAP = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png'],
        'image/webp' => ['webp'],
        'application/pdf' => ['pdf'],
    ];

    /**
     * @param array{tmp_name:string,name:string,size:int,error:int} $file
     * @return array{relative_path:string,mime_type:string,file_size:int,original_name:string}
     */
    public static function storeUploadedFile(array $file, int $organizationId, string $category, bool $allowPdf = false): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('File upload failed with code ' . (int) ($file['error'] ?? -1));
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            throw new RuntimeException('Uploaded temporary file not found.');
        }

        $maxBytes = (int) Config::get('security.uploads.max_bytes', 5 * 1024 * 1024);
        $size = (int) ($file['size'] ?? filesize($tmpPath));
        if ($size <= 0 || $size > $maxBytes) {
            throw new RuntimeException('File size exceeds allowed limit.');
        }

        $originalName = basename((string) ($file['name'] ?? 'upload'));
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $allowedExt = $allowPdf ? ['jpg', 'jpeg', 'png', 'webp', 'pdf'] : ['jpg', 'jpeg', 'png', 'webp'];
        if (!in_array($ext, $allowedExt, true)) {
            throw new RuntimeException('Disallowed file extension.');
        }

        // Real MIME detection via fileinfo
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->file($tmpPath);
        if (!isset(self::MIME_EXT_MAP[$detectedMime]) || !in_array($ext, self::MIME_EXT_MAP[$detectedMime], true)) {
            throw new RuntimeException('File MIME type does not match allowed extension.');
        }
        if (!$allowPdf && $detectedMime === 'application/pdf') {
            throw new RuntimeException('PDF files are not permitted for this upload category.');
        }

        $safeCategory = preg_replace('/[^a-z0-9_-]/', '', strtolower($category)) ?: 'general';
        $baseDir = self::basePrivateDir();
        $targetDir = $baseDir . DIRECTORY_SEPARATOR . 'org_' . $organizationId . DIRECTORY_SEPARATOR . $safeCategory;
        if (!is_dir($targetDir) && !mkdir($targetDir, 0750, true) && !is_dir($targetDir)) {
            throw new RuntimeException('Failed to create private upload directory.');
        }

        $randomName = bin2hex(random_bytes(16));
        if ($detectedMime === 'application/pdf') {
            self::assertValidPdfSignature($tmpPath);
            $finalName = $randomName . '.pdf';
            $destPath = $targetDir . DIRECTORY_SEPARATOR . $finalName;
            self::moveOrCopy($tmpPath, $destPath);
            $finalSize = (int) filesize($destPath);
            $finalMime = 'application/pdf';
        } else {
            // Re-encode raster images via GD to strip EXIF and neutralize embedded polyglot payloads
            $finalName = $randomName . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
            $destPath = $targetDir . DIRECTORY_SEPARATOR . $finalName;
            self::reencodeImage($tmpPath, $destPath, $detectedMime);
            $finalSize = (int) filesize($destPath);
            $finalMime = $detectedMime;
        }

        $relativePath = 'org_' . $organizationId . '/' . $safeCategory . '/' . $finalName;

        return [
            'relative_path' => $relativePath,
            'mime_type' => $finalMime,
            'file_size' => $finalSize,
            'original_name' => $originalName,
        ];
    }

    public static function resolveSafePath(string $relativePath, int $expectedOrganizationId): string
    {
        $clean = str_replace('\\', '/', ltrim($relativePath, '/\\'));
        if (str_contains($clean, '..') || !str_starts_with($clean, 'org_' . $expectedOrganizationId . '/')) {
            throw new RuntimeException('Unauthorized file path access.');
        }

        $base = realpath(self::basePrivateDir());
        if ($base === false) {
            throw new RuntimeException('Private storage directory unavailable.');
        }

        $full = realpath($base . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean));
        if ($full === false || !str_starts_with($full, $base . DIRECTORY_SEPARATOR) || !is_file($full)) {
            throw new RuntimeException('Requested file not found.');
        }

        return $full;
    }

    public static function basePrivateDir(): string
    {
        $path = (string) Config::get('app.private_uploads_path', BASE_PATH . '/storage/private_uploads');
        if (!is_dir($path)) {
            mkdir($path, 0750, true);
        }
        return $path;
    }

    private static function assertValidPdfSignature(string $tmpPath): void
    {
        $fh = fopen($tmpPath, 'rb');
        if ($fh === false) {
            throw new RuntimeException('Cannot inspect PDF header.');
        }
        $header = fread($fh, 5);
        fclose($fh);
        if ($header !== '%PDF-') {
            throw new RuntimeException('Invalid PDF signature.');
        }
    }

    private static function reencodeImage(string $srcPath, string $destPath, string $mime): void
    {
        $info = @getimagesize($srcPath);
        if ($info === false || $info[0] <= 0 || $info[1] <= 0 || $info[0] > 8000 || $info[1] > 8000) {
            throw new RuntimeException('Invalid or oversized image dimensions.');
        }

        $img = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($srcPath),
            'image/png' => @imagecreatefrompng($srcPath),
            'image/webp' => @imagecreatefromwebp($srcPath),
            default => false,
        };

        if ($img === false) {
            throw new RuntimeException('Corrupted image data.');
        }

        try {
            $ok = match ($mime) {
                'image/jpeg' => imagejpeg($img, $destPath, 88),
                'image/png' => imagepng($img, $destPath, 6),
                'image/webp' => imagewebp($img, $destPath, 88),
                default => false,
            };
            if (!$ok) {
                throw new RuntimeException('Failed to store sanitized image.');
            }
        } finally {
            imagedestroy($img);
        }
    }

    private static function moveOrCopy(string $src, string $dest): void
    {
        if (is_uploaded_file($src)) {
            if (!move_uploaded_file($src, $dest)) {
                throw new RuntimeException('Failed to move uploaded file.');
            }
            return;
        }
        if (!copy($src, $dest)) {
            throw new RuntimeException('Failed to copy file.');
        }
    }
}
