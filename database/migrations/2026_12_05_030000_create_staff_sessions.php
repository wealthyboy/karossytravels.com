<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('staff_sessions', function (Blueprint $table) {
            $table->id(); $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('session_hash', 64)->unique();
            $table->timestamp('started_at'); $table->timestamp('last_seen_at')->index();
            $table->timestamp('last_active_at')->nullable(); $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('connected_seconds')->default(0);
        });
    }
    public function down(): void { Schema::dropIfExists('staff_sessions'); }
};
