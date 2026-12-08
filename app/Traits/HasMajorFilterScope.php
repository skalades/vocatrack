<?php

namespace App\Traits;

use Illuminate\Database\Eloquent\Builder;

trait HasMajorFilterScope
{
    /**
     * Filter entitas yang terikat ke jurusan tertentu atau bersifat lintas jurusan (tidak terikat jurusan).
     */
    public function scopeForMajorOrCrossMajor(Builder $query, int|string|null $majorId): Builder
    {
        if (! $majorId || $majorId === 'all') {
            return $query;
        }

        $targetMajorId = (int) $majorId;

        return $query->where(function (Builder $q) use ($targetMajorId) {
            $q->whereHas('majors', fn (Builder $mq) => $mq->where('majors.id', $targetMajorId))
                ->orDoesntHave('majors');
        });
    }

    /**
     * Cek pada koleksi yang sudah dimuat apakah entitas cocok dengan jurusan terpilih atau lintas jurusan.
     */
    public function matchesMajorOrCrossMajor(int|string|null $majorId): bool
    {
        if (! $majorId || $majorId === 'all') {
            return true;
        }

        $majorIds = $this->majors->pluck('id');

        return $majorIds->isEmpty() || $majorIds->contains((int) $majorId);
    }
}
