<?php

namespace App\Http\Resources;

use App\Models\Activity;
use App\Support\LocalDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Activity
 */
class ProgramResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $registered = (int) ($this->registered_count ?? 0);

        return [
            'id' => $this->id,
            'title' => $this->title,
            'type' => $this->type,
            'mode' => $this->mode,
            'level' => $this->level,
            'region' => $this->region,
            'gtk_type' => $this->gtk_type,
            'location' => $this->location,
            'description' => $this->description,
            'date' => LocalDate::range($this->starts_at, $this->ends_at),
            'registration_period' => LocalDate::range($this->registration_opens_at, $this->registration_closes_at),
            'deadline' => LocalDate::short($this->registration_closes_at),
            'quota' => (int) $this->quota,
            'registered' => $registered,
            'status' => $this->publicStatus($registered),
            'target' => 'GTK jenjang '.$this->level.' di wilayah '.$this->region,
            'requirements' => array_values((array) ($this->required_documents ?? [])),
            'attendance' => ((int) $this->minimum_attendance).'%',
            'passing_score' => (string) $this->passing_score,
        ];
    }

    private function publicStatus(int $registered): string
    {
        $today = now('Asia/Jakarta')->toDateString();

        if (in_array($this->status, ['completed', 'ongoing'], true)) {
            return 'ditutup';
        }

        if ($today > $this->registration_closes_at->toDateString()) {
            return 'ditutup';
        }

        if ($today < $this->registration_opens_at->toDateString()) {
            return 'belum dibuka';
        }

        if ((int) $this->quota > 0 && $registered >= (int) $this->quota) {
            return 'penuh';
        }

        return 'dibuka';
    }
}
