<?php

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Picqer\Barcode\BarcodeGeneratorSVG;

class Media
{
    /**
     * Store an uploaded photo on the public disk and return its relative path.
     */
    public static function storePhoto(UploadedFile $file, string $directory, ?string $current = null): string
    {
        $disk = Storage::disk('public');

        try {
            // Make sure the target directory exists even on a fresh deploy where
            // `storage/app/public` has not been created yet.
            if (! $disk->exists($directory)) {
                $disk->makeDirectory($directory, 0755, true);
            }

            if ($current) {
                $disk->delete($current);
            }

            $path = $file->store($directory, 'public');
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([
                'photo' => 'Foto gagal diunggah. Coba lagi.',
            ]);
        }

        if (! is_string($path) || $path === '') {
            throw ValidationException::withMessages([
                'photo' => 'Foto gagal diunggah. Coba lagi.',
            ]);
        }

        return $path;
    }

    public static function deletePhoto(?string $path): void
    {
        if ($path) {
            try {
                Storage::disk('public')->delete($path);
            } catch (\Throwable $e) {
                // Ignore cleanup failures so a missing file never breaks a request.
            }
        }
    }

    public static function photoUrl(?string $path): ?string
    {
        // Own route, so images load even when `storage:link` is missing.
        return $path ? '/media/'.ltrim($path, '/') : null;
    }

    /**
     * Code 128 barcode as an inline SVG string (no GD dependency).
     */
    public static function barcodeSvg(string $code, float $height = 48): string
    {
        $generator = new BarcodeGeneratorSVG();

        return $generator->getBarcode($code, BarcodeGeneratorSVG::TYPE_CODE_128, 1.4, $height);
    }

    /**
     * QR code as an inline SVG string.
     */
    public static function qrSvg(string $text, int $size = 150): string
    {
        $renderer = new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd());

        return (new Writer($renderer))->writeString($text);
    }
}
