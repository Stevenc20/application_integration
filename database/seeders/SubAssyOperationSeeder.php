<?php

namespace Database\Seeders;

use App\Models\SubAssyItem;
use App\Models\SubAssyMachine;
use App\Models\SubAssyOperation;
use Illuminate\Database\Seeder;

class SubAssyOperationSeeder extends Seeder
{
    public function run(): void
    {
        $jsonPath = database_path('seeders/data/sub_assy_operations.json');

        if (!file_exists($jsonPath)) {
            $this->command?->warn("File data default tidak ditemukan di: {$jsonPath}");
            return;
        }

        $rows = json_decode(file_get_contents($jsonPath), true);
        if (!is_array($rows)) {
            $this->command?->warn('Format JSON sub_assy_operations.json tidak valid.');
            return;
        }

        $itemMap = SubAssyItem::whereNotNull('legacy_id')->pluck('id', 'legacy_id')->toArray();
        $machineMap = SubAssyMachine::whereNotNull('legacy_id')->pluck('id', 'legacy_id')->toArray();

        $count = 0;
        foreach ($rows as $row) {
            SubAssyOperation::updateOrCreate(
                ['legacy_id' => $row['legacy_id']],
                [
                    'tipe_operasi' => $row['tipe_operasi'] ?? 'manual',
                    'nama_operasi' => $row['nama_operasi'],
                    'sub_assy_item_id' => $row['item_legacy_id'] !== null ? ($itemMap[$row['item_legacy_id']] ?? null) : null,
                    'sub_assy_machine_id' => $row['machine_legacy_id'] !== null ? ($machineMap[$row['machine_legacy_id']] ?? null) : null,
                    'single_part' => $row['single_part'],
                    'legacy_parent_id' => $row['legacy_parent_id'],
                    'urutan_op' => $row['urutan_op'] ?? 10,
                    'line_raw' => $row['line_raw'],
                    'line_number' => $row['line_number'],
                    'cycle_time' => $row['cycle_time'] ?? 0,
                    'spot' => $row['spot'] ?? 0,
                    'nut' => $row['nut'],
                    'stud' => $row['stud'] ?? 0,
                    'las_co' => $row['las_co'] ?? 0,
                    'tipe_las_co' => $row['tipe_las_co'],
                    'add_proses' => $row['add_proses'] ?? 0,
                    'ct_item' => $row['ct_item'],
                    'tpm_jig' => $row['tpm_jig'],
                    'ct_move' => $row['ct_move'],
                    'jct' => $row['jct'],
                    'prep' => $row['prep'] ?? 0,
                    'dres' => $row['dres'] ?? 0,
                    'proses_dresser' => $row['proses_dresser'],
                    'tip' => $row['tip'] ?? 0,
                    'proses_tip' => $row['proses_tip'],
                    'idle' => $row['idle'] ?? 0,
                    'is_dua_jalur' => (bool) ($row['is_dua_jalur'] ?? false),
                    'pairing_wip' => $row['pairing_wip'],
                    'pairing_continuous' => $row['pairing_continuous'],
                    'pairing_sync' => $row['pairing_sync'],
                    'pairing_match' => $row['pairing_match'],
                    'tipe_penggabungan_master' => $row['tipe_penggabungan_master'] ?? 'standard',
                ]
            );
            $count++;
        }

        $this->command?->info("Berhasil seed {$count} data default SubAssyOperation.");
    }
}
