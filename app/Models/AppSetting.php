<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Small key/value store for admin-switchable settings (e.g. the active file storage). */
class AppSetting extends Model
{
    protected $table = 'app_settings';
    protected $primaryKey = 'key';
    public $incrementing = false;
    protected $keyType = 'string';
    protected $fillable = ['key', 'value'];

    public static function read($key, $default = null)
    {
        $row = static::find($key);
        return $row && $row->value !== null ? $row->value : $default;
    }

    public static function write($key, $value)
    {
        return static::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
