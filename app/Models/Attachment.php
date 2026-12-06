<?php

namespace App\Models;

use App\Enums\AttachmentCategory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['attachable_type', 'attachable_id', 'category', 'label', 'disk_path', 'original_name', 'mime', 'size', 'uploaded_by'])]
class Attachment extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'category' => AttachmentCategory::class,
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * Nama jenis dokumen; untuk "Lainnya" memakai keterangan yang diisi pengunggah.
     */
    public function categoryLabel(): string
    {
        return $this->label !== null && $this->label !== '' ? $this->label : $this->category->label();
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }
}
