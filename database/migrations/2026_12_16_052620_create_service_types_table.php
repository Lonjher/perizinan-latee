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
        Schema::create('service_types', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique(); // Rawat Inap, Rawat Jalan, Rawat Rumah, Pasien Rujuk, dst.
            $table->string('slug')->unique();
            $table->string('description')->nullable(); // Keterangan lokasi/mekanisme layanan
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('service_types', function (Blueprint $table) {
            $table->dropSoftDeletes();
        });
        Schema::dropIfExists('service_types');
    }
};
