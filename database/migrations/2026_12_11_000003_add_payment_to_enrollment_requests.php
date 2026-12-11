<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // La inscripción se paga fuera del sistema; Control Escolar registra el
        // folio del ticket o ficha pagada al validar (no se genera ningún cobro).
        Schema::table('enrollment_requests', function (Blueprint $table) {
            $table->string('payment_reference', 60)->nullable()->after('commitment_path');
            $table->date('payment_date')->nullable()->after('payment_reference');
            $table->decimal('payment_amount', 10, 2)->nullable()->after('payment_date');
        });
    }

    public function down(): void
    {
        Schema::table('enrollment_requests', function (Blueprint $table) {
            $table->dropColumn(['payment_reference', 'payment_date', 'payment_amount']);
        });
    }
};
