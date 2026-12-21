<?php

namespace Database\Seeders;

use App\Models\SubAssyEmployee;
use App\Models\SubAssyItem;
use App\Models\SubAssyShiftSetting;
use Illuminate\Database\Seeder;

class SubAssyManPowerSeeder extends Seeder
{
    public function run(): void
    {
        $empPath = database_path('seeders/data/sub_assy_employees.json');
        $shiftPath = database_path('seeders/data/sub_assy_shift_settings.json');

        $itemMap = SubAssyItem::whereNotNull('legacy_id')->pluck('id', 'legacy_id')->toArray();

        $empCount = 0;
        $skillCount = 0;
        $seededLegacyIds = [];
        if (file_exists($empPath)) {
            $rows = json_decode(file_get_contents($empPath), true) ?? [];
            foreach ($rows as $row) {
                if (isset($row['legacy_id']) && $row['legacy_id'] !== null) {
                    $seededLegacyIds[] = (int) $row['legacy_id'];
                }
                $emp = SubAssyEmployee::updateOrCreate(
                    ['legacy_id' => $row['legacy_id']],
                    [
                        'nrp' => $row['nrp'],
                        'nama_pegawai' => $row['nama_pegawai'],
                        'grup' => $row['grup'] ?? 'Belum diatur',
                    ]
                );
                $empCount++;

                $itemIds = [];
                foreach ($row['item_legacy_ids'] ?? [] as $lid) {
                    if (isset($itemMap[$lid])) {
                        $itemIds[] = $itemMap[$lid];
                    }
                }
                if (!empty($itemIds)) {
                    $emp->skills()->syncWithoutDetaching($itemIds);
                    $skillCount += count($itemIds);
                }
            }

            if (!empty($seededLegacyIds)) {
                SubAssyEmployee::whereNotNull('legacy_id')
                    ->whereNotIn('legacy_id', $seededLegacyIds)
                    ->delete();
            }
        }

        $shiftCount = 0;
        if (file_exists($shiftPath) && SubAssyShiftSetting::count() === 0) {
            $shifts = json_decode(file_get_contents($shiftPath), true) ?? [];
            foreach ($shifts as $s) {
                SubAssyShiftSetting::create($s);
                $shiftCount++;
            }
        }

        $this->command?->info("Berhasil seed {$empCount} pegawai, {$skillCount} keahlian, & {$shiftCount} pengaturan shift.");
    }
}
