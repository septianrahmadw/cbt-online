<?php

namespace App\Policies;

use App\Models\Question;
use App\Models\User;

class QuestionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isDosen();
    }

    public function view(User $user, Question $question): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isDosen() && $this->isAssignedToExam($user, $question);
    }

    public function create(User $user): bool
    {
        return $user->isAdmin() || $user->isDosen();
    }

    public function update(User $user, Question $question): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return $user->isDosen()
            && (int) $question->created_by === $user->id
            && $question->review_status?->isEditableByDosen()
            && $this->canManageQuestionContext($user, $question);
    }

    public function delete(User $user, Question $question): bool
    {
        return $this->update($user, $question);
    }

    public function submitForReview(User $user, Question $question): bool
    {
        return $this->update($user, $question);
    }

    public function review(User $user, Question $question): bool
    {
        return $user->isAdmin();
    }

    private function canManageQuestionContext(User $user, Question $question): bool
    {
        if ($question->exam_id) {
            return $question->exam()
                ->whereHas('assignedUsers', fn ($query) => $query->where('users.id', $user->id))
                ->exists();
        }

        // Bank soal berbasis topik/modul: dosen pemilik soal boleh kelola.
        return $question->module_topic_id !== null || $question->module_id !== null || (int) $question->created_by === $user->id;
    }
}
