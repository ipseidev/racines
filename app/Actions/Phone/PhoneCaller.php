<?php

declare(strict_types=1);

namespace App\Actions\Phone;

use App\Models\Narrator;
use App\Models\Story;

/**
 * Qui appelle, et la question qui l'attend — s'il y en a une.
 */
final readonly class PhoneCaller
{
    public function __construct(
        public Narrator $narrator,
        public ?Story $story,
    ) {}
}
