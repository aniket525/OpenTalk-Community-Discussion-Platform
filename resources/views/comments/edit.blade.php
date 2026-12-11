<x-layouts.app title="Edit comment">
    <nav class="adda-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('home') }}">Discussions</a>
        <span aria-hidden="true">/</span>
        <a href="{{ route('threads.show', $comment->post->thread) }}">{{ \Illuminate\Support\Str::limit($comment->post->thread->title, 40) }}</a>
        <span aria-hidden="true">/</span>
        <span>Edit comment</span>
    </nav>

    <div class="adda-form-shell">
        <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }}</p>
        <h1 class="adda-headline">Edit comment</h1>

        @if ($errors->any())
            <x-alert type="error">{{ $errors->first() }}</x-alert>
        @endif

        <form method="POST" action="{{ route('comments.update', $comment) }}" class="adda-form">
            @csrf
            @method('PUT')

            <div class="adda-field">
                <label class="adda-label" for="body">Comment</label>
                <textarea id="body" name="body" rows="3" class="adda-textarea" required maxlength="2000">{{ old('body', $comment->body) }}</textarea>
                @error('body')
                    <p class="adda-field-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="adda-form-footer">
                <button type="submit" class="adda-btn adda-btn--primary" data-loading-text="Saving...">Save comment</button>
                <a href="{{ route('threads.show', $comment->post->thread) }}" class="adda-link">Cancel</a>
            </div>
        </form>
    </div>
</x-layouts.app>
