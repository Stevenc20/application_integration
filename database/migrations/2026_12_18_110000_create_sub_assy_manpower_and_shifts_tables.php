<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sub_assy_employees')) {
            Schema::create('sub_assy_employees', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('legacy_id')->nullable()->unique();
                $table->string('nrp', 50)->nullable()->index();
                $table->string('nama_pegawai', 100)->index();
                $table->enum('grup', ['A', 'B', 'C', 'Belum diatur'])->default('Belum diatur')->index();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('sub_assy_employee_skills')) {
            Schema::create('sub_assy_employee_skills', function (Blueprint $table) {
                $table->id();
                $table->foreignId('sub_assy_employee_id')->constrained('sub_assy_employees')->cascadeOnDelete();
                $table->foreignId('sub_assy_item_id')->constrained('sub_assy_items')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['sub_assy_employee_id', 'sub_assy_item_id'], 'sa_emp_item_unique');
            });
        }

        if (!Schema::hasTable('sub_assy_shift_settings')) {
            Schema::create('sub_assy_shift_settings', function (Blueprint $table) {
                $table->id();
                $table->unsignedTinyInteger('day_of_week')->index(); // 1=Senin .. 7=Minggu
                $table->unsignedTinyInteger('shift')->index(); // 1 or 2
                $table->enum('setting_type', ['start_time', 'break'])->default('break');
                $table->time('start_time')->nullable();
                $table->time('end_time')->nullable();
                $table->string('keterangan', 255)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sub_assy_shift_settings');
        Schema::dropIfExists('sub_assy_employee_skills');
        Schema::dropIfExists('sub_assy_employees');
    }
};
