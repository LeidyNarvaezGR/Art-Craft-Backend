<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('orden_items', function (Blueprint $table): void {
            $table->foreignId('artesano_id')->nullable()->constrained('users')->nullOnDelete();
        });
        Schema::create('cotizaciones_moviles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('usuario_id')->constrained('users')->cascadeOnDelete();
            $table->json('datos');
            $table->timestamp('vence_at');
            $table->foreignId('orden_id')->nullable()->unique()->constrained('ordenes');
        });
        Schema::create('intentos_pago', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('orden_id')->constrained('ordenes');
            $table->uuid('intento');
            $table->string('metodo');
            $table->string('resultado');
            $table->unsignedBigInteger('total');
            $table->timestamp('created_at');
            $table->unique(['orden_id', 'intento']);
        });
    }
};
