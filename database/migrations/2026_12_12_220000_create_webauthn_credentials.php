<?php

use Illuminate\Database\Schema\Blueprint;
use Laragear\WebAuthn\Models\WebAuthnCredential;

// Security keys and passkeys (T-019), from laragear/webauthn's migration.
return WebAuthnCredential::migration()->with(function (Blueprint $table) {
    // Shown as "Last used" on the profile. (The signature counter isn't reliable for
    // this: many passkeys always report 0.)
    $table->timestamp('last_used_at')->nullable();
});
