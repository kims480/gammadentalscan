<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PatientDocument extends Model
{
    use SoftDeletes;

    const TYPES = ['id_card', 'passport', 'photo', 'medical', 'other'];

    protected $fillable = [
        'patient_id', 'type', 'title', 'file_path', 'original_name', 'mime', 'size', 'uploaded_by',
    ];

    protected $hidden = ['file_path'];

    protected $appends = ['url', 'is_image'];

    public function patient()
    {
        return $this->belongsTo(Patient::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by')->withTrashed()->select('id', 'name'); // a deleted account keeps its name on records
    }

    public function getUrlAttribute()
    {
        return url('/api/patient-documents/' . $this->id . '/file');
    }

    public function getIsImageAttribute()
    {
        return strpos((string) $this->mime, 'image/') === 0;
    }
}
