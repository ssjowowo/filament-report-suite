<?php

namespace Ssjowowo\FilamentReportSuite\Tests\Fixtures\Resources;

use Filament\Resources\Resource;
use Illuminate\Database\Eloquent\Builder;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Enums\PostStatus;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Models\Post;

class PostResource extends Resource
{
    protected static ?string $model = Post::class;

    /**
     * Archived posts are hidden from users, to test that reports respect resource scoping.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('status', '!=', PostStatus::Archived);
    }
}
