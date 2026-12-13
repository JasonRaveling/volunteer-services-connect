<?php

namespace Tests\Support;

/** Marks a CBOR byte string (vs a text string) for VirtualAuthenticator. */
final class CborBytes
{
    public function __construct(public string $bytes) {}
}
