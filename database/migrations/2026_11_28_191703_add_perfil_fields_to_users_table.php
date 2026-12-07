<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $agregarFotoPerfil = ! Schema::hasColumn('users', 'foto_perfil');
        Schema::table('users', function (Blueprint $table) use ($agregarFotoPerfil) {
            if ($agregarFotoPerfil) {
                $table->string('foto_perfil')->nullable();
            }
            $table->string('cloudinary_public_id')->nullable();
            $table->text('descripcion')->nullable();
            $table->string('telefono', 20)->nullable();
            $table->string('ubicacion')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'cloudinary_public_id',
                'descripcion',
                'telefono',
                'ubicacion',
            ]);
        });
    }
};