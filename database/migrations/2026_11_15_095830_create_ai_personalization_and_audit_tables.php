<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // 1. Website Audits (Cached website intelligence with SSRF checks & confidence score)
        Schema::create('website_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('contacts')->onDelete('cascade');
            $table->string('url', 1000);
            $table->float('load_time_seconds')->nullable();
            $table->string('load_speed_grade', 20)->default('moderate'); // fast, moderate, slow
            $table->boolean('missing_meta_desc')->default(false);
            $table->boolean('missing_h1')->default(false);
            $table->boolean('mobile_viewport')->default(true);
            $table->boolean('has_ssl')->default(true);
            $table->string('cms', 60)->nullable(); // WordPress, Shopify, Wix, Squarespace, Webflow, Custom
            $table->unsignedTinyInteger('confidence_score')->default(80); // 0-100
            $table->string('title_tag', 500)->nullable();
            $table->text('audit_summary')->nullable();
            $table->json('raw_checks')->nullable();
            $table->timestamp('audited_at')->useCurrent();
            $table->timestamps();

            $table->index(['contact_id', 'audited_at']);
        });

        // 2. Competitor Analyses (Scored competitor benchmarks by rating, reviews, rank & relevance)
        Schema::create('competitor_analyses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('contacts')->onDelete('cascade');
            $table->string('keyword', 255);
            $table->string('location', 255);
            $table->string('competitor_name', 255);
            $table->float('rating')->nullable();
            $table->unsignedInteger('review_count')->nullable();
            $table->string('rank', 50)->nullable(); // e.g. '#1 on Google Maps'
            $table->string('maps_url', 1000)->nullable();
            $table->string('website_url', 1000)->nullable();
            $table->float('relevance_score')->default(0);
            $table->string('confidence_flag', 20)->default('high'); // high, medium, low
            $table->timestamps();

            $table->index(['contact_id', 'keyword']);
        });

        // 3. Campaign AI Configuration columns
        Schema::table('campaigns', function (Blueprint $table) {
            $table->boolean('is_ai_personalized')->default(false)->after('auto_reply_rule');
            $table->text('ai_master_prompt')->nullable()->after('is_ai_personalized');
            $table->string('ai_service_pitch', 255)->nullable()->after('ai_master_prompt');
            $table->string('ai_tone', 50)->default('consultative_friendly')->after('ai_service_pitch');
        });

        // 4. Personalization Drafts (Structured, validated, human-in-the-loop reviewable drafts)
        Schema::create('personalization_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('campaigns')->onDelete('cascade');
            $table->foreignId('campaign_recipient_id')->constrained('campaign_recipients')->onDelete('cascade');
            $table->foreignId('contact_id')->constrained('contacts')->onDelete('cascade');
            $table->unsignedInteger('step_number')->default(1);
            $table->string('subject', 255);
            $table->text('body');
            $table->text('opening_hook')->nullable();
            $table->text('opportunity_angle')->nullable();
            $table->text('cta')->nullable();
            $table->string('referenced_competitor', 255)->nullable();
            $table->string('referenced_audit_issue', 255)->nullable();
            $table->string('review_status', 30)->default('pending_review'); // pending_review, needs_review, approved, rejected
            $table->boolean('validation_passed')->default(true);
            $table->text('validation_notes')->nullable();
            $table->string('ai_model', 60)->default('gemini-2.5-flash');
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['campaign_id', 'review_status']);
            $table->index(['campaign_recipient_id', 'step_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('personalization_drafts');
        Schema::table('campaigns', function (Blueprint $table) {
            $table->dropColumn(['is_ai_personalized', 'ai_master_prompt', 'ai_service_pitch', 'ai_tone']);
        });
        Schema::dropIfExists('competitor_analyses');
        Schema::dropIfExists('website_audits');
    }
};
