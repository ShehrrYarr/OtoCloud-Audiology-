<?php

namespace App\Support;

use App\Models\Doctor;
use Illuminate\Support\Collection;

/**
 * Compares doctor names the way people type them: "Dr Ahmed Khan", "dr. ahmed khan"
 * and "Prof. Dr. Ahmed  Khan" are the same person.
 */
final class DoctorNames
{
    private const TITLES = ['dr', 'doctor', 'prof', 'professor', 'mr', 'mrs', 'ms', 'miss', 'assoc', 'asst', 'assistant', 'associate', 'brig', 'col', 'maj', 'lt', 'gen'];

    /** Lowercase name without titles, dots or extra spaces. */
    public static function key(string $name): string
    {
        $words = preg_split('/[\s.,\-\/()]+/u', mb_strtolower(trim($name)), -1, PREG_SPLIT_NO_EMPTY);
        $words = array_values(array_filter($words, fn ($w) => ! in_array($w, self::TITLES, true)));

        return mb_substr(implode(' ', $words), 0, 120);
    }

    /**
     * The lab's doctors (archived included) whose name looks like this one: the same name
     * after titles are dropped, one name containing the other, or a typo or two apart.
     *
     * @return Collection<int, Doctor>
     */
    public static function similar(string $name, ?int $exceptId = null): Collection
    {
        $key = self::key($name);
        if (mb_strlen($key) < 3) {
            return collect();
        }

        return Doctor::query()
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->orderBy('archived_at')->orderBy('name')
            ->get(['id', 'name', 'search_key', 'specialty', 'hospital', 'city', 'archived_at'])
            ->filter(fn (Doctor $doctor) => self::alike($key, $doctor->search_key))
            ->take(3)
            ->values();
    }

    private static function alike(string $a, string $b): bool
    {
        if ($a === $b) {
            return true;
        }

        // "ahmed khan" or "ahmad raza" vs "ahmed raza khan": every word of the shorter name
        // matches a word of the longer one, allowing one typo in words of 4+ letters.
        [$short, $long] = count(explode(' ', $a)) <= count(explode(' ', $b)) ? [$a, $b] : [$b, $a];
        $shortWords = explode(' ', $short);
        $longWords = explode(' ', $long);
        if (count($shortWords) >= 2) {
            $matched = collect($shortWords)->every(fn (string $word) => collect($longWords)->contains(
                fn (string $other) => $word === $other || (mb_strlen($word) >= 4 && mb_strlen($other) >= 4 && levenshtein($word, $other) <= 1)
            ));
            if ($matched) {
                return true;
            }
        }

        // Typos across the whole name: "ahmad khan" vs "ahmed khan".
        return strlen($a) <= 255 && strlen($b) <= 255 && levenshtein($a, $b) <= (min(mb_strlen($a), mb_strlen($b)) >= 8 ? 2 : 1);
    }
}
