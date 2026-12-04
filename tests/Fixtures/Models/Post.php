<?php

namespace Ssjowowo\FilamentReportSuite\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Ssjowowo\FilamentReportSuite\Tests\Fixtures\Enums\PostStatus;

class Post extends Model
{
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PostStatus::class,
            'is_featured' => 'boolean',
            'rating' => 'decimal:1',
            'published_on' => 'date',
            'published_at' => 'datetime',
        ];
    }

    /**
     * Polymorphic, so reports can't join through it.
     *
     * @return MorphTo<Model, $this>
     */
    public function featuredIn(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Author, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Author::class);
    }
}
