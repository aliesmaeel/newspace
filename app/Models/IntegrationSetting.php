<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationSetting extends Model
{
    protected $fillable = [
        'zoho_account_hosted',
        'zoho_accounts_base',
        'zoho_mail_api_base',
        'zoho_client_id',
        'zoho_client_secret',
        'zoho_redirect_uri',
        'zoho_scope',
        'zoho_mail_account_id',
        'stripe_publishable_key',
        'stripe_secret_key',
        'stripe_webhook_secret',
        'zoom_meeting_url',
        'logo_path',
        'founder_photo_path',
        'google_client_id',
        'google_client_secret',
        'google_calendar_id',
        'google_account_email',
        'google_access_token',
        'google_refresh_token',
        'google_token_expires_at',
    ];

    protected $hidden = [
        'google_client_secret',
        'google_access_token',
        'google_refresh_token',
    ];

    protected $casts = [
        'zoho_client_secret' => 'encrypted',
        'stripe_secret_key' => 'encrypted',
        'stripe_webhook_secret' => 'encrypted',
        'google_client_secret' => 'encrypted',
        'google_access_token' => 'encrypted',
        'google_refresh_token' => 'encrypted',
        'google_token_expires_at' => 'datetime',
    ];

    public static function defaultsFromEnv(): array
    {
        return [
            'zoho_account_hosted' => (string) env('ZOHO_ACCOUNT_HOSTED', 'zoho.eu'),
            'zoho_accounts_base' => (string) env('ZOHO_ACCOUNTS_BASE', 'https://accounts.zoho.eu'),
            'zoho_mail_api_base' => (string) env('ZOHO_MAIL_API_BASE', 'https://mail.zoho.eu'),
            'zoho_client_id' => (string) env('ZOHO_CLIENT_ID'),
            'zoho_client_secret' => (string) env('ZOHO_CLIENT_SECRET'),
            'zoho_redirect_uri' => (string) env('ZOHO_REDIRECT_URI'),
            'zoho_scope' => (string) env('ZOHO_SCOPE', 'ZohoMail.messages.CREATE,offline_access'),
            'zoho_mail_account_id' => (string) env('ZOHO_MAIL_ACCOUNT_ID'),
            'stripe_publishable_key' => (string) env('STRIPE_PUBLISHABLE_KEY'),
            'stripe_secret_key' => (string) env('STRIPE_SECRET_KEY'),
            'stripe_webhook_secret' => (string) env('STRIPE_WEBHOOK_SECRET'),
            'zoom_meeting_url' => (string) env('ZOOM_MEETING_URL', ''),
            'google_client_id' => (string) env('GOOGLE_CLIENT_ID'),
            'google_client_secret' => (string) env('GOOGLE_CLIENT_SECRET'),
            'google_calendar_id' => (string) env('GOOGLE_CALENDAR_ID', 'primary'),
        ];
    }
}
