{{-- Framed email body: a card whose header holds the label + an icon button that copies the
     body as rich text. Var: $body (rendered HTML).
     The body uses fixed, email-safe colours (dark text), so only the BODY is pinned to a light
     "paper" surface — readable in dark mode and an accurate preview. The card + header still
     follow the app theme, so the header stays dark in dark mode. --}}
<div class="card email-section mb-2">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span class="text-body-secondary">Email text</span>
        <button type="button" class="btn btn-sm btn-outline-secondary btn-icon copy-button" aria-label="Copy email text">
            <x-icon name="copy" />
        </button>
    </div>
    <div class="card-body email-text bg-white text-body rounded-bottom" data-bs-theme="light">{!! $body !!}</div>
</div>
