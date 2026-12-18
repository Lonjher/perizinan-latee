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
        Schema::create('permission_extensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_permission_id')->constrained('santri_permissions')->onDelete('cascade');

            // Mengambil value effective_end_date / last_date di santri_permissions atau
            // last_new_permission_date dari permission_extensions sebelumnya jika perpanjangan > 1
            $table->date('last_previous_permission_date');
            $table->date('last_new_permission_date');
            $table->string('applicant_name')->nullable();
            $table->string('reason')->nullable();
            $table->string('submission_method');
            $table->string('attachment')->nullable();
            $table->boolean('is_due')->default(false); // TRUE jika sudah melebihi last_new_permission_date dan belum ada perpanjangan baru
            $table->unsignedInteger('renewal_cycle'); // Urutan perpanjangan (1, 2, 3, ...) untuk satu perizinan
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['santri_permission_id', 'renewal_cycle']);
            $table->index(['is_due', 'last_new_permission_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('permission_extensions', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::dropIfExists('permission_extensions');
    }
};
