<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'sqlite') {
            // Rebuild questions table to make exam_id nullable and relax unique constraint.
            Schema::disableForeignKeyConstraints();

            DB::statement('CREATE TABLE questions_new (
                id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                exam_id INTEGER NULL,
                module_id INTEGER NULL,
                module_topic_id INTEGER NULL,
                question_number INTEGER NOT NULL,
                passage TEXT NULL,
                type VARCHAR NOT NULL DEFAULT \'single\',
                difficulty VARCHAR NULL,
                question_text TEXT NOT NULL,
                image_url VARCHAR NULL,
                explanation TEXT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                review_status VARCHAR NOT NULL DEFAULT \'draft\',
                review_note TEXT NULL,
                reviewed_by INTEGER NULL,
                reviewed_at DATETIME NULL,
                created_by INTEGER NULL,
                score_weight NUMERIC NOT NULL DEFAULT 1,
                current_version INTEGER NOT NULL DEFAULT 1,
                created_at DATETIME NULL,
                updated_at DATETIME NULL,
                FOREIGN KEY(exam_id) REFERENCES exams(id) ON DELETE SET NULL,
                FOREIGN KEY(module_id) REFERENCES modules(id) ON DELETE SET NULL,
                FOREIGN KEY(module_topic_id) REFERENCES module_topics(id) ON DELETE SET NULL,
                FOREIGN KEY(reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
                FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
            )');

            DB::statement('INSERT INTO questions_new (
                id, exam_id, module_id, module_topic_id, question_number, passage, type, difficulty,
                question_text, image_url, explanation, is_active, review_status, review_note, reviewed_by,
                reviewed_at, created_by, score_weight, current_version, created_at, updated_at
            ) SELECT
                id, exam_id, module_id, module_topic_id, question_number, passage, type, difficulty,
                question_text, image_url, explanation, is_active,
                COALESCE(review_status, \'draft\'), review_note, reviewed_by, reviewed_at, created_by,
                score_weight, COALESCE(current_version, 1), created_at, updated_at
            FROM questions');

            Schema::drop('questions');
            Schema::rename('questions_new', 'questions');

            Schema::table('questions', function (Blueprint $table): void {
                $table->index('exam_id');
                $table->index('module_id');
                $table->index('module_topic_id');
                $table->index(['module_topic_id', 'question_number']);
            });

            Schema::enableForeignKeyConstraints();

            return;
        }

        Schema::table('questions', function (Blueprint $table): void {
            $table->dropUnique(['exam_id', 'question_number']);
        });

        Schema::table('questions', function (Blueprint $table): void {
            $table->dropForeign(['exam_id']);
        });

        Schema::table('questions', function (Blueprint $table): void {
            $table->unsignedBigInteger('exam_id')->nullable()->change();
        });

        Schema::table('questions', function (Blueprint $table): void {
            $table->foreign('exam_id')->references('id')->on('exams')->nullOnDelete();
            $table->index(['module_topic_id', 'question_number']);
        });
    }

    public function down(): void
    {
        // Non-reversible safely.
    }
};
