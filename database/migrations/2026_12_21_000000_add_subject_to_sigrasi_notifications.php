<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sigrasi_notifications', function (Blueprint $table) {
            $table->string('subject_type', 32)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->index(['subject_type', 'subject_id']);
        });

        // Link legacy notifications only when their original message identifies a unique record.
        DB::table('sigrasi_notifications')->whereIn('title', ['Temuan audit baru', 'Dokumen menunggu verifikasi'])
            ->orderBy('id')->chunkById(200, function ($notifications) {
                foreach ($notifications as $notification) {
                    if (! preg_match('/SPI-\d{8}-[A-Z0-9]+/', $notification->detail, $match)) {
                        continue;
                    }
                    $finding = DB::table('temuan_audit')->where('kode_temuan', $match[0])->first();
                    if (! $finding) {
                        continue;
                    }
                    $type = 'finding';
                    $id = $finding->id;
                    $complete = $finding->status === 'Closed';
                    if ($notification->title === 'Dokumen menunggu verifikasi') {
                        $documents = DB::table('verifikasi_dokumen')->where('temuan_audit_id', $finding->id)->get()
                            ->filter(fn ($document) => $notification->detail === 'Dokumen '.$document->nama_dokumen.' untuk temuan '.$finding->kode_temuan.' menunggu verifikasi.');
                        if ($documents->count() !== 1) {
                            continue;
                        }
                        $document = $documents->first();
                        $type = 'document';
                        $id = $document->id;
                        $complete = $complete || in_array($document->status_verifikasi, ['Approved', 'Diterima', 'Verified', 'Revisi / Ditolak', 'Ditolak', 'Revisi'], true);
                    }
                    $values = ['subject_type' => $type, 'subject_id' => $id];
                    if ($complete && $notification->title === 'Dokumen menunggu verifikasi' && ! $notification->read_at) {
                        $values['read_at'] = now();
                    }
                    DB::table('sigrasi_notifications')->where('id', $notification->id)->update($values);
                }
            });
    }

    public function down(): void
    {
        Schema::table('sigrasi_notifications', function (Blueprint $table) {
            $table->dropIndex(['subject_type', 'subject_id']);
            $table->dropColumn(['subject_type', 'subject_id']);
        });
    }
};
