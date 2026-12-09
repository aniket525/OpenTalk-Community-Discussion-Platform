<?php

namespace App\Services;

use App\Enums\ReportStatus;
use App\Models\Comment;
use App\Models\Post;
use App\Models\Report;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class ReportService
{
    /**
     * @return array{model: Thread|Post|Comment, category_id: int, thread: Thread}
     */
    public function resolveTarget(string $type, int $id): array
    {
        $model = match ($type) {
            'thread' => Thread::query()->with('category')->findOrFail($id),
            'post' => Post::query()->with('thread.category')->findOrFail($id),
            'comment' => Comment::query()->with('post.thread.category')->findOrFail($id),
            default => throw new InvalidArgumentException('Unsupported reportable type.'),
        };

        $thread = match (true) {
            $model instanceof Thread => $model,
            $model instanceof Post => $model->thread,
            $model instanceof Comment => $model->post?->thread,
        };

        if (! $thread) {
            abort(404);
        }

        return [
            'model' => $model,
            'category_id' => $thread->category_id,
            'thread' => $thread,
        ];
    }

    public function submitReport(User $reporter, Thread|Post|Comment $target, int $categoryId, string $reason, ?string $details = null): Report
    {
        $alreadyOpen = Report::query()
            ->where('reporter_id', $reporter->id)
            ->where('reportable_type', $target->getMorphClass())
            ->where('reportable_id', $target->getKey())
            ->where('status', ReportStatus::Open)
            ->exists();

        if ($alreadyOpen) {
            throw ValidationException::withMessages([
                'reason' => 'You already have a pending report for this content.',
            ]);
        }

        $report = new Report([
            'reporter_id' => $reporter->id,
            'category_id' => $categoryId,
            'reportable_type' => $target->getMorphClass(),
            'reportable_id' => $target->getKey(),
            'reason' => trim($reason),
            'details' => $details !== null && trim($details) !== '' ? trim($details) : null,
        ]);
        $report->status = ReportStatus::Open;
        $report->save();

        return $report;
    }
}
