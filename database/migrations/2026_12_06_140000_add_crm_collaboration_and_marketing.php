<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Permission::firstOrCreate(['name' => 'marketing.manage'], ['label' => 'Manage CRM marketing']);
        Schema::create('crm_chat_rooms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 160);
            $table->string('kind', 20)->index();
            $table->boolean('is_private')->default(false);
            $table->foreignId('created_by')->constrained('users');
            $table->foreignId('customer_user_id')->nullable()->constrained('users');
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->default('open')->index();
            $table->timestamps();
        });
        Schema::create('crm_chat_members', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('room_id')->constrained('crm_chat_rooms')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('last_read_at')->nullable();
            $table->unique(['room_id', 'user_id']);
        });
        Schema::create('crm_chat_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('room_id')->constrained('crm_chat_rooms')->cascadeOnDelete();
            $table->foreignId('sender_user_id')->constrained('users');
            $table->foreignUuid('parent_id')->nullable()->constrained('crm_chat_messages');
            $table->text('body')->nullable();
            $table->string('client_id', 64)->nullable();
            $table->timestamps();
            $table->unique(['room_id', 'sender_user_id', 'client_id']);
            $table->index(['room_id', 'created_at']);
        });
        Schema::create('crm_chat_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('message_id')->constrained('crm_chat_messages')->cascadeOnDelete();
            $table->string('path');
            $table->string('name');
            $table->string('mime', 120);
            $table->unsignedBigInteger('size');
            $table->timestamps();
        });
        Schema::create('crm_campaigns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 160);
            $table->string('channel', 20)->index();
            $table->string('subject')->nullable();
            $table->text('body')->nullable();
            $table->string('status', 30)->default('draft')->index();
            $table->string('provider_id')->nullable()->unique();
            $table->json('audience')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('crm_ticket_records', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('bookings');
            $table->string('product_type', 20)->index();
            $table->string('reference', 100);
            $table->string('traveller_name', 191)->nullable();
            $table->string('status', 30)->default('recorded');
            $table->text('internal_notes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['booking_id', 'reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_ticket_records');
        Schema::dropIfExists('crm_campaigns');
        Schema::dropIfExists('crm_chat_files');
        Schema::dropIfExists('crm_chat_messages');
        Schema::dropIfExists('crm_chat_members');
        Schema::dropIfExists('crm_chat_rooms');
    }
};
