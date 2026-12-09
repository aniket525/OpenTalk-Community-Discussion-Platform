<x-layouts.app title="Create group">
    <nav class="adda-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('groups.index') }}">Groups</a>
        <span aria-hidden="true">/</span>
        <span>Create</span>
    </nav>

    <div class="adda-auth-shell" style="max-width: 680px;">
        <h1 class="adda-headline">Create a group</h1>
        <p class="adda-subhead">Build a public, private, or hidden invite-only space.</p>

        @if ($errors->any())
            <x-alert type="error">{{ $errors->first() }}</x-alert>
        @endif

        <form method="POST" action="{{ route('groups.store') }}" enctype="multipart/form-data" class="adda-form">
            @csrf

            <div class="adda-field">
                <label class="adda-label" for="name">Group name</label>
                <input id="name" name="name" type="text" class="adda-input" value="{{ old('name') }}" required minlength="3" maxlength="120">
            </div>

            <div class="adda-field">
                <label class="adda-label" for="slug">Group handle / slug (optional)</label>
                <input id="slug" name="slug" type="text" class="adda-input" value="{{ old('slug') }}" maxlength="120" placeholder="e.g. laravel-architects">
            </div>

            <div class="adda-field">
                <label class="adda-label" for="description">Description</label>
                <textarea id="description" name="description" rows="4" class="adda-textarea" maxlength="1000">{{ old('description') }}</textarea>
            </div>

            <div class="adda-field">
                <label class="adda-label" for="community_id">Related community (optional)</label>
                <select id="community_id" name="community_id" class="adda-input">
                    <option value="">Independent group</option>
                    @foreach ($communities as $community)
                        <option value="{{ $community->id }}" {{ (string) old('community_id') === (string) $community->id ? 'selected' : '' }}>
                            {{ $community->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="adda-field">
                <label class="adda-label" for="visibility">Visibility</label>
                <select id="visibility" name="visibility" class="adda-input" required>
                    @foreach ($visibilities as $vis)
                        <option value="{{ $vis->value }}" {{ old('visibility', 'public') === $vis->value ? 'selected' : '' }}>
                            {{ $vis->label() }}
                        </option>
                    @endforeach
                </select>
                <p class="adda-hint">Public: open discovery &amp; discussions. Private: approval required to view discussions. Hidden: invite-only, hidden from discovery.</p>
            </div>

            <div class="adda-field">
                <label class="adda-label" for="initial_rule">First rule (optional)</label>
                <input id="initial_rule" name="initial_rule" type="text" class="adda-input" value="{{ old('initial_rule') }}" maxlength="140" placeholder="Keep feedback constructive and on-topic.">
            </div>

            <div class="adda-field">
                <label class="adda-label" for="avatar">Group image (optional)</label>
                <input id="avatar" name="avatar" type="file" accept=".jpg,.jpeg,.png,.webp" class="adda-input">
            </div>

            <div class="adda-field">
                <label class="adda-label" for="cover">Cover image (optional)</label>
                <input id="cover" name="cover" type="file" accept=".jpg,.jpeg,.png,.webp" class="adda-input">
            </div>

            <div class="adda-form-footer">
                <button type="submit" class="adda-btn adda-btn--primary" data-loading-text="Creating...">Create group</button>
                <a href="{{ route('groups.index') }}" class="adda-link">Cancel</a>
            </div>
        </form>
    </div>
</x-layouts.app>
