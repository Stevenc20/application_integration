<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubAssyItem extends Model
{
    protected $table = 'sub_assy_items';

    protected $fillable = [
        'legacy_id',
        'nama_item',
        'line_number',
        'line_raw',
        'production_order',
        'tipe_urutan',
        'palette',
        'is_wip',
    ];

    protected $casts = [
        'legacy_id' => 'integer',
        'line_number' => 'integer',
        'production_order' => 'integer',
        'palette' => 'integer',
        'is_wip' => 'boolean',
    ];
}
