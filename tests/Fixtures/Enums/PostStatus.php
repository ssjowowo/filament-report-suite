<?php

namespace Ssjowowo\FilamentReportSuite\Tests\Fixtures\Enums;

use Filament\Support\Contracts\HasLabel;

enum PostStatus: string implements HasLabel
{
    case Draft = 'draft';
    case Published = 'published';
    case Archived = 'archived';

    public function getLabel(): string
    {
        return ucfirst($this->value);
    }
}
