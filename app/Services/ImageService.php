<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;

class ImageService
{
    /**
     * Convert an uploaded image to WebP and store it on the given disk/directory.
     */
    public function storeAsWebp(UploadedFile $file, string $directory, string $disk = 'public', int $quality = 85): string
    {
        $filename = Str::uuid() . '.webp';
        $path = trim($directory, '/') . '/' . $filename;

        try {
            $manager = new ImageManager(new Driver());
            $encoded = $manager
                ->decodePath($file->getRealPath())
                ->encode(new WebpEncoder(quality: $quality));

            Storage::disk($disk)->put($path, (string) $encoded);
        } catch (\Throwable $e) {
            throw ValidationException::withMessages([
                'image' => 'The uploaded image could not be processed. Please upload a valid PNG, JPG, or WebP file.',
            ]);
        }

        return $path;
    }
}
