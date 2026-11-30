<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Fecha en que se recibió el pago (la planilla y la renta van sobre lo efectivamente recibido); null = por cobrar. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documents', fn (Blueprint $t) => $t->date('pagado_el')->nullable()->after('total_moneda'));
        // Lo ya emitido se daba por cobrado en su fecha: se conserva; lo que no se haya pagado se marca después
        DB::table('documents')->whereIn('tipo', ['01', '92'])->update(['pagado_el' => DB::raw('fecha')]);
    }

    public function down(): void
    {
        Schema::table('documents', fn (Blueprint $t) => $t->dropColumn('pagado_el'));
    }
};
