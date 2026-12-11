<x-layouts.app title="Report content">
    <nav class="adda-breadcrumb" aria-label="Breadcrumb">
        <a href="{{ route('home') }}">Discussions</a>
        <span aria-hidden="true">/</span>
        @if ($thread)
            <a href="{{ route('threads.show', $thread) }}">{{ \Illuminate\Support\Str::limit($thread->title, 40) }}</a>
            <span aria-hidden="true">/</span>
        @endif
        <span>Report {{ $type }}</span>
    </nav>

    <div class="adda-form-shell">
        <p class="adda-kicker">{{ config('app.name', 'OpenTalk') }} · Safety</p>
        <h1 class="adda-headline">Report {{ $type }}</h1>
        <p class="adda-subhead">
            Flag <strong>{{ $thread?->category?->name ?? $label }}</strong> for moderator review.
        </p>

        @if ($errors->any())
            <x-alert type="error">{{ $errors->first() }}</x-alert>
        @endif

        <form method="POST" action="{{ route('reports.store') }}" class="adda-form">
            @csrf

            <input type="hidden" name="reportable_type" value="{{ $type }}">
            <input type="hidden" name="reportable_id" value="{{ $target->getKey() }}">

            <div class="adda-field">
                <label class="adda-label" for="reason">Reason</label>
                <input
                    id="reason"
                    name="reason"
                    type="text"
                    class="adda-input"
                    value="{{ old('reason') }}"
                    placeholder="e.g., Spam, harassment, off-topic, misinformation"
                    required
                    minlength="3"
                    maxlength="120"
                >
                @error('reason')
                    <p class="adda-field-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="adda-field">
                <label class="adda-label" for="details">Additional details (optional)</label>
                <textarea
                    id="details"
                    name="details"
                    rows="4"
                    class="adda-textarea"
                    maxlength="1000"
                >{{ old('details') }}</textarea>
                @error('details')
                    <p class="adda-field-error">{{ $message }}</p>
                @enderror
            </div>

            <div class="adda-form-footer">
                <button type="submit" class="adda-btn adda-btn--primary" data-loading-text="Submitting...">
                    Submit report
                </button>
                <a href="{{ $backUrl }}" class="adda-link">Cancel</a>
            </div>
        </form>
    </div>
</x-layouts.app>
