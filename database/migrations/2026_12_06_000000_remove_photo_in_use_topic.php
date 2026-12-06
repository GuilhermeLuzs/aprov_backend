<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('company_coin_rule_topics')->where('topic', 'photo_in_use')->delete();
    }

    public function down(): void
    {
        $now = now();
        $companyIds = DB::table('company_coin_rule_topics')->where('kind', 'product')->distinct()->pluck('company_id');

        foreach ($companyIds as $companyId) {
            DB::table('company_coin_rule_topics')->insert([
                'company_id' => $companyId,
                'kind' => 'product',
                'topic' => 'photo_in_use',
                'threshold' => null,
                'coins' => 0,
                'points' => 0,
                'xp' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
