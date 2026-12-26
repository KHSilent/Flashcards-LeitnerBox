<?php

namespace App\Support;

use App\Models\Flashcard;
use App\Models\FlashcardSide;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class FlashcardMedia
{
    public static function normalize(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        $path = self::localPath($value);

        return $path !== null && Str::startsWith($path, 'storage/') ? Str::after($path, 'storage/') : $value;
    }

    public static function url(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        if (filter_var($value, FILTER_VALIDATE_URL)) {
            return $value;
        }

        if (Str::startsWith($value, ['/storage/', '/uploads/'])) {
            return url($value);
        }

        if (Str::startsWith($value, ['storage/', 'uploads/'])) {
            return url('/'.$value);
        }

        return Storage::disk('public')->url($value);
    }

    /**
     * @param  array<int, string>|null  $values
     * @return array<int, string>
     */
    public static function normalizeMany(?array $values): array
    {
        return collect($values ?: [])
            ->map(fn ($value) => self::normalize($value))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>|null  $values
     * @return array<int, string>
     */
    public static function urls(?array $values): array
    {
        return collect($values ?: [])
            ->map(fn ($value) => self::url($value))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return array<int, string|null>
     */
    public static function valuesFor(Flashcard $flashcard): array
    {
        return $flashcard->sides
            ->flatMap(fn (FlashcardSide $side) => [...($side->images ?? []), ...($side->audios ?? [])])
            ->all();
    }

    public static function sidePayload(FlashcardSide $side): array
    {
        $audios = [];
        $rawAudios = [];
        $descriptions = [];

        foreach ($side->audios ?? [] as $index => $audio) {
            $url = self::url($audio);

            if ($url === null) {
                continue;
            }

            $audios[] = $url;
            $rawAudios[] = $audio;
            $descriptions[] = $side->audio_descriptions[$index] ?? null;
        }

        return [
            'id' => $side->id,
            'side_number' => $side->side_number,
            'content' => $side->content,
            'images' => self::urls($side->images),
            'audios' => $audios,
            'audio_descriptions' => $descriptions,
            'raw_images' => array_values($side->images ?? []),
            'raw_audios' => $rawAudios,
        ];
    }

    /**
     * Return only paths managed by this application. Remote URLs and arbitrary
     * filesystem-looking values must never be passed to the storage delete API.
     *
     * @param  array<int, string|null>  $values
     * @return array<int, string>
     */
    public static function managedPaths(array $values): array
    {
        return collect($values)
            ->filter(fn ($value) => is_string($value))
            ->map(function (string $value) {
                $path = self::localPath($value);

                return $path !== null && Str::startsWith($path, 'storage/flashcards/') ? Str::after($path, 'storage/') : $path;
            })
            ->filter(fn (?string $path) => $path !== null
                && preg_match('~\A(?:flashcards|uploads/flashcards/(?:images|audios))(?:/[a-zA-Z0-9_-][a-zA-Z0-9._-]*)+\z~', $path))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string|null>  $values
     */
    public static function deleteManaged(array $values): bool
    {
        $paths = self::managedPaths($values);
        [$legacyPaths, $paths] = collect($paths)->partition(fn (string $path) => Str::startsWith($path, 'uploads/'))->all();
        $paths = $paths->values()->all();
        $legacyPaths = $legacyPaths->map(fn (string $path) => Str::after($path, 'uploads/'))->values()->all();

        $deleted = $paths === [];
        try {
            if ($paths !== []) {
                $deleted = Storage::disk('public')->delete($paths);
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        $legacyRoot = public_path('uploads');
        $legacyDeleted = $legacyPaths === [] || ! is_dir($legacyRoot);
        try {
            if (! $legacyDeleted) {
                $legacyDeleted = Storage::build([
                    'driver' => 'local',
                    'root' => $legacyRoot,
                ])->delete($legacyPaths);
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        if (! $deleted || ! $legacyDeleted) {
            Log::warning('Could not remove all flashcard media files.', [
                'public_disk_paths' => $deleted ? [] : $paths,
                'legacy_upload_paths' => $legacyDeleted ? [] : $legacyPaths,
            ]);
        }

        return $deleted && $legacyDeleted;
    }

    /**
     * @param  array<int, string>  $paths
     */
    public static function deleteUnused(array $paths): bool
    {
        if ($paths === []) {
            return true;
        }

        $remaining = array_fill_keys($paths, true);
        $sides = FlashcardSide::query()
            ->select(['id', 'images', 'audios'])
            ->where(fn ($query) => $query->whereNotNull('images')->orWhereNotNull('audios'))
            ->lazyById();

        foreach ($sides as $side) {
            foreach (self::managedPaths([...($side->images ?? []), ...($side->audios ?? [])]) as $path) {
                unset($remaining[$path]);
            }

            if ($remaining === []) {
                return true;
            }
        }

        return self::deleteManaged(array_keys($remaining));
    }

    private static function localPath(string $value): ?string
    {
        $value = trim($value);
        $appUrl = rtrim((string) config('app.url'), '/').'/';

        if ($appUrl !== '/' && Str::startsWith($value, $appUrl)) {
            $value = Str::after($value, $appUrl);
        }

        $parts = parse_url($value);

        if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
            return null;
        }

        return ltrim($parts['path'] ?? '', '/');
    }
}
