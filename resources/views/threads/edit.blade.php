<x-layouts.app :title="'Edit: '.$thread->title">
    <nav class="adda-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('home') }}">Discussions</a>
        <span aria-hidden="true">/</span>
        <a href="{{ route('threads.show', $thread) }}">{{ \Illuminate\Support\Str::limit($thread->title, 40) }}</a>
        <span aria-hidden="true">/</span>
        <span>Edit</span>
    </nav>

    <div class="adda-form-shell">
        <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }}</p>
        <h1 class="adda-headline">Edit thread</h1>

        @if ($errors->any())
            <x-alert type="error">{{ $errors->first() }}</x-alert>
        @endif

        <form method="POST" action="{{ route('threads.update', $thread) }}" enctype="multipart/form-data" class="adda-form">
            @csrf
            @method('PUT')

            <div class="adda-field">
                <label class="adda-label" for="category_id">Category</label>
                <select id="category_id" name="category_id" class="adda-select" required>
                    @foreach ($categories as $category)
                        <option
                            value="{{ $category->id }}"
                            @selected((int) old('category_id', $thread->category_id) === $category->id)
                        >
                            {{ $category->name }}
                        </option>
                    @endforeach
                </select>
                @error('category_id')
                    <p class="adda-field-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="adda-field">
                <label class="adda-label" for="title">Title</label>
                <input
                    id="title"
                    name="title"
                    type="text"
                    class="adda-input"
                    value="{{ old('title', $thread->title) }}"
                    required
                    minlength="5"
                    maxlength="180"
                >
                @error('title')
                    <p class="adda-field-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="adda-field">
                <label class="adda-label" for="body">Opening message</label>
                <textarea
                    id="body"
                    name="body"
                    rows="8"
                    class="adda-textarea"
                    required
                    minlength="10"
                >{{ old('body', $thread->openingPost?->body) }}</textarea>
                @error('body')
                    <p class="adda-field-error">{{ $message }}</p>
                @enderror
            </div>

            <x-media-upload-field
                input-id="thread-edit-media"
                label="Attach photos or video"
                :existing-media="$thread->openingPost?->media"
            />

            <div class="adda-form-footer">
                <button type="submit" class="adda-btn adda-btn--primary" data-loading-text="Saving...">Save changes</button>
                <a href="{{ route('threads.show', $thread) }}" class="adda-link">Cancel</a>
            </div>
        </form>
    </div>
</x-layouts.app>
