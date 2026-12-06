<?php

namespace App\Services;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class ActivityLogger
{
    /**
     * Catat perubahan tanpa pernah menyimpan password.
     *
     * @param  array<string, mixed>  $changes
     */
    public function log(string $event, Model $subject, array $changes = [], ?int $projectId = null): ActivityLog
    {
        unset($changes['password'], $changes['password_confirmation'], $changes['current_password']);

        $projectId ??= $subject->getAttribute('project_id');

        return ActivityLog::query()->create([
            'user_id' => Auth::id(),
            'project_id' => is_numeric($projectId) ? (int) $projectId : null,
            'subject_type' => $subject::class,
            'subject_id' => $subject->getKey(),
            'event' => $event,
            'changes' => $changes,
        ]);
    }
}
