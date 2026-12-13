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
                        onsubmit="return confirm('Generate a new link? The current link will stop working.');">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-secondary">Rotate link</button>
                    </form>
                    <form method="POST" action="{{ route('departments.share.destroy', $department) }}"
                        onsubmit="return confirm('Revoke the share link? It will stop working immediately.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger">Revoke link</button>
                    </form>
                </div>

                <form method="POST" action="{{ route('departments.share.update', $department) }}" class="mt-3" style="max-width: 26rem;">
                    @csrf
                    @method('PUT')
                    <label for="passphrase" class="form-label">Passphrase (optional)</label>
                    <div class="input-group">
                        <input type="text" id="passphrase" name="passphrase" class="form-control"
                            placeholder="{{ $department->share_passphrase_hash ? 'Type a new one to change' : 'No passphrase set' }}">
                        <button type="submit" class="btn btn-outline-secondary">Save</button>
                    </div>
                    <div class="form-text">Leave blank and save to remove the passphrase.</div>
                </form>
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
