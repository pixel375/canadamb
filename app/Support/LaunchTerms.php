<?php

namespace App\Support;

final class LaunchTerms
{
    // Publish a new edition at its own URL. Do not rewrite an accepted edition.
    public const VERSION = '2026-12-v1';

    public const PATH = '/terms/'.self::VERSION;

    public const ACCEPTED_ACTION = 'identity.terms.accepted';
}
