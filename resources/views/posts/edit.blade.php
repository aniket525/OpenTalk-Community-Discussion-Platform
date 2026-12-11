<x-layouts.app title="Edit reply">
    <nav class="adda-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('home') }}">Discussions</a>
        <span aria-hidden="true">/</span>
        <a href="{{ route('threads.show', $post->thread) }}">{{ \Illuminate\Support\Str::limit($post->thread->title, 40) }}</a>
        <span aria-hidden="true">/</span>
        <span>Edit reply</span>
    </nav>

    <div class="adda-form-shell">
        <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }}</p>
        <h1 class="adda-headline">Edit reply</h1>

        @if ($errors->any())
            <x-alert type="error">{{ $errors->first() }}</x-alert>
        @endif

        <form method="POST" action="{{ route('posts.update', $post) }}" enctype="multipart/form-data" class="adda-form">
            @csrf
            @method('PUT')

            <div class="adda-field">
                <label class="adda-label" for="body">Reply content</label>
                <textarea id="body" name="body" rows="6" class="adda-textarea" required>{{ old('body', $post->body) }}</textarea>
                @error('body')
                    <p class="adda-field-error">{{ $message }}</p>
                @enderror
            </div>

            <x-media-upload-field
                input-id="reply-edit-media"
                label="Attach photos or video"
                :existing-media="$post->media"
            />

            <div class="adda-form-footer">
                <button type="submit" class="adda-btn adda-btn--primary" data-loading-text="Saving...">Save reply</button>
                <a href="{{ route('threads.show', $post->thread) }}" class="adda-link">Cancel</a>
            </div>
        </form>
    </div>
</x-layouts.app>
