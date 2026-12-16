<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_chat_members', function (Blueprint $table): void {
            $table->unsignedInteger('visitor_messages_read')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('crm_chat_members', function (Blueprint $table): void {
            $table->dropColumn('visitor_messages_read');
        });
    }
};
