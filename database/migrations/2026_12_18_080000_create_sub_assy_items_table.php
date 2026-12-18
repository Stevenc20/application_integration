<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sub_assy_items')) {
            Schema::create('sub_assy_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('legacy_id')->nullable()->unique();
                $table->string('nama_item', 100)->index();
                $table->unsignedTinyInteger('line_number')->nullable()->index();
                $table->string('line_raw', 50)->nullable();
                $table->integer('production_order')->default(999)->index();
                $table->enum('tipe_urutan', ['sequential', 'independent'])->default('sequential');
                $table->integer('palette')->default(0);
                $table->boolean('is_wip')->default(false)->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sub_assy_items');
    }
};
