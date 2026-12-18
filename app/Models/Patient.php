<?php

/**
 * Patients Profile
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Patient extends Model
{
    use SoftDeletes;
    //
    /* The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'address',
        'dob',
        'age',
        'email',
        'gender',
        'id',
        'name_ar',
        'name_en',
        'others',
        'points',
        'refered_by',
        'telephone',
        'whatsapp'
    ];
    /**
     * The attributes that should be hidden for arrays.
     *
     * @var array
     */
    protected $hidden = [
        'created_at',
        'updated_at', 'pivot',
        'interstedToRecvMails',
        'interstedToRecvNot',
        'photo',
        'address',

        'others',
        'refered_by',

    ];
    /**
     * Accessor
     * Age in years: worked out from the date of birth when there is one,
     * otherwise the age that was typed in.
     *
     * @return int|null
     */
    public function getAgeAttribute($value)
    {
        $dob = $this->attributes['dob'] ?? null;
        if ($dob) {
            try {
                return \Carbon\Carbon::parse($dob)->age;
            } catch (\Exception $e) {
                // unparsable date: fall back to the typed age
            }
        }
        return $value === null ? null : (int) $value;
    }

    /**
     * Accessor
     * Get the Patinet Gender
     *
     * @return string
     */
    public function getGenderAttribute($value)
    {
        if ($value == 1) return "Male";
        if ($value == 2) return "Female";
        return 'NA';
    }
    /**
     * Mutator
     * set the Patinet Gender
     *
     * @return string
     */
    public function setGenderAttribute($value)
    {
        if ($value == "Male" || $value == 1)
            $this->attributes['gender'] = 1;
        if ($value == "Female" || $value == 2)
            $this->attributes['gender'] = 2;
    }


    public function user()
    {
        return $this->belongsTo('App\Models\User', 'refered_by');
    }

    public function documents()
    {
        return $this->hasMany('App\Models\PatientDocument', 'patient_id', 'id');
    }

    public function scanrequests()
    {
        return $this->hasMany('App\Models\ScanRequest', 'patient_id', 'id');
    }
}
