<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_activities', function (Blueprint $table): void {
            $table->foreignUuid('email_message_id')->nullable()->constrained('crm_messages')->nullOnDelete();
            $table->unique(['email_message_id', 'actor_user_id']);
        });
    }

    public function down(): void
    {
        Schema::table('crm_activities', function (Blueprint $table): void {
            $table->dropUnique(['email_message_id', 'actor_user_id']);
            $table->dropConstrainedForeignId('email_message_id');
        });
    }
};
