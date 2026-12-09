<div class="adda-vote-box">
    @if ($canVote)
        <button
            type="button"
            wire:click="vote(1)"
            wire:loading.attr="disabled"
            class="adda-vote-btn {{ $userVote === 1 ? 'adda-vote-btn--active' : '' }}"
            aria-label="Upvote post"
            aria-pressed="{{ $userVote === 1 ? 'true' : 'false' }}"
        >
            +1
        </button>
    @endif

    <span class="adda-vote-score" aria-label="Post score">{{ $score }}</span>

    @if ($canVote)
        <button
            type="button"
            wire:click="vote(-1)"
            wire:loading.attr="disabled"
            class="adda-vote-btn {{ $userVote === -1 ? 'adda-vote-btn--active' : '' }}"
            aria-label="Downvote post"
            aria-pressed="{{ $userVote === -1 ? 'true' : 'false' }}"
        >
            -1
        </button>
    @endif

    <span class="adda-loading" wire:loading wire:target="vote">
        <span class="adda-loading-dot" aria-hidden="true"></span>
    </span>

    @if ($errorMessage)
        <span class="adda-field-error" role="alert">{{ $errorMessage }}</span>
    @endif
</div>
