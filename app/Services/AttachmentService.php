<?php

namespace App\Services;

use App\Enums\AttachmentCategory;
use App\Models\Attachment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class AttachmentService
{
    public const ALLOWED_MIME = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    /** Sisi terpanjang foto setelah dikompres (piksel). */
    public const MAX_IMAGE_DIMENSION = 1920;

    public const IMAGE_QUALITY = 80;

    /** Batas piksel gambar yang dikompres; yang lebih besar disimpan apa adanya agar memori tidak habis. */
    private const MAX_IMAGE_PIXELS = 50_000_000;

    public function store(Model $attachable, UploadedFile $file, AttachmentCategory $category, User $user, ?string $label = null): Attachment
    {
        $mime = $file->getMimeType();

        if (! is_string($mime) || ! array_key_exists($mime, self::ALLOWED_MIME)) {
            throw ValidationException::withMessages([
                'file' => 'Jenis file tidak diizinkan. Gunakan JPG, PNG, WebP, atau PDF.',
            ]);
        }

        $extension = self::ALLOWED_MIME[$mime];
        $path = 'attachments/'.now()->format('Y/m').'/'.Str::uuid()->toString().'.'.$extension;

        $compressed = $this->compressImage($file, $mime);
        $size = $compressed !== null ? strlen($compressed) : (int) $file->getSize();

        if ($compressed !== null) {
            Storage::disk('local')->put($path, $compressed);
        } else {
            Storage::disk('local')->putFileAs(dirname($path), $file, basename($path));
        }

        // File ikut dibuang bila catatannya gagal dibuat atau transaksi di luarnya dibatalkan.
        DB::afterRollBack(fn () => Storage::disk('local')->delete($path));

        try {
            return Attachment::query()->create([
                'attachable_type' => $attachable::class,
                'attachable_id' => $attachable->getKey(),
                'category' => $category,
                'label' => $category === AttachmentCategory::Lainnya ? $label : null,
                'disk_path' => $path,
                'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
                'mime' => $mime,
                'size' => $size,
                'uploaded_by' => $user->id,
            ]);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);

            throw $exception;
        }
    }

    /**
     * Mengecilkan foto (JPEG, PNG, WebP): sisi terpanjang dibatasi dan kualitas diturunkan sedikit. Hasil dipakai hanya bila
     * lebih kecil dari aslinya. PDF tidak diubah. Gagal memproses berarti file asli yang disimpan.
     */
    private function compressImage(UploadedFile $file, string $mime): ?string
    {
        if (! str_starts_with($mime, 'image/') || ! extension_loaded('gd')) {
            return null;
        }

        $info = @getimagesize($file->getRealPath());

        if ($info === false || $info[0] * $info[1] > self::MAX_IMAGE_PIXELS) {
            return null;
        }

        $original = (string) file_get_contents($file->getRealPath());
        $image = @imagecreatefromstring($original);

        if ($image === false) {
            return null;
        }

        try {
            if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
                $orientation = @exif_read_data($file->getRealPath())['Orientation'] ?? 1;
                $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;

                if ($angle !== 0 && ($rotated = imagerotate($image, $angle, 0)) !== false) {
                    $image = $rotated;
                }
            }

            [$width, $height] = [imagesx($image), imagesy($image)];
            $scale = min(1, self::MAX_IMAGE_DIMENSION / max($width, $height));

            if ($scale < 1) {
                $resized = imagescale($image, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
                $image = $resized !== false ? $resized : $image;
            }

            imagealphablending($image, false);
            imagesavealpha($image, true);

            ob_start();
            match ($mime) {
                'image/jpeg' => imagejpeg($image, null, self::IMAGE_QUALITY),
                'image/webp' => imagewebp($image, null, self::IMAGE_QUALITY),
                default => imagepng($image, null, 9),
            };
            $output = (string) ob_get_clean();

            return $output !== '' && strlen($output) < strlen($original) ? $output : null;
        } catch (Throwable) {
            return null;
        } finally {
            unset($image);
        }
    }

    public function delete(Attachment $attachment): void
    {
        Storage::disk('local')->delete($attachment->disk_path);
        $attachment->delete();
    }
}
