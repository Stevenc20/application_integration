<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sub_assy_plans')) {
            Schema::table('sub_assy_plans', function (Blueprint $table) {
                if (!Schema::hasColumn('sub_assy_plans', 'shift_1_qty_prod')) {
                    $table->integer('shift_1_qty_prod')->default(0)->after('shift_1_qty');
                }
                if (!Schema::hasColumn('sub_assy_plans', 'shift_2_qty_prod')) {
                    $table->integer('shift_2_qty_prod')->default(0)->after('shift_2_qty');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sub_assy_plans')) {
            Schema::table('sub_assy_plans', function (Blueprint $table) {
                $cols = [];
                if (Schema::hasColumn('sub_assy_plans', 'shift_1_qty_prod')) $cols[] = 'shift_1_qty_prod';
                if (Schema::hasColumn('sub_assy_plans', 'shift_2_qty_prod')) $cols[] = 'shift_2_qty_prod';
                if (!empty($cols)) $table->dropColumn($cols);
            });
        }
    }
};
