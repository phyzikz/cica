<?php

namespace App;

class ImageService
{
    public const MIN_W = 320;
    public const MIN_H = 200;
    public const MAX_W = 1920;
    public const MAX_H = 1080;

    public static function validateAndSave(array $file, string $destDir): string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \RuntimeException('Hibás feltöltés.');
        }
        $info = @getimagesize($file['tmp_name']);
        if ($info === false) {
            throw new \RuntimeException('Nem képállomány.');
        }
        $w = (int) $info[0];
        $h = (int) $info[1];
        if ($w < self::MIN_W || $h < self::MIN_H) {
            throw new \RuntimeException('A kép legalább 320×200 pixel kell legyen.');
        }
        $mime = $info['mime'] ?? '';
        $ext = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            default => throw new \RuntimeException('Csak JPG és PNG engedélyezett.'),
        };
        $img = self::loadImage($file['tmp_name'], $ext);
        if ($w > self::MAX_W || $h > self::MAX_H) {
            $img = self::resizeToFit($img, $w, $h, self::MAX_W, self::MAX_H);
        }
        $name = bin2hex(random_bytes(12)) . '.' . $ext;
        if (!is_dir($destDir)) {
            mkdir($destDir, 0755, true);
        }
        $path = $destDir . DIRECTORY_SEPARATOR . $name;
        self::saveImage($img, $path, $ext);
        imagedestroy($img);

        return $name;
    }

    private static function loadImage(string $path, string $ext): \GdImage
    {
        return $ext === 'png'
            ? imagecreatefrompng($path)
            : imagecreatefromjpeg($path);
    }

    private static function saveImage(\GdImage $img, string $path, string $ext): void
    {
        if ($ext === 'png') {
            imagepng($img, $path, 6);
        } else {
            imagejpeg($img, $path, 85);
        }
    }

    private static function resizeToFit(\GdImage $src, int $w, int $h, int $maxW, int $maxH): \GdImage
    {
        $ratio = min($maxW / $w, $maxH / $h, 1.0);
        if ($ratio >= 1.0) {
            return $src;
        }
        $nw = (int) round($w * $ratio);
        $nh = (int) round($h * $ratio);
        $dst = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);

        return $dst;
    }
}