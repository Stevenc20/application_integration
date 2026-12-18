<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sub_assy_schedules')) {
            Schema::create('sub_assy_schedules', function (Blueprint $table) {
                $table->id();
                $table->date('tanggal')->index();
                $table->unsignedTinyInteger('shift')->index(); // 1 or 2
                $table->string('line_raw', 50)->index();
                $table->unsignedTinyInteger('line_number')->nullable()->index();
                $table->foreignId('sub_assy_item_id')->constrained('sub_assy_items')->cascadeOnDelete();
                $table->foreignId('sub_assy_operation_id')->constrained('sub_assy_operations')->cascadeOnDelete();
                $table->foreignId('sub_assy_machine_id')->nullable()->constrained('sub_assy_machines')->nullOnDelete();
                $table->foreignId('sub_assy_employee_id')->nullable()->constrained('sub_assy_employees')->nullOnDelete();
                $table->integer('quantity')->default(0);
                $table->float('cycle_time')->default(0);
                $table->integer('duration_seconds')->default(0);
                $table->dateTime('start_time')->index();
                $table->dateTime('end_time')->index();
                $table->string('source_type', 30)->default('ppc'); // ppc, match, wip
                $table->string('status', 30)->default('planned');
                $table->timestamps();

                $table->index(['tanggal', 'shift', 'line_raw'], 'sa_sched_date_shift_line_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sub_assy_schedules');
    }
};
