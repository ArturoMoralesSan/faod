<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Currículum (PDF) que cada persona carga desde Mi cuenta.
        Schema::table('people', function (Blueprint $table) {
            $table->string('cv_path')->nullable()->after('photo_path');
            $table->string('cv_name')->nullable()->after('cv_path');
            $table->dateTime('cv_uploaded_at')->nullable()->after('cv_name');
        });
    }

    public function down(): void
    {
        Schema::table('people', function (Blueprint $table) {
            $table->dropColumn(['cv_path', 'cv_name', 'cv_uploaded_at']);
        });
    }
};
