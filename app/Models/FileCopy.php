<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An extra copy of a result file on another storage (see the file_copies migration). */
class FileCopy extends Model
{
    const LABELS = ['gdrive' => 'Google Drive'];

    protected $guarded = ['id'];
    protected $casts = ['size' => 'integer'];

    public function link(): ?string
    {
        return $this->storage === 'gdrive' ? 'https://drive.google.com/file/d/' . $this->file_id . '/view' : null;
    }

    public function view(): array
    {
        return ['id' => $this->id, 'storage' => $this->storage, 'label' => self::LABELS[$this->storage] ?? $this->storage, 'link' => $this->link()];
    }
}
