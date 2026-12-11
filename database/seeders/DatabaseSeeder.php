<?php

namespace Database\Seeders;

use App\Models\StandarIso;
use App\Models\UnitKerja;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $seed = json_decode(file_get_contents(__DIR__.'/sigrasi-data.json'), true, flags: JSON_THROW_ON_ERROR);

        $officialUnits = [
            ['code' => 'PPMRTI', 'name' => 'PPMRTI'],
            ['code' => 'SDM', 'name' => 'Sumber Daya Manusia'],
            ['code' => 'KEU', 'name' => 'Keuangan'],
            ['code' => 'HUBPEL', 'name' => 'Hubungan Pelanggan'],
            ['code' => 'PEMASARAN', 'name' => 'Pemasaran'],
            ['code' => 'PENGADAAN', 'name' => 'Pengadaan & Logistik'],
            ['code' => 'SEKPER', 'name' => 'Sekretaris Perusahaan'],
            ['code' => 'DISTRIBUSI', 'name' => 'Distribusi dan Pelayanan Teknik'],
            ['code' => 'PRODUKSI', 'name' => 'Produksi'],
            ['code' => 'PERENCANAAN', 'name' => 'Perencanaan Teknik'],
            ['code' => 'PENGENDALIAN', 'name' => 'Pengendalian Teknik'],
        ];

        $spiAccounts = [
            ['username' => 'adminspi', 'name' => 'Admin SPI', 'email' => 'admin.spi@tirtaasasta.co.id', 'password' => 'SpiAdmin#2026'],
            ['username' => 'ketua_spi', 'name' => 'Ketua Tim SPI', 'email' => 'ketua.spi@tirtaasasta.co.id', 'password' => 'SpiKetua#2026'],
            ['username' => 'auditor_spi', 'name' => 'Anggota Auditor SPI', 'email' => 'auditor.spi@tirtaasasta.co.id', 'password' => 'SpiAudit#2026'],
        ];

        $isoAccounts = [
            ['username' => 'iso_ppmrti', 'name' => 'Tim ISO - PPMRTI', 'email' => 'iso.ppmrti@tirtaasasta.co.id', 'unit' => 'PPMRTI', 'password' => 'IsoPpmrti@2026'],
            ['username' => 'iso_sdm', 'name' => 'Tim ISO - Sumber Daya Manusia', 'email' => 'iso.sdm@tirtaasasta.co.id', 'unit' => 'SDM', 'password' => 'IsoSdm@2026'],
            ['username' => 'iso_keuangan', 'name' => 'Tim ISO - Keuangan', 'email' => 'iso.keuangan@tirtaasasta.co.id', 'unit' => 'KEU', 'password' => 'IsoKeu@2026'],
            ['username' => 'iso_hubpel', 'name' => 'Tim ISO - Hubungan Pelanggan', 'email' => 'iso.hubpel@tirtaasasta.co.id', 'unit' => 'HUBPEL', 'password' => 'IsoHubpel@2026'],
            ['username' => 'iso_pemasaran', 'name' => 'Tim ISO - Pemasaran', 'email' => 'iso.pemasaran@tirtaasasta.co.id', 'unit' => 'PEMASARAN', 'password' => 'IsoPemasaran@2026'],
            ['username' => 'iso_pengadaan', 'name' => 'Tim ISO - Pengadaan & Logistik', 'email' => 'iso.pengadaan@tirtaasasta.co.id', 'unit' => 'PENGADAAN', 'password' => 'IsoPengadaan@2026'],
            ['username' => 'iso_sekper', 'name' => 'Tim ISO - Sekretaris Perusahaan', 'email' => 'iso.sekper@tirtaasasta.co.id', 'unit' => 'SEKPER', 'password' => 'IsoSekper@2026'],
            ['username' => 'iso_distribusi', 'name' => 'Tim ISO - Distribusi dan Pelayanan Teknik', 'email' => 'iso.distribusi@tirtaasasta.co.id', 'unit' => 'DISTRIBUSI', 'password' => 'IsoDistribusi@2026'],
            ['username' => 'iso_produksi', 'name' => 'Tim ISO - Produksi', 'email' => 'iso.produksi@tirtaasasta.co.id', 'unit' => 'PRODUKSI', 'password' => 'IsoProduksi@2026'],
            ['username' => 'iso_perencanaan', 'name' => 'Tim ISO - Perencanaan Teknik', 'email' => 'iso.perencanaan@tirtaasasta.co.id', 'unit' => 'PERENCANAAN', 'password' => 'IsoPerencanaan@2026'],
            ['username' => 'iso_pengendalian', 'name' => 'Tim ISO - Pengendalian Teknik', 'email' => 'iso.pengendalian@tirtaasasta.co.id', 'unit' => 'PENGENDALIAN', 'password' => 'IsoPengendalian@2026'],
        ];

        DB::transaction(function () use ($seed, $officialUnits, $spiAccounts, $isoAccounts) {
            $officialUnitIds = [];
            foreach ($officialUnits as $unit) {
                $record = UnitKerja::updateOrCreate(
                    ['kode_unit' => $unit['code']],
                    ['nama_unit' => $unit['name']],
                );
                $officialUnitIds[$unit['code']] = $record->id;
            }

            foreach ($spiAccounts as $account) {
                User::updateOrCreate(
                    ['username' => $account['username']],
                    [
                        'nama' => $account['name'],
                        'email' => $account['email'],
                        'password' => Hash::make($account['password']),
                        'role' => 'SPI',
                        'unit_kerja_id' => null,
                        'is_active' => true,
                    ],
                );
            }

            foreach ($isoAccounts as $account) {
                User::updateOrCreate(
                    ['username' => $account['username']],
                    [
                        'nama' => $account['name'],
                        'email' => $account['email'],
                        'password' => Hash::make($account['password']),
                        'role' => 'Auditee',
                        'unit_kerja_id' => $officialUnitIds[$account['unit']],
                        'is_active' => true,
                    ],
                );
            }

            $standardCodeAliases = [
                'ISO 9001:2026' => 'ISO9001',
                'ISO 9001:2015' => 'ISO9001',
                'ISO 14001:2026' => 'ISO14001',
                'ISO 14001:2015' => 'ISO14001',
                'ISO 45001:2018' => 'ISO45001',
                'ISO 37001' => 'ISO37001',
            ];
            foreach ($seed['standards'] as $standard) {
                $canonicalCode = $standardCodeAliases[$standard['code']] ?? $standard['code'];
                StandarIso::updateOrCreate(
                    ['kode_standar' => $canonicalCode],
                    ['nama_standar' => $standard['name'], 'is_active' => true],
                );
            }
        });
    }
}
