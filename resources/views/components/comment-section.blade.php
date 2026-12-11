@props([
    'post',
    'label' => 'Comments',
])

@php
    $commentsCollection = $post->relationLoaded('comments')
        ? $post->comments
        : $post->comments()
            ->where('is_hidden', false)
            ->whereHas('author', fn ($q) => $q->where('is_active', true))
            ->with('author.profile')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

    $groupedReplies = $commentsCollection->groupBy(fn ($comment) => $comment->parent_id ?? 0);
    $rootComments = $groupedReplies->get(0, collect());
    $totalDiscussionComments = app(\App\Services\SocialPostService::class)->countReachableCommentNodes($commentsCollection);
@endphp

<div class="adda-comments" aria-label="{{ $label }}">
    <div class="adda-discussion-replies-bar" data-discussion-replies-bar="{{ $post->id }}" @if ($totalDiscussionComments === 0) hidden @endif>
        <button
            type="button"
            class="adda-show-replies-btn"
            data-discussion-replies-toggle="{{ $post->id }}"
            data-replies-count="{{ $totalDiscussionComments }}"
            aria-expanded="false"
            aria-controls="post-comments-{{ $post->id }}"
        >
            Show replies ({{ $totalDiscussionComments }})
        </button>
    </div>

    <div class="adda-comment-list" id="post-comments-{{ $post->id }}" hidden>
        @foreach ($rootComments as $comment)
            <x-comment-node
                :comment="$comment"
                :post="$post"
                :grouped-replies="$groupedReplies"
                :depth="0"
            />
        @endforeach
    </div>

    @auth
        @can('comment', $post)
            <div class="adda-post-composer-box" id="post-reply-panel-{{ $post->id }}">
                <div class="adda-post-replying-bar" data-post-reply-banner hidden>
                    <span>
                        Replying to <strong data-reply-target>{{ '@'.($post->author?->username ?? 'user') }}</strong>
                    </span>
                    <button
                        type="button"
                        class="adda-comment-action-btn"
                        data-post-reply-cancel="{{ $post->id }}"
                    >
                        Cancel
                    </button>
                </div>

                <form
                    method="POST"
                    action="{{ route('comments.store', $post) }}"
                    class="adda-inline-form adda-comment-root-form"
                    data-comment-ajax-form
                    data-target-container="post-comments-{{ $post->id }}"
                >
                    @csrf
                    <input type="hidden" name="depth" value="0">
                    <label class="skip-link" for="comment-body-{{ $post->id }}">Add a comment</label>
                    <input
                        id="comment-body-{{ $post->id }}"
                        name="body"
                        type="text"
                        class="adda-input"
                        placeholder="Add a brief comment..."
                        required
                        minlength="2"
                        maxlength="2000"
                    >
                    <button type="submit" class="adda-btn adda-btn--primary adda-btn--sm" data-loading-text="Posting...">Comment</button>
                    <p class="adda-field-error" data-comment-error hidden role="alert" style="width: 100%; margin: 0;"></p>
                </form>
            </div>
        @endcan
    @endauth
</div>
