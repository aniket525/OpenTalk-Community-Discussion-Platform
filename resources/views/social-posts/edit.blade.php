<x-layouts.app title="Edit post">
    <nav class="adda-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('social.posts.show', $post) }}">Post</a>
        <span aria-hidden="true">/</span>
        <span>Edit</span>
    </nav>

    <div class="adda-auth-shell" style="max-width: 640px;">
        <h1 class="adda-headline">Edit post</h1>

        @if ($errors->any())
            <x-alert type="error">{{ $errors->first() }}</x-alert>
        @endif

        <form method="POST" action="{{ route('social.posts.update', $post) }}" enctype="multipart/form-data" class="adda-form">
            @csrf
            @method('PUT')

            <div class="adda-field">
                <label class="adda-label" for="body">Post content</label>
                <textarea id="body" name="body" rows="5" maxlength="500" required class="adda-textarea">{{ old('body', $post->body) }}</textarea>
                @error('body')
                    <p class="adda-field-error">{{ $message }}</p>
                @enderror
            </div>

            <x-media-upload-field
                input-id="social-post-edit-media"
                label="Attach photos or video"
                :existing-media="$post->media"
            />

            <div class="adda-form-footer">
                <button type="submit" class="adda-btn adda-btn--primary" data-loading-text="Saving...">Save changes</button>
                <a href="{{ route('social.posts.show', $post) }}" class="adda-link">Cancel</a>
            </div>
        </form>
    </div>
</x-layouts.app>
