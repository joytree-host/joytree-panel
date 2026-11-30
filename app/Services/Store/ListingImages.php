<?php

namespace Pterodactyl\Services\Store;

use RuntimeException;

/**
 * Every uploaded picture is decoded and written again, so what ends up on disk is always a plain image with no
 * metadata and nothing hidden inside it, whatever the person uploaded.
 */
class ListingImages
{
    public const MAX_SIDE = 6000;
    public const MAX_PIXELS = 24000000;

    /** The format images are stored in. */
    public static function extension(): string
    {
        return function_exists('imagewebp') ? 'webp' : 'png';
    }

    /**
     * @param string $source path of the uploaded file
     * @param string $target path to write, with the extension from extension()
     * @param int|null $square when set, centre-crop to a square of this many pixels (icons)
     * @param int $maxWidth otherwise shrink to at most this wide, keeping the shape (screenshots)
     *
     * @throws RuntimeException when the file is not a usable image
     */
    public static function process(string $source, string $target, ?int $square = null, int $maxWidth = 1280): void
    {
        $info = @getimagesize($source);
        if ($info === false || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true)) {
            throw new RuntimeException('That file is not a PNG, JPG or WebP image.');
        }
        [$w, $h] = $info;
        if ($w < 1 || $h < 1 || $w > self::MAX_SIDE || $h > self::MAX_SIDE || $w * $h > self::MAX_PIXELS) {
            throw new RuntimeException('That image is too large. Use one under 6000 pixels on each side.');
        }

        $data = @file_get_contents($source);
        $image = $data === false ? false : @imagecreatefromstring($data);
        if ($image === false) {
            throw new RuntimeException('That image could not be read.');
        }

        if ($square !== null) {
            $side = min($w, $h);
            $out = imagecreatetruecolor($square, $square);
            self::transparent($out);
            imagecopyresampled($out, $image, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), $square, $square, $side, $side);
        } else {
            $nw = min($w, $maxWidth);
            $nh = max(1, (int) round($h * ($nw / $w)));
            if ($nh > 2400) {
                $nw = max(1, (int) round($nw * (2400 / $nh)));
                $nh = 2400;
            }
            $out = imagecreatetruecolor($nw, $nh);
            self::transparent($out);
            imagecopyresampled($out, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);
        }

        $ok = self::extension() === 'webp' ? imagewebp($out, $target, 86) : imagepng($out, $target, 6);
        imagedestroy($image);
        imagedestroy($out);

        if (!$ok) {
            throw new RuntimeException('The image could not be saved.');
        }
    }

    private static function transparent($image): void
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    }
}
