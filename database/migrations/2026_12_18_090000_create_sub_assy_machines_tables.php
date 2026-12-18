<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sub_assy_machines')) {
            Schema::create('sub_assy_machines', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('legacy_id')->nullable()->unique();
                $table->string('nama_mesin', 100)->index();
                $table->unsignedTinyInteger('line_number')->nullable()->index();
                $table->string('line_raw', 50)->nullable()->index();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('sub_assy_machine_capabilities')) {
            Schema::create('sub_assy_machine_capabilities', function (Blueprint $table) {
                $table->id();
                $table->foreignId('sub_assy_machine_id')->constrained('sub_assy_machines')->cascadeOnDelete();
                $table->foreignId('sub_assy_item_id')->constrained('sub_assy_items')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['sub_assy_machine_id', 'sub_assy_item_id'], 'sa_machine_item_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sub_assy_machine_capabilities');
        Schema::dropIfExists('sub_assy_machines');
    }
};
