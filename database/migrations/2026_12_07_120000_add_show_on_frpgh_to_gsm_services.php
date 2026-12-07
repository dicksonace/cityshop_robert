<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('gsm_services', function (Blueprint $table) {
            // Admin chooses which GSM services are offered on frpgh.net (pushed by FrpghCatalogSyncService).
            $table->boolean('show_on_frpgh')->default(false)->after('active');
        });
    }

    public function down(): void
    {
        Schema::table('gsm_services', function (Blueprint $table) {
            $table->dropColumn('show_on_frpgh');
        });
    }
};
