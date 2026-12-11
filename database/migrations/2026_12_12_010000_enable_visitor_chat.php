<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('crm_chat_rooms', function (Blueprint $table): void {
            $table->unsignedBigInteger('created_by')->nullable()->change();
            $table->text('guest_phone')->nullable();
            $table->index(['kind', 'status', 'assigned_user_id', 'created_at'], 'crm_chat_queue');
        });
        Schema::table('crm_chat_messages', function (Blueprint $table): void {
            $table->unsignedBigInteger('sender_user_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        $visitors = DB::table('crm_chat_rooms')->whereNotNull('guest_phone')->select('id');
        DB::table('crm_chat_messages')->whereIn('room_id', clone $visitors)->update(['parent_id' => null]);
        DB::table('crm_chat_rooms')->whereIn('id', $visitors->pluck('id'))->delete();

        Schema::table('crm_chat_messages', function (Blueprint $table): void {
            $table->unsignedBigInteger('sender_user_id')->change();
        });
        Schema::table('crm_chat_rooms', function (Blueprint $table): void {
            $table->unsignedBigInteger('created_by')->change();
            $table->dropIndex('crm_chat_queue');
            $table->dropColumn('guest_phone');
        });
    }
};
