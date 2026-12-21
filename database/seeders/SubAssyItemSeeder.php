<?php

namespace Database\Seeders;

use App\Models\SubAssyItem;
use Illuminate\Database\Seeder;

class SubAssyItemSeeder extends Seeder
{
    public function run(): void
    {
        $jsonPath = database_path('seeders/data/sub_assy_items.json');

        if (!file_exists($jsonPath)) {
            $this->command?->warn("File data default tidak ditemukan di: {$jsonPath}");
            return;
        }

        $rows = json_decode(file_get_contents($jsonPath), true);
        if (!is_array($rows)) {
            $this->command?->warn('Format JSON sub_assy_items.json tidak valid.');
            return;
        }

        $count = 0;
        $seededLegacyIds = [];
        foreach ($rows as $row) {
            if (isset($row['legacy_id']) && $row['legacy_id'] !== null) {
                $seededLegacyIds[] = (int) $row['legacy_id'];
            }
            SubAssyItem::updateOrCreate(
                ['legacy_id' => $row['legacy_id']],
                [
                    'nama_item' => $row['nama_item'],
                    'line_number' => $row['line_number'],
                    'line_raw' => $row['line_raw'],
                    'production_order' => $row['production_order'] ?? 999,
                    'tipe_urutan' => $row['tipe_urutan'] ?? 'sequential',
                    'palette' => $row['palette'] ?? 0,
                    'is_wip' => (bool) ($row['is_wip'] ?? false),
                ]
            );
            $count++;
        }

        // Hapus item bawaan (legacy_id != null) yang sudah tidak ada di JSON, tanpa menyentuh item tambahan manual UI (legacy_id == null)
        if (!empty($seededLegacyIds)) {
            SubAssyItem::whereNotNull('legacy_id')
                ->whereNotIn('legacy_id', $seededLegacyIds)
                ->delete();
        }

        $this->command?->info("Berhasil seed {$count} data default SubAssyItem.");
    }
}
