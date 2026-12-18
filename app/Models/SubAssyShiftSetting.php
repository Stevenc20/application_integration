<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubAssyShiftSetting extends Model
{
    protected $table = 'sub_assy_shift_settings';

    protected $fillable = [
        'day_of_week',
        'shift',
        'setting_type',
        'start_time',
        'end_time',
        'keterangan',
    ];

    protected $casts = [
        'day_of_week' => 'integer',
        'shift' => 'integer',
    ];
}
