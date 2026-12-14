<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            if (!Schema::hasColumn('contacts', 'lead_status')) {
                $table->string('lead_status', 32)->default('new')->index()->after('validation_status');
            }
            if (!Schema::hasColumn('contacts', 'tags')) {
                $table->json('tags')->nullable()->after('custom_variables');
            }
            if (!Schema::hasColumn('contacts', 'notes')) {
                $table->text('notes')->nullable()->after('tags');
            }
        });

        if (!Schema::hasColumn('campaigns', 'auto_enroll_list_id')) {
            Schema::table('campaigns', function (Blueprint $table) {
                $table->foreignId('auto_enroll_list_id')->nullable()->after('status')
                    ->constrained('contact_lists')->nullOnDelete();
            });
        }

        if (!Schema::hasColumn('campaign_steps', 'subject_b_template')) {
            Schema::table('campaign_steps', function (Blueprint $table) {
                $table->string('subject_b_template')->nullable()->after('subject_template');
            });
        }

        if (!Schema::hasColumn('email_sends', 'ab_variant')) {
            Schema::table('email_sends', function (Blueprint $table) {
                $table->string('ab_variant', 1)->nullable()->index();
            });
        }

        if (!Schema::hasTable('email_templates')) {
            Schema::create('email_templates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('name');
                $table->string('category')->default('Cold Outreach');
                $table->string('subject');
                $table->text('body');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('email_templates');

        Schema::table('email_sends', function (Blueprint $table) {
            if (Schema::hasColumn('email_sends', 'ab_variant')) {
                $table->dropColumn('ab_variant');
            }
        });

        Schema::table('campaign_steps', function (Blueprint $table) {
            if (Schema::hasColumn('campaign_steps', 'subject_b_template')) {
                $table->dropColumn('subject_b_template');
            }
        });

        Schema::table('campaigns', function (Blueprint $table) {
            if (Schema::hasColumn('campaigns', 'auto_enroll_list_id')) {
                $table->dropConstrainedForeignId('auto_enroll_list_id');
            }
        });

        Schema::table('contacts', function (Blueprint $table) {
            $cols = array_filter(['lead_status', 'tags', 'notes'], fn($c) => Schema::hasColumn('contacts', $c));
            if ($cols) {
                $table->dropColumn($cols);
            }
        });
    }
};
