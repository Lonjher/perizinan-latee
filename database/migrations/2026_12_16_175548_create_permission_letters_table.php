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
        Schema::create('permission_letters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_permission_id')
                ->constrained('santri_permissions')
                ->cascadeOnDelete();
            $table->foreignId('formal_institution_id')
                ->constrained('formal_institutions')
                ->cascadeOnUpdate();

            $table->date('effective_date'); // Tanggal berlaku surat izin ke lembaga formal
            $table->string('verification_token', 64)->unique(); // Token unik untuk URL verifikasi QR code
            $table->boolean('status')->default(true); // TRUE: surat valid/aktif diverifikasi; FALSE: tidak berlaku/dicabut

            $table->unsignedInteger('print_count')->default(0); // Jumlah berapa kali surat dicetak
            $table->timestamp('last_printed_at')->nullable(); // Waktu cetak terakhir
            $table->timestamps();
            $table->softDeletes();

            $table->index(
                ['santri_permission_id', 'formal_institution_id'],
                'perm_letters_perm_inst_idx'
            );
            $table->index(
                ['status', 'effective_date'],
                'perm_letters_status_eff_date_idx'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('permission_letters', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::dropIfExists('permission_letters');
    }
};
