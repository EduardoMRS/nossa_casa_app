<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MediaOptimizer
{
    public static function createPreview(string $diskName, string $originalPath): ?string
    {
        $disk = Storage::disk($diskName);

        if (! $disk->exists($originalPath)) {
            return null;
        }

        $extension = strtolower(pathinfo($originalPath, PATHINFO_EXTENSION));

        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return null;
        }

        $stream = $disk->readStream($originalPath);
        if (! $stream) {
            return null;
        }

        $binaryData = stream_get_contents($stream);
        fclose($stream);

        $image = @imagecreatefromstring($binaryData);
        if (! $image) {
            return null;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        $maxWidth = 1200;

        if ($width > $maxWidth) {
            $newWidth = $maxWidth;
            $newHeight = (int) floor($height * ($maxWidth / $width));

            $resizedImage = imagecreatetruecolor($newWidth, $newHeight);
            imagealphablending($resizedImage, false);
            imagesavealpha($resizedImage, true);
            imagecopyresampled($resizedImage, $image, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
            imagedestroy($image);
            $image = $resizedImage;
        }

        ob_start();
        imagewebp($image, null, 80);
        $compressedData = ob_get_clean();
        imagedestroy($image);

        if (! $compressedData) {
            return null;
        }

        $filename = 'previews/'.Str::uuid().'.webp';

        return $disk->put($filename, $compressedData) ? $filename : null;
    }

    /**
     * Compress a video (including live stream recordings) using FFmpeg (H.264/AAC, faststart).
     * Returns the compressed storage path or null when FFmpeg is unavailable or compression fails.
     */
    public static function compressVideo(string $diskName, string $originalPath): ?string
    {
        $disk = Storage::disk($diskName);

        if (! $disk->exists($originalPath)) {
            return null;
        }

        $extension = strtolower(pathinfo($originalPath, PATHINFO_EXTENSION));

        if (! in_array($extension, ['mp4', 'mov', 'mkv', 'webm', 'avi'], true)) {
            return null;
        }

        $ffmpeg = (string) config('media.restream.ffmpeg_bin', 'ffmpeg');
        $tempInput = tempnam(sys_get_temp_dir(), 'nc_vin_').'.'.$extension;
        $tempOutput = tempnam(sys_get_temp_dir(), 'nc_vout_').'.mp4';

        $stream = $disk->readStream($originalPath);
        if (! $stream) {
            return null;
        }

        $outHandle = fopen($tempInput, 'wb');
        if (! $outHandle) {
            fclose($stream);

            return null;
        }

        stream_copy_to_stream($stream, $outHandle);
        fclose($stream);
        fclose($outHandle);

        try {
            $cmd = sprintf(
                '%s -y -hide_banner -loglevel error -i %s -c:v libx264 -crf 28 -preset veryfast -movflags +faststart -c:a aac -b:a 128k %s',
                escapeshellarg($ffmpeg),
                escapeshellarg($tempInput),
                escapeshellarg($tempOutput),
            );

            $exitCode = 0;
            $output = [];
            exec($cmd, $output, $exitCode);

            if ($exitCode !== 0 || ! is_file($tempOutput) || filesize($tempOutput) === 0) {
                return null;
            }

            $compressedPath = 'optimized/'.Str::uuid().'.mp4';
            $readOut = fopen($tempOutput, 'rb');

            if (! $readOut) {
                return null;
            }

            $stored = $disk->put($compressedPath, $readOut);
            fclose($readOut);

            return $stored ? $compressedPath : null;
        } finally {
            @unlink($tempInput);
            @unlink($tempOutput);
        }
    }
}
