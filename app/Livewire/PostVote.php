<?php

namespace App\Livewire;

use App\Models\Post;
use App\Services\VoteService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Component;

class PostVote extends Component
{
    public int $postId;

    public int $score = 0;

    public ?int $userVote = null;

    public bool $canVote = false;

    public ?string $errorMessage = null;

    public function mount(Post $post, ?int $initialUserVote = null): void
    {
        $this->postId = $post->id;
        $this->score = (int) $post->score;
        $this->userVote = $initialUserVote;

        $user = auth()->user();
        $this->canVote = $user !== null && Gate::forUser($user)->allows('vote', $post);
    }

    public function vote(int $value, VoteService $voteService): void
    {
        $this->errorMessage = null;

        if (! in_array($value, [-1, 1], true)) {
            $this->errorMessage = 'Invalid vote value.';

            return;
        }

        $user = auth()->user();
        if (! $user) {
            $this->errorMessage = 'Please log in to vote.';

            return;
        }

        $post = Post::query()->with('thread.category')->find($this->postId);
        if (! $post || Gate::forUser($user)->denies('vote', $post)) {
            $this->canVote = false;
            $this->errorMessage = 'You cannot vote on this post.';

            return;
        }

        $rateKey = 'voting:'.$user->id;
        if (RateLimiter::tooManyAttempts($rateKey, 30)) {
            $this->errorMessage = 'Too many votes in a short time. Please wait a moment.';

            return;
        }
        RateLimiter::hit($rateKey, 60);

        $result = $voteService->toggleVote($user, $post, $value);
        $this->score = $result['score'];
        $this->userVote = $result['user_vote'];
    }

    public function render(): View
    {
        return view('livewire.post-vote');
    }
}
