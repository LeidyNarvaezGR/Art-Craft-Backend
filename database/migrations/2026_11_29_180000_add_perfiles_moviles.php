<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $agregarFotoPerfil = ! Schema::hasColumn('users', 'foto_perfil');
        Schema::table('users', function (Blueprint $table) use ($agregarFotoPerfil) {
            if ($agregarFotoPerfil) {
                $table->string('foto_perfil')->nullable();
            }
            $table->string('foto_formato', 12)->nullable();
        });
        Schema::create('direcciones_moviles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('users')->cascadeOnDelete();
            $table->string('etiqueta', 60);
            $table->string('telefono', 26);
            $table->string('direccion', 200);
            $table->string('ciudad', 100);
            $table->timestamps();
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }
};
