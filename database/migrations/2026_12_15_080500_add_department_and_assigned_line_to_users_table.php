<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'email')) {
                $table->string('email')->nullable()->after('name');
            }
            if (! Schema::hasColumn('users', 'department')) {
                $table->string('department', 100)->nullable()->after('role');
            }
            if (! Schema::hasColumn('users', 'assigned_line')) {
                $table->string('assigned_line', 100)->nullable()->after('department');
            }
        });

        if (Schema::hasTable('karyawans')) {
            Schema::table('karyawans', function (Blueprint $table) {
                if (! Schema::hasColumn('karyawans', 'department')) {
                    $table->string('department', 100)->nullable()->after('jabatan');
                }
                if (! Schema::hasColumn('karyawans', 'assigned_line')) {
                    $table->string('assigned_line', 100)->nullable()->after('department');
                }
            });
        }

        // Backfill otomatis untuk data user yang sudah terdaftar agar menyesuaikan struktur baru
        $roleToDept = [
            'dies_shop'     => 'Dies Shop',
            'plant_service' => 'Plant Service',
            'irm'           => 'IRM',
            'logistik'      => 'Logistic',
            'ppc'           => 'PPC',
            'quality'       => 'QC',
            'production'    => 'Produksi Stamping',
            'produksi'      => 'Produksi Stamping',
        ];

        foreach ($roleToDept as $role => $dept) {
            DB::table('users')
                ->whereRaw('LOWER(role) = ?', [$role])
                ->whereNull('department')
                ->update(['department' => $dept]);
        }

        $roleToLine = [
            'leader a' => 'PRESS A',
            'leader b' => 'PRESS B',
            'leader c' => 'PRESS C',
            'leader d' => 'PRESS D',
        ];

        foreach ($roleToLine as $role => $line) {
            DB::table('users')
                ->whereRaw('LOWER(role) = ?', [$role])
                ->whereNull('assigned_line')
                ->update([
                    'assigned_line' => $line,
                    'department'    => DB::raw("COALESCE(department, 'Produksi Stamping')"),
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'assigned_line')) {
                $table->dropColumn('assigned_line');
            }
            if (Schema::hasColumn('users', 'department')) {
                $table->dropColumn('department');
            }
        });

        if (Schema::hasTable('karyawans')) {
            Schema::table('karyawans', function (Blueprint $table) {
                if (Schema::hasColumn('karyawans', 'assigned_line')) {
                    $table->dropColumn('assigned_line');
                }
                if (Schema::hasColumn('karyawans', 'department')) {
                    $table->dropColumn('department');
                }
            });
        }
    }
};
