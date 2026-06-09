<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

/**
 * Handles cover-image and avatar uploads on the "public" disk (Section B5).
 * Returns a full public URL. Old files are deleted to avoid orphans.
 */
class ImageService
{
    private const AVATAR_DIR = 'avatars';

    private const COVER_DIR = 'covers';

    private ImageManager $manager;

    public function __construct()
    {
        $this->manager = new ImageManager(new Driver);
    }

    /**
     * Store a 300x300 cropped avatar thumbnail and return its public URL.
     */
    public function storeAvatar(UploadedFile $file, ?string $oldUrl = null): string
    {
        $this->deleteByUrl($oldUrl);

        $image = $this->manager->read($file->getRealPath());
        // cover() resizes + crops to exactly 300x300, preserving aspect ratio.
        $image->cover(300, 300);

        $path = self::AVATAR_DIR.'/'.Str::uuid().'.jpg';
        Storage::disk('public')->put($path, (string) $image->toJpeg(85));

        return Storage::disk('public')->url($path);
    }

    /**
     * Store a post cover image (kept at original size) and return its public URL.
     */
    public function storeCover(UploadedFile $file, ?string $oldUrl = null): string
    {
        $this->deleteByUrl($oldUrl);

        $ext = $file->getClientOriginalExtension() ?: 'jpg';
        $path = self::COVER_DIR.'/'.Str::uuid().'.'.$ext;
        Storage::disk('public')->putFileAs(self::COVER_DIR, $file, basename($path));

        return Storage::disk('public')->url($path);
    }

    public function deleteByUrl(?string $url): void
    {
        if (! $url) {
            return;
        }

        $needle = '/storage/';
        $pos = strpos($url, $needle);
        if ($pos === false) {
            return;
        }

        $path = substr($url, $pos + strlen($needle));
        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }
}
