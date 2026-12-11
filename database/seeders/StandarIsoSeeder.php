<?php

namespace Database\Seeders;

use App\Models\StandarIso;
use Illuminate\Database\Seeder;

class StandarIsoSeeder extends Seeder
{
    public function run(): void
    {
        $standards = [
            ['code' => 'ISO9001', 'name' => 'ISO 9001:2026'],
            ['code' => 'ISO14001', 'name' => 'ISO 14001:2026'],
            ['code' => 'ISO37001', 'name' => 'ISO 37001:2025'],
            ['code' => 'ISO45001', 'name' => 'ISO 45001:2018'],
        ];

        foreach ($standards as $standard) {
            StandarIso::updateOrCreate(
                ['kode_standar' => $standard['code']],
                ['nama_standar' => $standard['name'], 'is_active' => true],
            );
        }

        $this->command?->table(
            ['Kode', 'Nama', 'Aktif'],
            StandarIso::orderBy('kode_standar')->get(['kode_standar', 'nama_standar', 'is_active'])
                ->map(fn (StandarIso $standard) => [$standard->kode_standar, $standard->nama_standar, $standard->is_active ? 'Ya' : 'Tidak'])
                ->all(),
        );
    }
}
