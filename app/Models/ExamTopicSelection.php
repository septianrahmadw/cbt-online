<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ExamTopicSelection extends Model
{
    use HasFactory;

    protected $fillable = [
        'exam_id',
        'module_topic_id',
        'question_count',
        'easy_count',
        'medium_count',
        'hard_count',
        'sort_order',
    ];

    protected $casts = [
        'question_count' => 'integer',
        'easy_count' => 'integer',
        'medium_count' => 'integer',
        'hard_count' => 'integer',
        'sort_order' => 'integer',
    ];

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(ModuleTopic::class, 'module_topic_id');
    }
}
