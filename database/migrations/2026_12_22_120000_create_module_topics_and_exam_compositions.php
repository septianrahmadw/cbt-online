<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('module_topics', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('module_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['module_id', 'code']);
            $table->index(['module_id', 'is_active']);
        });

        Schema::table('questions', function (Blueprint $table): void {
            $table->foreignId('module_topic_id')
                ->nullable()
                ->after('module_id')
                ->constrained('module_topics')
                ->nullOnDelete();
            $table->index('module_topic_id');
        });

        Schema::create('exam_topic_selections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            $table->foreignId('module_topic_id')->constrained('module_topics')->cascadeOnDelete();
            $table->unsignedSmallInteger('question_count')->default(0);
            $table->unsignedSmallInteger('easy_count')->default(0);
            $table->unsignedSmallInteger('medium_count')->default(0);
            $table->unsignedSmallInteger('hard_count')->default(0);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['exam_id', 'module_topic_id']);
        });

        // Backfill: create a default topic per existing module and attach existing questions.
        $now = now();
        $modules = DB::table('modules')->orderBy('id')->get();

        foreach ($modules as $module) {
            $topicId = DB::table('module_topics')->insertGetId([
                'module_id' => $module->id,
                'name' => 'Umum',
                'code' => 'umum',
                'description' => 'Topik default (hasil migrasi otomatis).',
                'sort_order' => 0,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('questions')
                ->where('module_id', $module->id)
                ->update(['module_topic_id' => $topicId]);
        }

        // Questions without module: attach to a generic module/topic so they remain manageable.
        $orphanExists = DB::table('questions')->whereNull('module_topic_id')->exists();
        if ($orphanExists) {
            $genericModuleId = DB::table('modules')->where('code', 'umum')->value('id');
            if (! $genericModuleId) {
                $genericModuleId = DB::table('modules')->insertGetId([
                    'name' => 'Umum',
                    'code' => 'umum',
                    'color' => 'slate',
                    'sort_order' => 0,
                    'is_active' => true,
                    'description' => 'Modul default untuk soal umum.',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $genericTopicId = DB::table('module_topics')
                ->where('module_id', $genericModuleId)
                ->where('code', 'umum')
                ->value('id');

            if (! $genericTopicId) {
                $genericTopicId = DB::table('module_topics')->insertGetId([
                    'module_id' => $genericModuleId,
                    'name' => 'Umum',
                    'code' => 'umum',
                    'description' => 'Topik default (hasil migrasi otomatis).',
                    'sort_order' => 0,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('questions')
                ->whereNull('module_topic_id')
                ->update([
                    'module_id' => $genericModuleId,
                    'module_topic_id' => $genericTopicId,
                ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_topic_selections');

        Schema::table('questions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('module_topic_id');
        });

        Schema::dropIfExists('module_topics');
    }
};
