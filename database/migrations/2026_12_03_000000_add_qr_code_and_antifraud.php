<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->string('qr_token', 40)->nullable()->unique()->after('is_active');
            $table->boolean('requires_qr')->default(false)->after('qr_token');
        });

        DB::table('items')->whereNull('qr_token')->orderBy('id')->pluck('id')->each(
            fn (int $id) => DB::table('items')->where('id', $id)->update(['qr_token' => Str::random(32)])
        );

        Schema::table('reviews', function (Blueprint $table) {
            $table->timestamp('verified_at')->nullable()->after('media_consent');
            $table->unique(['customer_id', 'item_id']);
        });

        Schema::table('review_rewards', function (Blueprint $table) {
            $table->json('coins_by_topic')->nullable()->after('topics_awarded');
            $table->timestamp('releases_at')->nullable()->after('coins_by_topic');
            $table->timestamp('released_at')->nullable()->after('releases_at');
            $table->timestamp('cancelled_at')->nullable()->after('released_at');
            $table->index(['released_at', 'cancelled_at', 'releases_at']);
        });

        DB::table('review_rewards')->update(['releases_at' => DB::raw('created_at'), 'released_at' => DB::raw('created_at')]);

        Schema::table('customers', function (Blueprint $table) {
            $table->timestamp('review_blocked_until')->nullable();
        });

        Schema::create('customer_strikes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('reportable_type', 20);
            $table->unsignedBigInteger('reportable_id');
            $table->string('reason', 40);
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->unique(['reportable_type', 'reportable_id']);
            $table->index(['customer_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_strikes');

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('review_blocked_until');
        });

        Schema::table('review_rewards', function (Blueprint $table) {
            $table->dropIndex(['released_at', 'cancelled_at', 'releases_at']);
            $table->dropColumn(['coins_by_topic', 'releases_at', 'released_at', 'cancelled_at']);
        });

        Schema::table('reviews', function (Blueprint $table) {
            $table->dropUnique(['customer_id', 'item_id']);
            $table->dropColumn('verified_at');
        });

        Schema::table('items', function (Blueprint $table) {
            $table->dropColumn(['qr_token', 'requires_qr']);
        });
    }
};
