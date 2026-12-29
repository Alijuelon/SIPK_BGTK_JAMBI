<?php

namespace App\Http\Resources;

use App\Models\Announcement;
use App\Support\LocalDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Announcement
 */
class AnnouncementResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'title' => $this->title,
            'category' => $this->category,
            'date' => LocalDate::short($this->published_at),
            'summary' => $this->summary,
            'pinned' => (bool) $this->pinned,
            'content' => $this->body,
            'attachments' => [],
        ];
    }
}
