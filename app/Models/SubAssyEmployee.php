<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class SubAssyEmployee extends Model
{
    protected $table = 'sub_assy_employees';

    protected $fillable = [
        'legacy_id',
        'nrp',
        'nama_pegawai',
        'grup',
    ];

    protected $casts = [
        'legacy_id' => 'integer',
    ];

    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(
            SubAssyItem::class,
            'sub_assy_employee_skills',
            'sub_assy_employee_id',
            'sub_assy_item_id'
        )->withTimestamps();
    }
}
