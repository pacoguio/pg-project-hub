<?php

/**
 * @package     Joomla.Plugin
 * @subpackage  System.pg_framework
 *
 * @copyright   (C) 2026 Paco Guio - pacoguio.com
 * @license     GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

namespace PacoGuio\Plugin\System\PgFramework\Helper;

defined('_JEXEC') or die;

use Joomla\CMS\Uri\Uri;
use Joomla\Filesystem\Path;
use Joomla\Registry\Registry;

final class BlogImageHelper
{
    public static function processArticleBlogImage(array $fileInfo, Registry $params): array
    {
        if (empty($fileInfo['tmp_name']) || !is_uploaded_file($fileInfo['tmp_name'])) {
            return ['success' => false, 'message' => 'No se recibió ninguna imagen válida.'];
        }
        $origName = (string) ($fileInfo['name'] ?? 'blog-image.jpg');
        $ext      = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return ['success' => false, 'message' => 'Formato no soportado. Usa JPG, PNG o WebP.'];
        }
        if ((int) ($fileInfo['size'] ?? 0) > 12 * 1024 * 1024) {
            return ['success' => false, 'message' => 'La imagen supera el máximo de 12 MB.'];
        }

        $relDir = 'images/pg_blog/' . date('Y') . '/' . date('m') . '/' . date('d');
        $absDir = Path::clean(JPATH_ROOT . '/' . $relDir);
        if (!is_dir($absDir) && !@mkdir($absDir, 0755, true) && !is_dir($absDir)) {
            return ['success' => false, 'message' => 'No se pudo crear la carpeta ' . $relDir];
        }

        $cleanBase = trim(strtolower((string) preg_replace('/[^a-zA-Z0-9_-]+/', '-', pathinfo($origName, PATHINFO_FILENAME))), '-') ?: 'post';
        $baseSlug  = $cleanBase . '-' . substr((string) time(), -4) . random_int(10, 99);
        $origFileRel = "{$relDir}/{$baseSlug}.{$ext}";
        if (!@move_uploaded_file($fileInfo['tmp_name'], JPATH_ROOT . '/' . $origFileRel)) {
            return ['success' => false, 'message' => 'No se pudo guardar la imagen original.'];
        }

        $quality  = max(50, min(100, (int) $params->get('blog_crop_quality', 90)));
        $variants = [
            'small'     => self::parseSize((string) $params->get('blog_img_small_size', '360x247'), 360, 247),
            'thumbnail' => self::parseSize((string) $params->get('blog_img_thumb_size', '720x500'), 720, 500),
            'medium'    => self::parseSize((string) $params->get('blog_img_medium_size', '600x400'), 600, 400),
            'large'     => self::parseSize((string) $params->get('blog_img_large_size', '750x521'), 750, 521),
        ];

        $generated = ['original' => $origFileRel, 'folder' => $relDir, 'sizes' => []];
        foreach ($variants as $key => [$tw, $th]) {
            $vRel = "{$relDir}/{$baseSlug}_{$key}.{$ext}";
            $ok   = self::createCroppedCopy(JPATH_ROOT . '/' . $origFileRel, JPATH_ROOT . '/' . $vRel, $ext, $tw, $th, $quality);
            $generated[$key] = $ok ? $vRel : $origFileRel;
            $generated['sizes'][$key] = "{$tw}x{$th}";
        }

        return [
            'success' => true,
            'message' => "Imagen subida a {$relDir} con 4 copias generadas.",
            'data'    => $generated,
            'rootUrl' => rtrim(Uri::root(true), '/') . '/',
        ];
    }

    private static function parseSize(string $raw, int $defW, int $defH): array
    {
        if (preg_match('/^(\d+)\s*[xX×]\s*(\d+)$/', trim($raw), $m) === 1) {
            return [max(80, min(2400, (int) $m[1])), max(80, min(2400, (int) $m[2]))];
        }
        return [$defW, $defH];
    }

    private static function createCroppedCopy(string $srcPath, string $dstPath, string $ext, int $dstW, int $dstH, int $quality): bool
    {
        if (!function_exists('imagecreatetruecolor')) {
            return @copy($srcPath, $dstPath);
        }
        $info = @getimagesize($srcPath);
        if ($info === false || $info[0] <= 0 || $info[1] <= 0) {
            return @copy($srcPath, $dstPath);
        }
        [$srcW, $srcH] = $info;
        $srcImg = match ($ext) {
            'jpg', 'jpeg' => function_exists('imagecreatefromjpeg') ? @imagecreatefromjpeg($srcPath) : false,
            'png'         => function_exists('imagecreatefrompng') ? @imagecreatefrompng($srcPath) : false,
            'webp'        => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($srcPath) : false,
            default       => false,
        };
        if ($srcImg === false) {
            return @copy($srcPath, $dstPath);
        }

        $srcRatio = $srcW / $srcH;
        $dstRatio = $dstW / $dstH;
        if ($srcRatio > $dstRatio) {
            $cropH = $srcH;
            $cropW = (int) round($srcH * $dstRatio);
            $srcX  = (int) round(($srcW - $cropW) / 2);
            $srcY  = 0;
        } else {
            $cropW = $srcW;
            $cropH = (int) round($srcW / $dstRatio);
            $srcX  = 0;
            $srcY  = (int) round(($srcH - $cropH) / 2);
        }

        $dstImg = imagecreatetruecolor($dstW, $dstH);
        if ($ext === 'png' || $ext === 'webp') {
            imagealphablending($dstImg, false);
            imagesavealpha($dstImg, true);
            $transparent = imagecolorallocatealpha($dstImg, 0, 0, 0, 127);
            imagefilledrectangle($dstImg, 0, 0, $dstW, $dstH, $transparent);
        }
        imagecopyresampled($dstImg, $srcImg, 0, 0, $srcX, $srcY, $dstW, $dstH, $cropW, $cropH);
        $saved = match ($ext) {
            'jpg', 'jpeg' => function_exists('imagejpeg') ? @imagejpeg($dstImg, $dstPath, $quality) : false,
            'png'         => function_exists('imagepng') ? @imagepng($dstImg, $dstPath, (int) round((100 - $quality) / 11)) : false,
            'webp'        => function_exists('imagewebp') ? @imagewebp($dstImg, $dstPath, $quality) : false,
            default       => false,
        };
        imagedestroy($srcImg);
        imagedestroy($dstImg);
        return $saved;
    }
}
