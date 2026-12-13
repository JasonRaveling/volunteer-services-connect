@php $readOnly = $readOnly ?? false; @endphp

<hr class="my-4">
<div class="card">
    <div class="card-header"><strong>Shareable overseer link</strong></div>
    <div class="card-body">
        <p class="text-body-secondary">A read-only public page showing this department's volunteer list — no login required. Share it with the overseer instead of, or alongside, the email.</p>

        @if ($department->share_token)
            @include('partials.copy-field', [
                'label' => 'Link',
                'value' => route('share.show', $department->share_token),
                'ariaLabel' => 'Copy share link',
            ])
            <p class="small mb-1" id="share-expiry-status">
                @if ($department->share_expires_on === null)
                    No expiry date: the link works until it is rotated or revoked.
                @elseif ($department->shareLinkExpired())
                    <strong class="text-danger-emphasis">Expired:</strong> the link stopped working after {{ $department->share_expires_on->format('F j, Y') }}.
                @else
                    Expires: the link works until the end of {{ $department->share_expires_on->format('F j, Y') }}.
                @endif
            </p>
            <p class="small text-body-secondary mb-3">
                Created {{ $department->share_token_created_at?->diffForHumans() }}.
                @if ($department->share_passphrase_hash)
                    <span class="badge text-bg-secondary">Passphrase protected</span>
                @else
                    <span class="badge text-bg-light text-dark border">No passphrase</span>
                @endif
            </p>

            @unless ($readOnly)
                <div class="d-flex flex-wrap gap-2">
                    <form method="POST" action="{{ route('departments.share.store', $department) }}"
                        data-confirm="Generate a new link? The current link will stop working.">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-secondary">Rotate link</button>
                    </form>
                    <form method="POST" action="{{ route('departments.share.destroy', $department) }}"
                        data-confirm="Revoke the share link? It will stop working immediately.">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger">Revoke link</button>
                    </form>
                </div>

                <form method="POST" action="{{ route('departments.share.update', $department) }}" class="mt-3" style="max-width: 26rem;">
                    @csrf
                    @method('PUT')
                    <label for="passphrase" class="form-label">Passphrase (optional)</label>
                    <div class="input-group has-validation">
                        <input type="text" id="passphrase" name="passphrase" class="form-control @error('passphrase') is-invalid @enderror"
                            placeholder="{{ $department->share_passphrase_hash ? 'Type a new one to change' : 'No passphrase set' }}"
                            aria-describedby="passphrase-hint{{ $errors->has('passphrase') ? ' passphrase-error' : '' }}"
                            @error('passphrase') aria-invalid="true" @enderror>
                        <button type="submit" class="btn btn-outline-secondary">Save</button>
                        @error('passphrase')
                            <div id="passphrase-error" class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div id="passphrase-hint" class="form-text">At least 8 characters. Leave blank and save to remove the passphrase.</div>
                </form>

                <form method="POST" action="{{ route('departments.share.expiry', $department) }}" class="mt-3" style="max-width: 26rem;">
                    @csrf
                    @method('PUT')
                    <label for="share_expires_on" class="form-label">Expires on (optional)</label>
                    <div class="input-group has-validation">
                        <input type="date" id="share_expires_on" name="share_expires_on"
                            class="form-control @error('share_expires_on') is-invalid @enderror"
                            value="{{ old('share_expires_on', $department->share_expires_on?->toDateString()) }}"
                            min="{{ \App\Models\Department::shareToday() }}"
                            aria-describedby="share_expires_on-hint{{ $errors->has('share_expires_on') ? ' share_expires_on-error' : '' }} share-expiry-status"
                            @error('share_expires_on') aria-invalid="true" @enderror>
                        <button type="submit" class="btn btn-outline-secondary">Save</button>
                        @error('share_expires_on')
                            <div id="share_expires_on-error" class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div id="share_expires_on-hint" class="form-text">Leave empty for no expiry. The link stops working after 11:59 pm on this date ({{ \App\Models\Department::shareTimezone() }}).</div>
                </form>

                @if ($department->share_expires_on)
                    <form method="POST" action="{{ route('departments.share.expiry', $department) }}" class="mt-2">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="share_expires_on" value="">
                        <button type="submit" class="btn btn-sm btn-outline-secondary">Remove expiry date</button>
                    </form>
                @endif
            @endunless
        @else
            @unless ($readOnly)
                <form method="POST" action="{{ route('departments.share.store', $department) }}">
                    @csrf
                    <button type="submit" class="btn btn-primary">Generate share link</button>
                </form>
            @else
                <p class="text-body-secondary mb-0">No share link yet.</p>
            @endunless
        @endif
    </div>
</div>
