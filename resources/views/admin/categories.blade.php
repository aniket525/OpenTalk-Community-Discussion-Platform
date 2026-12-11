<x-layouts.app title="Admin · Categories" :hide-right-rail="true">
    <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }} · Administration</p>
    <h1 class="adda-headline">Categories</h1>
    <p class="adda-subhead">Create categories, manage ordering, toggle availability, and assign moderators.</p>

    @include('admin._nav')

    @if ($errors->any())
        <x-alert type="error">{{ $errors->first() }}</x-alert>
    @endif

    <section class="adda-section" aria-labelledby="new-category-heading">
        <h2 id="new-category-heading" class="adda-section-title">Create category</h2>

        <form method="POST" action="{{ route('admin.categories.store') }}" class="adda-form adda-form-shell">
            @csrf

            <div class="adda-search-controls">
                <div class="adda-field" style="flex: 2 1 220px;">
                    <label class="adda-label" for="new-cat-name">Name</label>
                    <input id="new-cat-name" name="name" type="text" class="adda-input" value="{{ old('name') }}" required>
                </div>

                <div class="adda-field" style="flex: 1 1 160px;">
                    <label class="adda-label" for="new-cat-slug">Slug (optional)</label>
                    <input id="new-cat-slug" name="slug" type="text" class="adda-input" value="{{ old('slug') }}">
                </div>

                <div class="adda-field" style="flex: 0 1 110px;">
                    <label class="adda-label" for="new-cat-color">Color</label>
                    <input id="new-cat-color" name="color" type="text" class="adda-input" value="{{ old('color', '#0a99ff') }}" required>
                </div>

                <div class="adda-field" style="flex: 0 1 100px;">
                    <label class="adda-label" for="new-cat-order">Order</label>
                    <input id="new-cat-order" name="sort_order" type="number" min="0" class="adda-input" value="{{ old('sort_order', 10) }}" required>
                </div>
            </div>

            <div class="adda-field">
                <label class="adda-label" for="new-cat-desc">Description</label>
                <textarea id="new-cat-desc" name="description" rows="2" class="adda-textarea">{{ old('description') }}</textarea>
            </div>

            <div class="adda-field">
                <label class="adda-label" for="new-cat-mods">Assigned moderators</label>
                <select id="new-cat-mods" name="moderator_ids[]" class="adda-select" multiple size="3">
                    @foreach ($staffUsers as $staff)
                        <option value="{{ $staff->id }}">{{ $staff->name }} ({{ '@'.$staff->username }})</option>
                    @endforeach
                </select>
            </div>

            <label class="adda-checkbox-row" for="new-cat-active">
                <input id="new-cat-active" name="is_active" type="checkbox" value="1" checked>
                <span>Active category</span>
            </label>

            <div>
                <button type="submit" class="adda-btn adda-btn--primary">Create category</button>
            </div>
        </form>
    </section>

    <section class="adda-section" aria-labelledby="existing-categories-heading">
        <h2 id="existing-categories-heading" class="adda-section-title">Existing categories ({{ $categories->count() }})</h2>

        <div class="adda-post-list">
            @foreach ($categories as $category)
                <article class="adda-post">
                    <form method="POST" action="{{ route('admin.categories.update', $category) }}" class="adda-form">
                        @csrf
                        @method('PUT')

                        <div class="adda-post-head">
                            <div class="adda-meta-row">
                                <strong>{{ $category->name }}</strong>
                                <span class="adda-badge">{{ $category->is_active ? 'Active' : 'Inactive' }}</span>
                                <span>{{ $category->threads_count }} threads</span>
                            </div>
                        </div>

                        <div class="adda-search-controls">
                            <div class="adda-field" style="flex: 2 1 200px;">
                                <label class="adda-label" for="cat-name-{{ $category->id }}">Name</label>
                                <input id="cat-name-{{ $category->id }}" name="name" type="text" class="adda-input" value="{{ $category->name }}" required>
                            </div>

                            <div class="adda-field" style="flex: 1 1 150px;">
                                <label class="adda-label" for="cat-slug-{{ $category->id }}">Slug</label>
                                <input id="cat-slug-{{ $category->id }}" name="slug" type="text" class="adda-input" value="{{ $category->slug }}">
                            </div>

                            <div class="adda-field" style="flex: 0 1 110px;">
                                <label class="adda-label" for="cat-color-{{ $category->id }}">Color</label>
                                <input id="cat-color-{{ $category->id }}" name="color" type="text" class="adda-input" value="{{ $category->color }}" required>
                            </div>

                            <div class="adda-field" style="flex: 0 1 95px;">
                                <label class="adda-label" for="cat-order-{{ $category->id }}">Order</label>
                                <input id="cat-order-{{ $category->id }}" name="sort_order" type="number" min="0" class="adda-input" value="{{ $category->sort_order }}" required>
                            </div>
                        </div>

                        <div class="adda-field">
                            <label class="adda-label" for="cat-desc-{{ $category->id }}">Description</label>
                            <input id="cat-desc-{{ $category->id }}" name="description" type="text" class="adda-input" value="{{ $category->description }}">
                        </div>

                        <div class="adda-field">
                            <label class="adda-label" for="cat-mods-{{ $category->id }}">Assigned moderators</label>
                            <select id="cat-mods-{{ $category->id }}" name="moderator_ids[]" class="adda-select" multiple size="3">
                                @foreach ($staffUsers as $staff)
                                    <option
                                        value="{{ $staff->id }}"
                                        @selected($category->moderators->contains('id', $staff->id))
                                    >
                                        {{ $staff->name }} ({{ '@'.$staff->username }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="adda-form-footer">
                            <label class="adda-checkbox-row" for="cat-active-{{ $category->id }}">
                                <input id="cat-active-{{ $category->id }}" name="is_active" type="checkbox" value="1" @checked($category->is_active)>
                                <span>Active</span>
                            </label>

                            <button type="submit" class="adda-btn adda-btn--sm adda-btn--primary">Save category</button>
                        </div>
                    </form>
                </article>
            @endforeach
        </div>
    </section>
</x-layouts.app>
