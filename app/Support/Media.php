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

        // Create the target directory directly on disk so a missing or
        // non-writable parent is reported with the real operating-system
        // error instead of a silent false from Flysystem.
        $absoluteDirectory = storage_path('app/public/'.trim($directory, '/'));
        if (! is_dir($absoluteDirectory)) {
            error_clear_last();
            if (! @mkdir($absoluteDirectory, 0755, true) && ! is_dir($absoluteDirectory)) {
                $error = error_get_last()['message'] ?? 'folder upload tidak dapat dibuat';
                \Illuminate\Support\Facades\Log::error('Photo upload: cannot create directory', [
                    'directory' => $absoluteDirectory,
                    'error' => $error,
                ]);

                throw ValidationException::withMessages([
                    'photo' => 'Foto gagal diunggah. '.$error,
                ]);
            }
        }

        try {
            if (! $disk->exists($directory)) {
                $disk->makeDirectory($directory);
            }

            if ($current) {
                try {
                    $disk->delete($current);
                } catch (\Throwable $e) {
                    // Ignore cleanup failures so a missing file never breaks a request.
                }
            }

            $path = $disk->putFile($directory, $file);

            // Flysystem can return false without throwing when the disk is not
            // writable. Fall back to a direct move in that case.
            if (! is_string($path) || $path === '') {
                error_clear_last();
                $name = method_exists($file, 'hashName') ? $file->hashName() : uniqid('photo_').'.jpg';
                if (! @copy($file->getRealPath(), $absoluteDirectory.'/'.$name)) {
                    $error = error_get_last()['message'] ?? 'file tidak dapat disimpan';
                    throw new \RuntimeException($error);
                }
                $path = trim($directory, '/').'/'.$name;
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Photo upload failed', [
                'directory' => $directory,
                'error' => $e->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'photo' => 'Foto gagal diunggah. '.$e->getMessage(),
            ]);
        }

        if (! is_string($path) || $path === '') {
            throw ValidationException::withMessages([
                'photo' => 'Foto gagal diunggah. File tidak dapat disimpan.',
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
