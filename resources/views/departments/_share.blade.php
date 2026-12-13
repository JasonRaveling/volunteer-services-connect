@php
    $readOnly = $readOnly ?? false;
    $muted = 'tw:text-gray-600 tw:dark:text-gray-400';
    $fieldClasses = 'tw:block tw:min-w-0 tw:flex-1 tw:rounded-l-md tw:rounded-r-none tw:border tw:border-solid tw:border-gray-500 tw:bg-white tw:px-3 tw:py-1.5 tw:text-base tw:text-gray-900 tw:placeholder:text-gray-500 tw:sm:text-sm/6 tw:dark:bg-gray-900 tw:dark:text-gray-100 tw:dark:placeholder:text-gray-400 tw:aria-[invalid=true]:border-2 tw:aria-[invalid=true]:border-red-600 tw:dark:aria-[invalid=true]:border-red-400';
    $attachedButton = 'tw:-ml-px tw:inline-flex tw:shrink-0 tw:cursor-pointer tw:items-center tw:rounded-r-md tw:border tw:border-solid tw:border-gray-500 tw:bg-white tw:px-3 tw:text-sm tw:font-semibold tw:text-gray-900 tw:hover:bg-gray-50 tw:dark:bg-gray-800 tw:dark:text-gray-100 tw:dark:hover:bg-gray-700 tw:transition-colors tw:motion-reduce:transition-none';
    $labelClasses = 'tw:block tw:text-sm/6 tw:font-medium tw:text-gray-900 tw:dark:text-gray-100';
    $errorClasses = 'tw:mt-1 tw:mb-0 tw:text-sm tw:text-red-700 tw:dark:text-red-400';
    $helpClasses = 'tw:mt-1 tw:mb-0 tw:text-sm tw:text-gray-600 tw:dark:text-gray-400';
@endphp

<x-card title="Shareable overseer link" id="share-link" class="tw:mt-10">
    <p class="tw:mt-0 tw:mb-4 tw:text-base/7 {{ $muted }}">A read-only public page showing this department's volunteer list — no login required. Share it with the overseer instead of, or alongside, the email.</p>

    @if ($department->share_token)
        <x-copy-field id="share-link-url" label="Link" :value="route('share.show', $department->share_token)" button-label="Copy share link" class="tw:mb-3" />

        <p class="tw:mt-0 tw:mb-1 tw:text-sm tw:text-gray-900 tw:dark:text-gray-100" id="share-expiry-status">
            @if ($department->share_expires_on === null)
                No expiry date: the link works until it is rotated or revoked.
            @elseif ($department->shareLinkExpired())
                <strong class="tw:text-red-700 tw:dark:text-red-400">Expired:</strong> the link stopped working after {{ $department->share_expires_on->format('F j, Y') }}.
            @else
                Expires: the link works until the end of {{ $department->share_expires_on->format('F j, Y') }}.
            @endif
        </p>
        <p class="tw:mt-0 tw:mb-4 tw:flex tw:flex-wrap tw:items-center tw:gap-2 tw:text-sm {{ $muted }}">
            Created {{ $department->share_token_created_at?->diffForHumans() }}.
            @if ($department->share_passphrase_hash)
                <x-badge variant="accent">Passphrase protected</x-badge>
            @else
                <x-badge>No passphrase</x-badge>
            @endif
        </p>

        @unless ($readOnly)
            <div class="tw:flex tw:flex-wrap tw:gap-2">
                <form method="POST" action="{{ route('departments.share.store', $department) }}" class="tw:m-0"
                    data-confirm="Generate a new link? The current link will stop working.">
                    @csrf
                    <x-button size="sm" type="submit">Rotate link</x-button>
                </form>
                <form method="POST" action="{{ route('departments.share.destroy', $department) }}" class="tw:m-0"
                    data-confirm="Revoke the share link? It will stop working immediately.">
                    @csrf
                    @method('DELETE')
                    <x-button size="sm" variant="danger-secondary" type="submit">Revoke link</x-button>
                </form>
            </div>

            <form method="POST" action="{{ route('departments.share.update', $department) }}" class="tw:m-0 tw:mt-6 tw:max-w-md">
                @csrf
                @method('PUT')
                <label for="passphrase" class="{{ $labelClasses }}">Passphrase (optional)</label>
                <div class="tw:mt-1 tw:flex">
                    <input type="text" id="passphrase" name="passphrase" class="{{ $fieldClasses }}" autocomplete="off"
                        placeholder="{{ $department->share_passphrase_hash ? 'Type a new one to change' : 'No passphrase set' }}"
                        aria-describedby="{{ $errors->has('passphrase') ? 'passphrase-error ' : '' }}passphrase-hint"
                        @error('passphrase') aria-invalid="true" @enderror>
                    <button type="submit" class="{{ $attachedButton }}">Save<span class="tw:sr-only"> passphrase</span></button>
                </div>
                @error('passphrase')
                    <p id="passphrase-error" class="{{ $errorClasses }}">{{ $message }}</p>
                @enderror
                <p id="passphrase-hint" class="{{ $helpClasses }}">At least 8 characters. Leave blank and save to remove the passphrase.</p>
            </form>

            <form method="POST" action="{{ route('departments.share.expiry', $department) }}" class="tw:m-0 tw:mt-6 tw:max-w-md">
                @csrf
                @method('PUT')
                <label for="share_expires_on" class="{{ $labelClasses }}">Expires on (optional)</label>
                <div class="tw:mt-1 tw:flex">
                    <input type="date" id="share_expires_on" name="share_expires_on" class="{{ $fieldClasses }}"
                        value="{{ old('share_expires_on', $department->share_expires_on?->toDateString()) }}"
                        min="{{ \App\Models\Department::shareToday() }}"
                        aria-describedby="{{ $errors->has('share_expires_on') ? 'share_expires_on-error ' : '' }}share_expires_on-hint share-expiry-status"
                        @error('share_expires_on') aria-invalid="true" @enderror>
                    <button type="submit" class="{{ $attachedButton }}">Save<span class="tw:sr-only"> expiry date</span></button>
                </div>
                @error('share_expires_on')
                    <p id="share_expires_on-error" class="{{ $errorClasses }}">{{ $message }}</p>
                @enderror
                <p id="share_expires_on-hint" class="{{ $helpClasses }}">Leave empty for no expiry. The link stops working after 11:59 pm on this date ({{ \App\Models\Department::shareTimezone() }}).</p>
            </form>

            @if ($department->share_expires_on)
                <form method="POST" action="{{ route('departments.share.expiry', $department) }}" class="tw:m-0 tw:mt-3">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="share_expires_on" value="">
                    <x-button size="sm" type="submit">Remove expiry date</x-button>
                </form>
            @endif
        @endunless
    @else
        @unless ($readOnly)
            <form method="POST" action="{{ route('departments.share.store', $department) }}" class="tw:m-0">
                @csrf
                <x-button variant="primary" type="submit">Generate share link</x-button>
            </form>
        @else
            <p class="tw:m-0 {{ $muted }}">No share link yet.</p>
        @endunless
    @endif
</x-card>
