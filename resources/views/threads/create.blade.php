<x-layouts.app title="New thread">
    <nav class="adda-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('home') }}">Discussions</a>
        <span aria-hidden="true">/</span>
        <span>New thread</span>
    </nav>

    <div class="adda-form-shell">
        <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }}</p>
        <h1 class="adda-headline">Start a thread</h1>
        <p class="adda-subhead">Open a discussion in an active category.</p>

        @if ($errors->any())
            <x-alert type="error">{{ $errors->first() }}</x-alert>
        @endif

        @if ($categories->isEmpty())
            <x-empty-state
                title="No active categories"
                body="Threads cannot be created until an administrator activates at least one category."
            />
        @else
            <form method="POST" action="{{ route('threads.store') }}" enctype="multipart/form-data" class="adda-form">
                @csrf

                <div class="adda-field">
                    <label class="adda-label" for="category_id">Category</label>
                    <select
                        id="category_id"
                        name="category_id"
                        class="adda-select"
                        required
                        aria-invalid="{{ $errors->has('category_id') ? 'true' : 'false' }}"
                    >
                        <option value="">Select a category</option>
                        @foreach ($categories as $category)
                            <option
                                value="{{ $category->id }}"
                                @selected((int) old('category_id', $selectedCategoryId) === $category->id)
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
                        value="{{ old('title') }}"
                        required
                        minlength="5"
                        maxlength="180"
                        aria-invalid="{{ $errors->has('title') ? 'true' : 'false' }}"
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
                        aria-invalid="{{ $errors->has('body') ? 'true' : 'false' }}"
                    >{{ old('body') }}</textarea>
                    <p class="adda-hint">Supports basic Markdown. Raw HTML is stripped.</p>
                    @error('body')
                        <p class="adda-field-error">{{ $message }}</p>
                    @enderror
                </div>

                <x-media-upload-field input-id="thread-create-media" label="Attach photos or video" />

                <div class="adda-form-footer">
                    <button type="submit" class="adda-btn adda-btn--primary" data-loading-text="Publishing...">Publish thread</button>
                    <a href="{{ route('home') }}" class="adda-link">Cancel</a>
                </div>
            </form>
        @endif
    </div>
</x-layouts.app>
