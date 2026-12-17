<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('plan_estudios')) {
            DB::statement("ALTER TABLE plan_estudios MODIFY COLUMN horas_teoricas DECIMAL(5,1) NULL DEFAULT 3.0");
            DB::statement("ALTER TABLE plan_estudios MODIFY COLUMN horas_practicas DECIMAL(5,1) NULL DEFAULT 1.0");
            DB::statement("ALTER TABLE plan_estudios MODIFY COLUMN horas_independientes DECIMAL(5,1) NULL DEFAULT 8.0");
            DB::statement("ALTER TABLE plan_estudios MODIFY COLUMN horas_totales DECIMAL(5,1) NULL DEFAULT 12.0");
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('plan_estudios')) {
            DB::statement("ALTER TABLE plan_estudios MODIFY COLUMN horas_teoricas INT NULL DEFAULT 3");
            DB::statement("ALTER TABLE plan_estudios MODIFY COLUMN horas_practicas INT NULL DEFAULT 1");
            DB::statement("ALTER TABLE plan_estudios MODIFY COLUMN horas_independientes INT NULL DEFAULT 8");
            DB::statement("ALTER TABLE plan_estudios MODIFY COLUMN horas_totales INT NULL DEFAULT 12");
        }
    }
};
