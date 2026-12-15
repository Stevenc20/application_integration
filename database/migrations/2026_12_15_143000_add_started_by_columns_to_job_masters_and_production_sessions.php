<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_sessions', function (Blueprint $table) {
            if (!Schema::hasColumn('production_sessions', 'started_by_user_id')) {
                $table->unsignedBigInteger('started_by_user_id')->nullable()->after('status');
                $table->foreign('started_by_user_id')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
            }
            if (!Schema::hasColumn('production_sessions', 'started_by_name')) {
                $table->string('started_by_name')->nullable()->after('started_by_user_id');
            }
            if (!Schema::hasColumn('production_sessions', 'started_by_role')) {
                $table->string('started_by_role', 64)->nullable()->after('started_by_name');
            }
        });

        Schema::table('job_masters', function (Blueprint $table) {
            if (!Schema::hasColumn('job_masters', 'started_by_user_id')) {
                $table->unsignedBigInteger('started_by_user_id')->nullable()->after('started_at');
                $table->foreign('started_by_user_id')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
            }
            if (!Schema::hasColumn('job_masters', 'started_by_name')) {
                $table->string('started_by_name')->nullable()->after('started_by_user_id');
            }
            if (!Schema::hasColumn('job_masters', 'started_by_role')) {
                $table->string('started_by_role', 64)->nullable()->after('started_by_name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('production_sessions', function (Blueprint $table) {
            if (Schema::hasColumn('production_sessions', 'started_by_user_id')) {
                $table->dropForeign(['started_by_user_id']);
                $table->dropColumn('started_by_user_id');
            }
            if (Schema::hasColumn('production_sessions', 'started_by_name')) {
                $table->dropColumn('started_by_name');
            }
            if (Schema::hasColumn('production_sessions', 'started_by_role')) {
                $table->dropColumn('started_by_role');
            }
        });

        Schema::table('job_masters', function (Blueprint $table) {
            if (Schema::hasColumn('job_masters', 'started_by_user_id')) {
                $table->dropForeign(['started_by_user_id']);
                $table->dropColumn('started_by_user_id');
            }
            if (Schema::hasColumn('job_masters', 'started_by_name')) {
                $table->dropColumn('started_by_name');
            }
            if (Schema::hasColumn('job_masters', 'started_by_role')) {
                $table->dropColumn('started_by_role');
            }
        });
    }
};
