<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('santri_violations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_permission_id')->constrained('santri_permissions')->onDelete('cascade');
            $table->foreignId('santri_id')->constrained('santris')->onDelete('cascade');
            $table->foreignId('permission_extension_id')->nullable()->constrained('permission_extensions')->nullOnDelete();

            // Menggunakan Laravel Enum [lambat_kembali, lambat_perpanjang, lambat_verifikasi]
            // lambat_kembali: izin pulang (sakit/tidak) melewati batas akhir perizinan
            // lambat_perpanjang: pengajuan/proses perpanjangan melewati batas sebelumnya
            // lambat_verifikasi: izin tidak pulang melewati batas/verifikasi penyelesaian izin
            $table->string('violation_type');
            $table->boolean('is_exemption')->nullable(); // TRUE jika alasan diterima untuk dispensasi
            $table->string('exemption_excuse')->nullable(); // Alasan dispensasi

            // Selisih hari (>= 0):
            // - lambat_kembali: actual_finished_date - batas akhir efektif (last_new_permission_date terbaru atau last_date)
            // - lambat_perpanjang: tanggal pengajuan/proses perpanjangan - last_previous_permission_date
            // - lambat_verifikasi: actual_finished_date/verifikasi - batas akhir efektif
            $table->unsignedInteger('day_count')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->dateTime('verified_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['santri_id', 'violation_type']);
            $table->index(['is_verified', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('santri_violations', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::dropIfExists('santri_violations');
    }
};
