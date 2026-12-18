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
        Schema::create('santri_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_id')->constrained('santris')->onDelete('cascade');
            $table->boolean('is_sick')->nullable();
            $table->boolean('is_home')->nullable();
            $table->foreignId('service_type_id')->nullable()->constrained('service_types')->nullOnDelete();
            $table->foreignId('santri_permission_type_id')->nullable()->constrained('santri_permission_types')->nullOnDelete();
            $table->string('note_necessity')->nullable(); // Berisi catatan tambahan dari DOK untuk KAMTIB dan BK atau keperluan dari KAMTIB jika santri izin
            $table->date('start_date');
            $table->date('last_date')->nullable(); // Batas akhir awal saat perizinan dibuat
            $table->date('effective_end_date')->nullable(); // Batas akhir aktif saat ini (awal = last_date, di-update ke last_new_permission_date tiap ada perpanjangan)
            $table->date('tp_to_p_date')->nullable(); // Menangani santri yang TP lalu P dalam waktu perizinan berlaku (update data, bukan record baru)
            $table->string('applicant_name')->nullable(); // Nama orang tua atau wali yang mengajukan perizinan anaknya
            $table->string('applicant_family_status')->nullable();
            $table->string('applicant_phone_number')->nullable();
            $table->boolean('is_due')->default(false); // TRUE: jika melewati batas tanggal aktif (effective_end_date) dan belum ada perpanjangan/penyelesaian
            $table->string('regulation_status'); // dijadwalkan, menunggu_verifikasi_kamtib, aktif, ditolak, kadaluarsa => Laravel Enum
            $table->boolean('permission_status')->default(false); // TRUE: perizinan selesai; FALSE: perizinan masih berjalan / memiliki regulasi aktif
            $table->string('rejection_excuse')->nullable(); // Alasan Penolakan Perizinan
            $table->date('actual_finished_date')->nullable(); // Tanggal selesainya perizinan (kembali ke pondok / sehat / acara selesai)
            $table->timestamps();
            $table->softDeletes();

            $table->index(['is_due', 'permission_status']);
            $table->index(['is_due', 'effective_end_date']);
            $table->index(['regulation_status', 'effective_end_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('santri_permissions', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::dropIfExists('santri_permissions');
    }
};
