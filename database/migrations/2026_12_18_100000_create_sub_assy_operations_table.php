<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sub_assy_operations')) {
            Schema::create('sub_assy_operations', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('legacy_id')->nullable()->unique();
                $table->string('tipe_operasi', 50)->default('manual')->index();
                $table->string('nama_operasi', 255)->nullable();
                $table->foreignId('sub_assy_item_id')->nullable()->constrained('sub_assy_items')->nullOnDelete();
                $table->foreignId('sub_assy_machine_id')->nullable()->constrained('sub_assy_machines')->nullOnDelete();
                $table->integer('single_part')->nullable();
                $table->unsignedInteger('legacy_parent_id')->nullable();
                $table->integer('urutan_op')->default(10)->index();
                $table->unsignedTinyInteger('line_number')->nullable()->index();
                $table->string('line_raw', 50)->nullable()->index();
                $table->float('cycle_time')->default(0);
                $table->integer('spot')->default(0);
                $table->integer('nut')->nullable();
                $table->integer('stud')->default(0);
                $table->integer('las_co')->default(0);
                $table->enum('tipe_las_co', ['Manual', 'Robot'])->nullable();
                $table->float('add_proses')->default(0);
                $table->decimal('ct_item', 10, 2)->nullable();
                $table->decimal('tpm_jig', 10, 2)->nullable();
                $table->decimal('ct_move', 10, 2)->nullable();
                $table->decimal('jct', 10, 2)->nullable();
                $table->float('prep')->default(0);
                $table->float('dres')->default(0);
                $table->integer('proses_dresser')->nullable();
                $table->integer('tip')->default(0);
                $table->integer('proses_tip')->nullable();
                $table->float('idle')->default(0);
                $table->boolean('is_dua_jalur')->default(false);
                $table->string('pairing_wip', 50)->nullable()->index();
                $table->string('pairing_continuous', 50)->nullable()->index();
                $table->string('pairing_sync', 50)->nullable()->index();
                $table->string('pairing_match', 50)->nullable()->index();
                $table->enum('tipe_penggabungan_master', ['standard', 'sync', 'wip', 'continuous', 'match'])->default('standard');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sub_assy_operations');
    }
};
