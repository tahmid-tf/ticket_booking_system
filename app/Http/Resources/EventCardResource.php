<?php

namespace App\Http\Resources;

use App\Models\Event;
use App\Support\Discovery\EventCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An event card for paginated lists. Wrapping the model (rather than mapping to
 * arrays) lets the cursor paginator still read starts_at and id for the next page.
 *
 * @mixin Event
 */
class EventCardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return app(EventCatalog::class)->card($this->resource);
    }
}
