<?php

namespace App\Domains\Seo;

/** How sure a tip is, the most important first. */
enum Level: string
{
    /** Something does not work; no opinion involved. */
    case Error = 'error';

    /** Google recommends it in its documentation. */
    case Advice = 'advice';

    /** Google gives no number or limit; the limit is ours. */
    case RuleOfThumb = 'rule';
}
