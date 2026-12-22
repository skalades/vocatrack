<?php

namespace App\Services;

use App\Models\LearningObjective;
use App\Models\Major;

class LearningObjectiveService
{
    /**
     * Aturan validasi bersama untuk pembuatan/pembaruan Capaian Pembelajaran (CP).
     *
     * @return array<string, mixed>
     */
    public function validationRules(): array
    {
        return [
            'code' => ['required', 'string', 'max:30'],
            'title' => ['required', 'string', 'max:255'],
            'element_name' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'target_hours' => ['nullable', 'integer', 'min:0'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function createForMajor(int $schoolId, Major $major, array $validated, bool $isActive = true): LearningObjective
    {
        return LearningObjective::create([
            'school_id' => $schoolId,
            'major_id' => $major->id,
            'code' => strtoupper((string) $validated['code']),
            'title' => $validated['title'],
            'element_name' => $validated['element_name'] ?? 'Keterampilan Teknis Kejuruan',
            'description' => $validated['description'] ?? null,
            'target_hours' => $validated['target_hours'] ?? 0,
            'sort_order' => $validated['sort_order'] ?? 0,
            'is_active' => $isActive,
        ]);
    }

    public function update(LearningObjective $learningObjective, array $validated, ?bool $isActive = null): LearningObjective
    {
        $learningObjective->update([
            'code' => strtoupper((string) $validated['code']),
            'title' => $validated['title'],
            'element_name' => $validated['element_name'] ?? 'Keterampilan Teknis Kejuruan',
            'description' => $validated['description'] ?? null,
            'target_hours' => $validated['target_hours'] ?? 0,
            'sort_order' => $validated['sort_order'] ?? 0,
            'is_active' => $isActive ?? $learningObjective->is_active,
        ]);

        return $learningObjective;
    }

    public function delete(LearningObjective $learningObjective): void
    {
        $learningObjective->delete();
    }
}
