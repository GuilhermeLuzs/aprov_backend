<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('badges', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('scope', 10);
            $table->string('group', 20);
            $table->string('tier', 10);
            $table->string('name', 60);
            $table->string('description', 160);
            $table->string('criteria', 20);
            $table->unsignedInteger('threshold');
            $table->unsignedInteger('xp_reward')->default(0);
            $table->unsignedInteger('points_reward')->default(0);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('customer_badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('badge_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->nullable()->constrained()->cascadeOnDelete();
            $table->boolean('is_featured')->default(false);
            $table->timestamp('earned_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['customer_id', 'revoked_at']);
        });

        Schema::create('agreement_rewards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->foreignId('voter_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedSmallInteger('points');
            $table->timestamps();
            $table->unique(['review_id', 'voter_id']);
        });

        Schema::table('point_transactions', function (Blueprint $table) {
            $table->foreignId('customer_badge_id')->nullable()->after('accessory_id')->constrained()->nullOnDelete();
        });

        Schema::table('customer_coin_balances', function (Blueprint $table) {
            $table->unsignedInteger('debt')->default(0)->after('balance');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedInteger('points_debt')->default(0)->after('points_balance');
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->timestamp('reversed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('reviews', function (Blueprint $table) {
            $table->dropColumn('reversed_at');
        });
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('points_debt');
        });
        Schema::table('customer_coin_balances', function (Blueprint $table) {
            $table->dropColumn('debt');
        });
        Schema::table('point_transactions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_badge_id');
        });
        Schema::dropIfExists('agreement_rewards');
        Schema::dropIfExists('customer_badges');
        Schema::dropIfExists('badges');
    }
};
