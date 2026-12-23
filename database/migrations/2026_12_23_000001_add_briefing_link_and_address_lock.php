<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('briefings', function (Blueprint $table): void {
            $table->string('link_url', 2048)->nullable()->after('briefing_month');
        });

        // Set once the subscriber saves the address; after that only an admin can change it.
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->timestamp('address_confirmed_at')->nullable()->after('shipping_phone');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropColumn('address_confirmed_at');
        });

        Schema::table('briefings', function (Blueprint $table): void {
            $table->dropColumn('link_url');
        });
    }
};
