<?php

namespace App\Models;

use Database\Factories\FacultyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

#[Fillable(['name'])]
class Faculty extends Model
{
    /** @use HasFactory<FacultyFactory> */
    use HasFactory;

    public const STUDY_PROGRAM_OPTIONS_CACHE_KEY = 'faculties-with-study-programs';

    /**
     * Get the study programs of the faculty.
     *
     * @return HasMany<StudyProgram, $this>
     */
    public function studyPrograms(): HasMany
    {
        return $this->hasMany(StudyProgram::class);
    }

    /**
     * Get the study program choices grouped by faculty, both sorted by name.
     *
     * The list changes only through seeding, so it is cached until the seeder
     * clears it. Plain arrays are cached because the cache store unserializes
     * no objects (cache.serializable_classes is false).
     *
     * @return list<array{id: int, name: string, study_programs: list<array{id: int, name: string}>}>
     */
    public static function studyProgramOptions(): array
    {
        return Cache::rememberForever(self::STUDY_PROGRAM_OPTIONS_CACHE_KEY, function (): array {
            return self::with(['studyPrograms' => fn ($query) => $query->orderBy('name')])
                ->orderBy('name')
                ->get()
                ->map(fn (Faculty $faculty) => [
                    'id' => $faculty->id,
                    'name' => $faculty->name,
                    'study_programs' => $faculty->studyPrograms
                        ->map(fn (StudyProgram $studyProgram) => [
                            'id' => $studyProgram->id,
                            'name' => $studyProgram->name,
                        ])
                        ->all(),
                ])
                ->all();
        });
    }
}
