<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'pharma_marketing';

    public function up(): void
    {
        Schema::connection('pharma_marketing')->table('pm_product_updates', function (Blueprint $table) {
            // Which SMS template to use: 'promotion' | 'advertisement'
            // 'promotion'     → Template 1 (with discount)
            // 'advertisement' → Template 2 (no discount)
            $table->string('sms_template_type', 50)->default('advertisement')->after('update_type');

            // Template 1 (promotion): "ukinunua dawa ya kutibu maji ya kunywa"
            // Template 2 (advertisement): "dawa ya kutibu maji ya kunywa"
            $table->string('promotion_text', 500)->nullable()->after('sms_template_type');

            // Contact phone shown in the SMS body (e.g. 0768931029)
            $table->string('contact_phone', 20)->nullable()->after('promotion_text');

            // App download link — defaults to config value if null
            $table->string('app_link', 500)->nullable()->after('contact_phone');
        });
    }

    public function down(): void
    {
        Schema::connection('pharma_marketing')->table('pm_product_updates', function (Blueprint $table) {
            $table->dropColumn(['sms_template_type', 'promotion_text', 'contact_phone', 'app_link']);
        });
    }
};