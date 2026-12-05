<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('travel_offers', fn (Blueprint $table) => $table->longText('provider_payload')->nullable());
    }

    public function down(): void
    {
        Schema::table('travel_offers', fn (Blueprint $table) => $table->dropColumn('provider_payload'));
    }
};
