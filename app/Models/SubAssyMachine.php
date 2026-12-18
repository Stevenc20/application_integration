<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class SubAssyMachine extends Model
{
    protected $table = 'sub_assy_machines';

    protected $fillable = [
        'legacy_id',
        'nama_mesin',
        'line_number',
        'line_raw',
    ];

    protected $casts = [
        'legacy_id' => 'integer',
        'line_number' => 'integer',
    ];

    public function items(): BelongsToMany
    {
        return $this->belongsToMany(
            SubAssyItem::class,
            'sub_assy_machine_capabilities',
            'sub_assy_machine_id',
            'sub_assy_item_id'
        )->withTimestamps();
    }
}
