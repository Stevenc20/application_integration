<?php

namespace Database\Seeders;

use App\Models\SubAssyItem;
use App\Models\SubAssyMachine;
use Illuminate\Database\Seeder;

class SubAssyMachineSeeder extends Seeder
{
    public function run(): void
    {
        $jsonPath = database_path('seeders/data/sub_assy_machines.json');

        if (!file_exists($jsonPath)) {
            $this->command?->warn("File data default tidak ditemukan di: {$jsonPath}");
            return;
        }

        $rows = json_decode(file_get_contents($jsonPath), true);
        if (!is_array($rows)) {
            $this->command?->warn('Format JSON sub_assy_machines.json tidak valid.');
            return;
        }

        $itemIdMap = SubAssyItem::whereNotNull('legacy_id')
            ->pluck('id', 'legacy_id')
            ->toArray();

        $machineCount = 0;
        $capCount = 0;

        foreach ($rows as $row) {
            $machine = SubAssyMachine::updateOrCreate(
                ['legacy_id' => $row['legacy_id']],
                [
                    'nama_mesin' => $row['nama_mesin'],
                    'line_number' => $row['line_number'],
                    'line_raw' => $row['line_raw'],
                ]
            );
            $machineCount++;

            $itemIds = [];
            foreach ($row['item_legacy_ids'] ?? [] as $legacyItemId) {
                if (isset($itemIdMap[$legacyItemId])) {
                    $itemIds[] = $itemIdMap[$legacyItemId];
                }
            }

            if (!empty($itemIds)) {
                $machine->items()->syncWithoutDetaching($itemIds);
                $capCount += count($itemIds);
            }
        }

        $this->command?->info("Berhasil seed {$machineCount} mesin & {$capCount} relasi kapabilitas SubAssyMachine.");
    }
}
