<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('price_cents')->default(0);
            $table->unsignedTinyInteger('billing_interval_months')->default(12);
            $table->unsignedTinyInteger('coaching_sessions_per_year')->default(4);
            $table->string('stripe_product_id')->nullable();
            $table->string('stripe_price_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // The price is left at 0 on purpose: nobody can subscribe until the owner sets it and syncs to Stripe.
        DB::table('subscription_plans')->insert([
            'name' => 'Subscription',
            'description' => 'Ongoing support for leaders and family business owners.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('pending');
            $table->string('stripe_customer_id')->nullable();
            $table->string('stripe_subscription_id')->nullable()->index();
            $table->string('stripe_checkout_session_id')->nullable();
            // First activation. Kept across re-subscribes so the coaching year cannot be reset.
            $table->timestamp('started_at')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->string('shipping_name')->nullable();
            $table->string('address_line1')->nullable();
            $table->string('address_line2')->nullable();
            $table->string('city')->nullable();
            $table->string('postal_code', 32)->nullable();
            $table->string('country')->nullable();
            $table->string('shipping_phone', 50)->nullable();
            $table->timestamp('journal_sent_at')->nullable();
            $table->timestamps();
        });

        Schema::create('briefings', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->date('briefing_month');
            $table->longText('body')->nullable();
            $table->string('attachment_path')->nullable();
            $table->boolean('is_published')->default(false);
            $table->timestamp('emailed_at')->nullable();
            $table->timestamps();
        });

        Schema::table('events', function (Blueprint $table): void {
            $table->boolean('included_in_subscription')->default(false);
        });

        Schema::table('event_registrations', function (Blueprint $table): void {
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('appointments', function (Blueprint $table): void {
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('subscription_id');
        });

        Schema::table('event_registrations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('subscription_id');
        });

        Schema::table('events', function (Blueprint $table): void {
            $table->dropColumn('included_in_subscription');
        });

        Schema::dropIfExists('briefings');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('subscription_plans');
    }
};
