<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('site_check_configurations', static function (Blueprint $table) {
            $table->unsignedInteger('consecutive_failures')->default(0)->change();
        });
    }

    public function down(): void
    {
        DB::table('site_check_configurations')
            ->where('consecutive_failures', '>', 32767)
            ->update(['consecutive_failures' => 32767]);

        Schema::table('site_check_configurations', static function (Blueprint $table) {
            $table->unsignedSmallInteger('consecutive_failures')->default(0)->change();
        });
    }
};
