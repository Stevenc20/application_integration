<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubAssyPlan extends Model
{
    protected $table = 'sub_assy_plans';

    protected $fillable = [
        'plan_date',
        'row_no',
        'job_no_delivery',
        'line_raw',
        'line_number',
        'shift_1_qty',
        'shift_1_qty_prod',
        'shift_2_qty',
        'shift_2_qty_prod',
        'total',
        'qty_plt',
        'customer',
        'stock',
        'qty_day',
        'strange_stock',
        'keterangan',
        'imported_by',
    ];

    protected $casts = [
        'plan_date' => 'date',
        'row_no' => 'integer',
        'line_number' => 'integer',
        'shift_1_qty' => 'integer',
        'shift_1_qty_prod' => 'integer',
        'shift_2_qty' => 'integer',
        'shift_2_qty_prod' => 'integer',
        'total' => 'integer',
        'qty_plt' => 'integer',
        'stock' => 'integer',
        'qty_day' => 'integer',
        'strange_stock' => 'float',
    ];
}
