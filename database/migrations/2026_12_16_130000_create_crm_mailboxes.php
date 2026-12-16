<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('crm_mailboxes', function (Blueprint $table): void {
            $table->id();
            $table->string('address')->unique();
            $table->string('label', 100);
            $table->string('account_id', 40)->nullable()->unique();
            $table->string('folder_id', 40)->nullable();
            $table->text('refresh_token')->nullable();
            $table->boolean('enabled')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->string('sync_error')->nullable();
            $table->timestamps();
        });

        DB::table('crm_mailboxes')->insert([
            ['address' => 'bookings@achusystems.com', 'label' => 'Bookings', 'created_at' => now(), 'updated_at' => now()],
            ['address' => 'support@avenuemontaigne.com', 'label' => 'Support', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_mailboxes');
    }
};
