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
        Schema::create('permission_anamnesias', function (Blueprint $table) {
            $table->id();
            $table->foreignId('santri_permission_id')
                ->constrained('santri_permissions')
                ->onDelete('cascade');
            $table->foreignId('anamnesia_id')
                ->constrained('anamnesias')
                ->onDelete('cascade');
            $table->text('notes')->nullable(); // Catatan tambahan khusus untuk anamnesa ini pada perizinan tsb
            $table->timestamps();

            $table->unique(['santri_permission_id', 'anamnesia_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('permission_anamnesias');
    }
};
