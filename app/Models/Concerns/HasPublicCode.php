<?php

namespace App\Models\Concerns;

use App\Support\PublicCode;

/**
 * The official, permanent ID people see and use in links: PNT-00000001 for patients, DCTR-00000001 for doctors.
 * It is given once when the row is created and can never be edited. The numeric `id` stays as the internal key.
 */
trait HasPublicCode
{
    protected static function bootHasPublicCode()
    {
        static::creating(function ($model) {
            // always ours: a code sent by a form is ignored
            $model->attributes['code'] = PublicCode::next($model->getTable());
        });
        static::updating(function ($model) {
            if ($model->isDirty('code') && $model->getOriginal('code')) {
                $model->attributes['code'] = $model->getOriginal('code');
            }
        });
    }
}
