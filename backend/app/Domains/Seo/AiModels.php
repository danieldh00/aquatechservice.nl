<?php

namespace App\Domains\Seo;

/** The models to choose from, as in the Aquatech Hub. */
final class AiModels
{
    public const string DEFAULT = 'claude-opus-5-6';

    /** A model that could be chosen stays here, so that a saved choice keeps working. */
    public const array SELECTABLE = [
        'claude-opus-5-6' => 'Claude Opus 5.6',
        'claude-sonnet-5-6' => 'Claude Sonnet 5.6',
        'claude-haiku-5-5' => 'Claude Haiku 5.5',
    ];
}
