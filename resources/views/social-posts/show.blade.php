<x-layouts.app :title="'Post by @'.$post->author->username">
    <nav class="adda-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('home') }}">Home</a>
        <span aria-hidden="true">/</span>
        <span>Post</span>
    </nav>

    <div class="adda-timeline">
        <x-social-post-card
            :post="$post"
            :liked-ids="$likedIds"
            :reposted-ids="$repostedIds"
            :bookmarked-ids="$bookmarkedIds"
        />
    </div>

    @auth
        @can('comment', $post)
            <section class="adda-section" aria-label="Reply to post">
                <form method="POST" action="{{ route('social.posts.reply', $post) }}" class="adda-form">
                    @csrf
                    <div class="adda-field">
                        <label class="adda-label" for="reply-body">Write a reply</label>
                        <textarea id="reply-body" name="body" rows="3" maxlength="500" required class="adda-textarea" placeholder="Add your reply...">{{ old('body') }}</textarea>
                        @error('body')
                            <p class="adda-field-error">{{ $message }}</p>
                        @enderror
                    </div>
                    <button type="submit" class="adda-btn adda-btn--primary" data-loading-text="Replying...">Reply</button>
                </form>
            </section>
        @endcan
    @endauth

    <section class="adda-section" aria-labelledby="post-replies-heading">
        <h2 id="post-replies-heading" class="adda-section-title">Replies</h2>

        @if ($replies->isEmpty())
            <x-empty-state title="No replies yet" body="Be the first to reply to this post." />
        @else
            <div class="adda-timeline">
                @foreach ($replies as $reply)
                    <x-social-post-card
                        :post="$reply"
                        :liked-ids="$likedIds"
                        :reposted-ids="$repostedIds"
                        :bookmarked-ids="$bookmarkedIds"
                    />
                @endforeach
            </div>

            {{ $replies->links('components.pagination') }}
        @endif
    </section>
</x-layouts.app>
