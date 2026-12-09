<x-layouts.app :title="'Edit '.$group->name">
    <nav class="adda-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('groups.show', $group) }}">{{ $group->name }}</a>
        <span aria-hidden="true">/</span>
        <span>Settings</span>
    </nav>

    <div class="adda-auth-shell" style="max-width: 680px;">
        <h1 class="adda-headline">Group settings</h1>

        @if ($errors->any())
            <x-alert type="error">{{ $errors->first() }}</x-alert>
        @endif

        <form method="POST" action="{{ route('groups.update', $group) }}" enctype="multipart/form-data" class="adda-form">
            @csrf
            @method('PUT')

            <div class="adda-field">
                <label class="adda-label" for="name">Group name</label>
                <input id="name" name="name" type="text" class="adda-input" value="{{ old('name', $group->name) }}" required minlength="3" maxlength="120">
            </div>

            <div class="adda-field">
                <label class="adda-label" for="description">Description</label>
                <textarea id="description" name="description" rows="4" class="adda-textarea" maxlength="1000">{{ old('description', $group->description) }}</textarea>
            </div>

            <div class="adda-field">
                <label class="adda-label" for="community_id">Related community</label>
                <select id="community_id" name="community_id" class="adda-input">
                    <option value="">Independent group</option>
                    @foreach ($communities as $community)
                        <option value="{{ $community->id }}" {{ (string) old('community_id', $group->community_id) === (string) $community->id ? 'selected' : '' }}>
                            {{ $community->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="adda-field">
                <label class="adda-label" for="visibility">Visibility</label>
                <select id="visibility" name="visibility" class="adda-input" required>
                    @foreach ($visibilities as $vis)
                        <option value="{{ $vis->value }}" {{ old('visibility', $group->visibility->value) === $vis->value ? 'selected' : '' }}>
                            {{ $vis->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="adda-field">
                <label class="adda-label" for="avatar">Replace group image</label>
                <input id="avatar" name="avatar" type="file" accept=".jpg,.jpeg,.png,.webp" class="adda-input">
            </div>

            <div class="adda-field">
                <label class="adda-label" for="cover">Replace cover image</label>
                <input id="cover" name="cover" type="file" accept=".jpg,.jpeg,.png,.webp" class="adda-input">
            </div>

            <div class="adda-form-footer">
                <button type="submit" class="adda-btn adda-btn--primary">Save settings</button>
                <a href="{{ route('groups.show', $group) }}" class="adda-link">Back</a>
            </div>
        </form>

        @can('deleteGroup', $group)
            <section class="adda-section" style="margin-top: 2rem; padding-top: 1.5rem; border-top: 1px solid var(--border-hairline);">
                <h2 class="adda-section-title">Danger zone</h2>
                <form method="POST" action="{{ route('groups.destroy', $group) }}" data-confirm="Delete this group permanently?">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="adda-btn">Delete group</button>
                </form>
            </section>
        @endcan
    </div>
</x-layouts.app>
