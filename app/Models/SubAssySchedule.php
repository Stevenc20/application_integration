<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubAssySchedule extends Model
{
    protected $table = 'sub_assy_schedules';

    protected $fillable = [
        'tanggal',
        'shift',
        'line_raw',
        'line_number',
        'sub_assy_item_id',
        'sub_assy_operation_id',
        'sub_assy_machine_id',
        'sub_assy_employee_id',
        'quantity',
        'cycle_time',
        'duration_seconds',
        'start_time',
        'end_time',
        'source_type',
        'status',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'shift' => 'integer',
        'line_number' => 'integer',
        'quantity' => 'integer',
        'cycle_time' => 'float',
        'duration_seconds' => 'integer',
        'start_time' => 'datetime',
        'end_time' => 'datetime',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(SubAssyItem::class, 'sub_assy_item_id');
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(SubAssyOperation::class, 'sub_assy_operation_id');
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(SubAssyMachine::class, 'sub_assy_machine_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(SubAssyEmployee::class, 'sub_assy_employee_id');
    }
}
