<?php

namespace App\Services;

use App\Enums\ReportStatus;
use App\Models\Comment;
use App\Models\Group;
use App\Models\Message;
use App\Models\Post;
use App\Models\Report;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class ReportService
{
    /**
     * @return array{model: Model, category_id: int|null, thread: Thread|null, label: string, back_url: string}
     */
    public function resolveTarget(string $type, int $id): array
    {
        $model = match ($type) {
            'thread' => Thread::query()->with('category')->findOrFail($id),
            'post' => Post::query()->with(['thread.category', 'author', 'group'])->findOrFail($id),
            'comment' => Comment::query()->with('post.thread.category')->findOrFail($id),
            'user' => User::query()->findOrFail($id),
            'group' => Group::query()->with('owner')->findOrFail($id),
            'message' => Message::query()->with(['conversation', 'sender'])->findOrFail($id),
            default => throw new InvalidArgumentException('Unsupported reportable type.'),
        };

        $thread = match (true) {
            $model instanceof Thread => $model,
            $model instanceof Post => $model->thread,
            $model instanceof Comment => $model->post?->thread,
            default => null,
        };

        $categoryId = $thread?->category_id;

        if ($model instanceof Comment && ! $thread && ! $model->post) {
            abort(404);
        }

        $label = match (true) {
            $model instanceof Thread => $model->title,
            $model instanceof Post => $thread?->category?->name ?? 'Social Feed Post',
            $model instanceof Comment => $thread?->category?->name ?? 'Comment',
            $model instanceof User => '@'.$model->username,
            $model instanceof Group => $model->name,
            $model instanceof Message => 'Direct message',
            default => 'Content',
        };

        $backUrl = match (true) {
            $thread !== null => route('threads.show', $thread),
            $model instanceof Post => route('social.posts.show', $model),
            $model instanceof User => route('profiles.show', $model),
            $model instanceof Group => route('groups.show', $model),
            $model instanceof Message => route('messages.show', $model->conversation_id),
            default => route('home'),
        };

        return [
            'model' => $model,
            'category_id' => $categoryId,
            'thread' => $thread,
            'label' => $label,
            'back_url' => $backUrl,
        ];
    }

    public function submitReport(User $reporter, Model $target, ?int $categoryId, string $reason, ?string $details = null): Report
    {
        return DB::transaction(function () use ($reporter, $target, $categoryId, $reason, $details): Report {
            $alreadyOpen = Report::query()
                ->where('reporter_id', $reporter->id)
                ->where('reportable_type', $target->getMorphClass())
                ->where('reportable_id', $target->getKey())
                ->where('status', ReportStatus::Open)
                ->lockForUpdate()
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
        });
    }
}
