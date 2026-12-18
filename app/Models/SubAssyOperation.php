<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubAssyOperation extends Model
{
    protected $table = 'sub_assy_operations';

    protected $fillable = [
        'legacy_id',
        'tipe_operasi',
        'nama_operasi',
        'sub_assy_item_id',
        'sub_assy_machine_id',
        'single_part',
        'legacy_parent_id',
        'urutan_op',
        'line_number',
        'line_raw',
        'cycle_time',
        'spot',
        'nut',
        'stud',
        'las_co',
        'tipe_las_co',
        'add_proses',
        'ct_item',
        'tpm_jig',
        'ct_move',
        'jct',
        'prep',
        'dres',
        'proses_dresser',
        'tip',
        'proses_tip',
        'idle',
        'is_dua_jalur',
        'pairing_wip',
        'pairing_continuous',
        'pairing_sync',
        'pairing_match',
        'tipe_penggabungan_master',
    ];

    protected $casts = [
        'legacy_id' => 'integer',
        'urutan_op' => 'integer',
        'line_number' => 'integer',
        'cycle_time' => 'float',
        'add_proses' => 'float',
        'prep' => 'float',
        'dres' => 'float',
        'idle' => 'float',
        'is_dua_jalur' => 'boolean',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(SubAssyItem::class, 'sub_assy_item_id');
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(SubAssyMachine::class, 'sub_assy_machine_id');
    }
}
