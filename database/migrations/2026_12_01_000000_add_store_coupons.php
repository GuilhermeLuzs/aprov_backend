<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupons', function (Blueprint $table) {
            $table->string('source', 10)->default('codes')->after('company_id');
            $table->string('discount_type', 10)->nullable()->after('description');
            $table->decimal('discount_value', 10, 2)->nullable()->after('discount_type');
        });

        Schema::table('coupon_redemptions', function (Blueprint $table) {
            $table->string('status', 10)->default('delivered')->after('coupon_id');
            $table->string('code', 60)->nullable()->change();
            $table->index(['status', 'created_at']);
        });

        DB::table('company_coins')->update(['webhook_url' => null, 'webhook_secret' => null]);

        Schema::table('company_coins', function (Blueprint $table) {
            $table->text('webhook_secret')->nullable()->change();
            $table->timestamp('webhook_verified_at')->nullable()->after('webhook_secret');
        });
    }

    public function down(): void
    {
        Schema::table('company_coins', function (Blueprint $table) {
            $table->dropColumn('webhook_verified_at');
        });

        Schema::table('coupon_redemptions', function (Blueprint $table) {
            $table->dropIndex(['status', 'created_at']);
            $table->dropColumn('status');
        });

        Schema::table('coupons', function (Blueprint $table) {
            $table->dropColumn(['source', 'discount_type', 'discount_value']);
        });
    }
};
