<?php

namespace Database\Seeders;

use App\Models\SubAssyItem;
use Illuminate\Database\Seeder;

class SubAssyItemSeeder extends Seeder
{
    public function run(): void
    {
        $sqlPath = 'C:\\MAMP\\htdocs\\linebalancing\\db_linebalancing (15).sql';

        if (!file_exists($sqlPath)) {
            $this->command?->warn("File SQL referensi tidak ditemukan di: {$sqlPath}");
            return;
        }

        $sql = file_get_contents($sqlPath);
        if (!preg_match('/INSERT INTO `item`.*?VALUES\s*(.*?);/s', $sql, $match)) {
            $this->command?->warn('Data INSERT INTO `item` tidak ditemukan di file SQL.');
            return;
        }

        $valuesBlock = $match[1];
        preg_match_all(
            "/\((\d+),\s*'((?:[^'\\\\]|\\\\.)*)',\s*(NULL|'[^']*'),\s*(NULL|-?\d+),\s*(NULL|-?\d+),\s*(NULL|'[^']*')\)/",
            $valuesBlock,
            $rows,
            PREG_SET_ORDER
        );

        $count = 0;
        foreach ($rows as $row) {
            $legacyId = (int) $row[1];
            $namaItem = stripslashes(trim($row[2]));
            $lineRaw = $row[3] === 'NULL' ? null : trim($row[3], "'");
            $lineNumber = null;
            if ($lineRaw !== null && preg_match('/(\d+)/', $lineRaw, $lm)) {
                $lineNumber = (int) $lm[1];
            }
            $productionOrder = $row[4] === 'NULL' ? 999 : (int) $row[4];
            $palette = $row[5] === 'NULL' ? 0 : (int) $row[5];
            $tipeUrutan = $row[6] === 'NULL' ? 'sequential' : trim($row[6], "'");
            if (!in_array($tipeUrutan, ['sequential', 'independent'], true)) {
                $tipeUrutan = 'sequential';
            }
            $isWip = str_contains(strtoupper($namaItem), 'WIP');

            SubAssyItem::updateOrCreate(
                ['legacy_id' => $legacyId],
                [
                    'nama_item' => $namaItem,
                    'line_number' => $lineNumber,
                    'line_raw' => $lineRaw,
                    'production_order' => $productionOrder,
                    'tipe_urutan' => $tipeUrutan,
                    'palette' => $palette,
                    'is_wip' => $isWip,
                ]
            );
            $count++;
        }

        $this->command?->info("Berhasil mengimpor {$count} data SubAssyItem dari db_linebalancing.");
    }
}
