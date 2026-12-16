<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sub_assy_plans')) {
            Schema::create('sub_assy_plans', function (Blueprint $table) {
                $table->id();
                $table->date('plan_date')->index();
                $table->unsignedInteger('row_no')->default(0);
                $table->string('job_no_delivery', 120)->index();
                $table->string('line_raw', 64)->nullable();
                $table->unsignedTinyInteger('line_number')->nullable()->index();
                $table->integer('shift_1_qty')->default(0);
                $table->integer('shift_2_qty')->default(0);
                $table->integer('total')->default(0);
                $table->integer('qty_plt')->default(0);
                $table->string('customer', 100)->nullable();
                $table->integer('stock')->default(0);
                $table->integer('qty_day')->default(0);
                $table->decimal('strange_stock', 8, 2)->nullable();
                $table->text('keterangan')->nullable();
                $table->unsignedBigInteger('imported_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sub_assy_plans');
    }
};
