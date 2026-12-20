@php
    $readOnly = $readOnly ?? false;
    $muted = 'text-gray-600 dark:text-gray-400';
    $fieldClasses = 'block min-w-0 flex-1 rounded-l-md rounded-r-none border border-solid border-gray-500 bg-white px-3 py-1.5 text-base text-gray-900 placeholder:text-gray-500 sm:text-sm/6 dark:bg-gray-900 dark:text-gray-100 dark:placeholder:text-gray-400 aria-[invalid=true]:border-2 aria-[invalid=true]:border-red-600 dark:aria-[invalid=true]:border-red-400';
    $attachedButton = '-ml-px inline-flex shrink-0 cursor-pointer items-center rounded-r-md border border-solid border-gray-500 bg-white px-3 text-sm font-semibold text-gray-900 hover:bg-gray-50 dark:bg-gray-800 dark:text-gray-100 dark:hover:bg-gray-700 transition-colors motion-reduce:transition-none';
    $labelClasses = 'block text-sm/6 font-medium text-gray-900 dark:text-gray-100';
    $errorClasses = 'mt-1 mb-0 text-sm text-red-700 dark:text-red-400';
    $helpClasses = 'mt-1 mb-0 text-sm text-gray-600 dark:text-gray-400';
@endphp

<x-card title="Shareable overseer link" id="share-link" class="mt-10">
    <p class="mt-0 mb-4 text-base/7 {{ $muted }}">A read-only public page showing this department's volunteer list — no login required. Share it with the overseer instead of, or alongside, the email.</p>

    @if ($department->share_token)
        <x-copy-field id="share-link-url" label="Link" :value="route('share.show', $department->share_token)" button-label="Copy share link" class="mb-3" />

        <p class="mt-0 mb-1 text-sm text-gray-900 dark:text-gray-100" id="share-expiry-status">
            @if ($department->share_expires_on === null)
                No expiry date: the link works until it is rotated or revoked.
            @elseif ($department->shareLinkExpired())
                <strong class="text-red-700 dark:text-red-400">Expired:</strong> the link stopped working after {{ $department->share_expires_on->format('F j, Y') }}.
            @else
                Expires: the link works until the end of {{ $department->share_expires_on->format('F j, Y') }}.
            @endif
        </p>
        <p class="mt-0 mb-4 flex flex-wrap items-center gap-2 text-sm {{ $muted }}">
            Created {{ $department->share_token_created_at?->diffForHumans() }}.
            @if ($department->share_passphrase_hash)
                <x-badge variant="accent">Passphrase protected</x-badge>
            @else
                <x-badge>No passphrase</x-badge>
            @endif
        </p>

        @unless ($readOnly)
            <div class="flex flex-wrap gap-2">
                <form method="POST" action="{{ route('departments.share.store', $department) }}" class="m-0"
                    data-confirm="Generate a new link? The current link will stop working.">
                    @csrf
                    <x-button size="sm" type="submit">Rotate link</x-button>
                </form>
                <form method="POST" action="{{ route('departments.share.destroy', $department) }}" class="m-0"
                    data-confirm="Revoke the share link? It will stop working immediately.">
                    @csrf
                    @method('DELETE')
                    <x-button size="sm" variant="danger-secondary" type="submit">Revoke link</x-button>
                </form>
            </div>

            <form method="POST" action="{{ route('departments.share.update', $department) }}" class="m-0 mt-6 max-w-md">
                @csrf
                @method('PUT')
                <label for="passphrase" class="{{ $labelClasses }}">Passphrase (optional)</label>
                <div class="mt-1 flex">
                    <input type="password" id="passphrase" name="passphrase" class="{{ $fieldClasses }}" autocomplete="new-password"
                        placeholder="{{ $department->share_passphrase_hash ? 'Type a new one to change' : 'No passphrase set' }}"
                        aria-describedby="{{ $errors->has('passphrase') ? 'passphrase-error ' : '' }}passphrase-hint"
                        @error('passphrase') aria-invalid="true" @enderror>
                    <button type="submit" class="{{ $attachedButton }}">Save<span class="sr-only"> passphrase</span></button>
                </div>
                @error('passphrase')
                    <p id="passphrase-error" class="{{ $errorClasses }}">{{ $message }}</p>
                @enderror
                <p id="passphrase-hint" class="{{ $helpClasses }}">At least 8 characters. Leave blank and save to remove the passphrase.</p>
            </form>

            <form method="POST" action="{{ route('departments.share.expiry', $department) }}" class="m-0 mt-6 max-w-md">
                @csrf
                @method('PUT')
                <label for="share_expires_on" class="{{ $labelClasses }}">Expires on (optional)</label>
                <div class="mt-1 flex">
                    <input type="date" id="share_expires_on" name="share_expires_on" class="{{ $fieldClasses }}"
                        value="{{ old('share_expires_on', $department->share_expires_on?->toDateString()) }}"
                        min="{{ \App\Models\Department::shareToday() }}"
                        aria-describedby="{{ $errors->has('share_expires_on') ? 'share_expires_on-error ' : '' }}share_expires_on-hint share-expiry-status"
                        @error('share_expires_on') aria-invalid="true" @enderror>
                    <button type="submit" class="{{ $attachedButton }}">Save<span class="sr-only"> expiry date</span></button>
                </div>
                @error('share_expires_on')
                    <p id="share_expires_on-error" class="{{ $errorClasses }}">{{ $message }}</p>
                @enderror
                <p id="share_expires_on-hint" class="{{ $helpClasses }}">Leave empty for no expiry. The link stops working after 11:59 pm on this date ({{ \App\Models\Department::shareTimezone() }}).</p>
            </form>

            @if ($department->share_expires_on)
                <form method="POST" action="{{ route('departments.share.expiry', $department) }}" class="m-0 mt-3">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="share_expires_on" value="">
                    <x-button size="sm" type="submit">Remove expiry date</x-button>
                </form>
            @endif
        @endunless
    @else
        @unless ($readOnly)
            <form method="POST" action="{{ route('departments.share.store', $department) }}" class="m-0">
                @csrf
                <x-button variant="primary" type="submit">Generate share link</x-button>
            </form>
        @else
            <p class="m-0 {{ $muted }}">No share link yet.</p>
        @endunless
    @endif
</x-card>
