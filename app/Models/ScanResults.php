<?php

/**
 * Dealing with Results photos and storage system,
 * resutls photos/files
 */

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;

use Illuminate\Database\Eloquent\Model;

class ScanResults extends Model
{
    use SoftDeletes;
    //
    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [

        'request_id',  'file_categ', 'folder_id', 'file_id', 'storage', 's3_key', 'size', 'file_name',
        'file_downloadLink', 'file_ext', 'downloadtimes', 'delivered',    'uploaded_by', 'comment',
        'clinic_key', 'push_to_cloud', 'pushed_at', 'push_error', 'push_target'
    ];

    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [];

    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
    protected $casts = [
        //  'email_verified_at' => 'datetime',
        // 'active' => 'boolean',
    ];
    /**
     * The accessors to append to the model's array form.
     *
     * @var array
     */
    protected $appends = ['download_link', 'view_link'];

    protected static function booted()
    {
        // a file deleted for good takes its extra copy records with it (the copies on other storages are not touched)
        static::forceDeleting(function (self $m) {
            try {
                if (\Illuminate\Support\Facades\Schema::hasTable('file_copies')) FileCopy::where('scan_result_id', $m->id)->delete();
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    public function copies()
    {
        return $this->hasMany(FileCopy::class, 'scan_result_id');
    }

    /**
     * Get Download Link
     *
     * @return string
     */
    public function getDownloadLinkAttribute()
    {
        if ($this->clinic_key && \App\Sync\ClinicFiles::isClinic()) {
            // this clinic holds the file itself, whatever the online copy says
            return \App\Services\ScanFileStorage::presignGet('server', (string) $this->clinic_key, (string) $this->file_name, true);
        }
        if ($this->storage === 'clinic') {
            return null; // only at the clinic so far
        }
        if ($this->storage && $this->storage !== 'gdrive') {
            return \App\Services\ScanFileStorage::presignGet($this->storage, (string) $this->s3_key, (string) $this->file_name, true);
        }
        return "https://drive.google.com/uc?id={$this->file_id}&export=download";
    }
    /**
     * Get Download Link
     *
     * @return string
     */
    public function getViewLinkAttribute()
    {
        if ($this->clinic_key && \App\Sync\ClinicFiles::isClinic()) {
            // this clinic holds the file itself, whatever the online copy says
            return \App\Services\ScanFileStorage::presignGet('server', (string) $this->clinic_key, (string) $this->file_name, false);
        }
        if ($this->storage === 'clinic') {
            return null; // only at the clinic so far
        }
        if ($this->storage && $this->storage !== 'gdrive') {
            return \App\Services\ScanFileStorage::presignGet($this->storage, (string) $this->s3_key, (string) $this->file_name, false);
        }
        return "https://drive.google.com/file/d/{$this->file_id}/preview?usp=drivesdk";
    }


    /**
     * Get the scanRequests that owns the ScanResults
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function scan_request()
    {
        return $this->belongsTo(ScanRequests::class, 'request_id', 'id');
    }
    /**
     * Get the users that owns the ScanResults
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function scanCateg()
    {
        return $this->belongsTo(ScanCateg::class, 'file_categ', 'id');
    }
    /**
     * Get the users that owns the ScanResults
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function users()
    {
        return $this->belongsTo(User::class, 'uploaded_by', 'id')->withTrashed(); // a deleted account keeps its name on records
    }
}
