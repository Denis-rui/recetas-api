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
        Schema::create('registros_pendientes', function (Blueprint $table) {
            $table->id();
            $table->uuid('solicitud_id')->unique();
            $table->string('email')->unique();
            $table->string('name');
            $table->string('password');
            $table->string('codigo_hash');
            $table->unsignedTinyInteger('intentos')->default(0);
            $table->timestamp('reenviar_en');
            $table->timestamp('codigo_expira_en');
            $table->timestamp('solicitud_expira_en')->index();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('registros_pendientes');
    }
};
