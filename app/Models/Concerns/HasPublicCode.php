<?php

namespace App\Models\Concerns;

use App\Support\PublicCode;

/**
 * The primary key is the ID people see and use in links: PNT-00000001 for patients, DCTR-00000001 for doctors.
 * It is given once when the row is created and can never be edited. `code` in API answers is the same ID.
 */
trait HasPublicCode
{
    public function initializeHasPublicCode()
    {
        $this->incrementing = false;
        $this->keyType = 'string';
        $this->append('code');
    }

    public function getCodeAttribute(): ?string
    {
        return $this->attributes['id'] ?? null;
    }

    protected static function bootHasPublicCode()
    {
        static::creating(function ($model) {
            // always ours: an ID sent by a form is ignored
            $model->attributes['id'] = PublicCode::next($model->getTable());
        });
        static::updating(function ($model) {
            unset($model->attributes['code']);
            if ($model->isDirty('id')) $model->attributes['id'] = $model->getOriginal('id');
        });
    }
}
