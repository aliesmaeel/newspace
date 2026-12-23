<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('integration_settings', function (Blueprint $table): void {
            $table->string('google_client_id')->nullable();
            $table->text('google_client_secret')->nullable();
            $table->string('google_calendar_id')->nullable();
            $table->string('google_account_email')->nullable();
            $table->text('google_access_token')->nullable();
            $table->text('google_refresh_token')->nullable();
            $table->timestamp('google_token_expires_at')->nullable();
        });

        Schema::table('appointments', function (Blueprint $table): void {
            $table->string('google_calendar_event_id')->nullable()->after('google_meet_link');
        });
    }

    public function down(): void
    {
        Schema::table('integration_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'google_client_id',
                'google_client_secret',
                'google_calendar_id',
                'google_account_email',
                'google_access_token',
                'google_refresh_token',
                'google_token_expires_at',
            ]);
        });

        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropColumn('google_calendar_event_id');
        });
    }
};
