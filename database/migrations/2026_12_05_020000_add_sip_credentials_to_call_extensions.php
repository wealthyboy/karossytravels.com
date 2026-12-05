<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('call_center_extensions', fn (Blueprint $table) => $table->text('sip_password')->nullable());
    }
    public function down(): void
    {
        Schema::table('call_center_extensions', fn (Blueprint $table) => $table->dropColumn('sip_password'));
    }
};
