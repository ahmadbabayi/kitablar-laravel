<?php

namespace App\Services\Admin;

use App\Models\Book;
use App\Models\Person;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns the comma-separated "Authors" text field on the Edit Book form into
 * ordered person assignments. Names are matched exactly (after trimming) so
 * distinct people who share a display name are never merged silently, and a
 * name that is genuinely ambiguous is reported instead of guessed.
 */
class BookAuthorService
{
    /**
     * How many linked book titles to show for an ambiguous candidate.
     */
    private const TITLES_PER_CANDIDATE = 3;

    /**
     * The current authors of the book, in stored order, as a comma separated
     * value. Names containing a comma, a Persian comma or a double quote are
     * wrapped in double quotes so they round-trip back through parse().
     */
    public function prefilled(Book $book): string
    {
        $names = $book->authors
            ->map(fn (Person $person): string => (string) $person->name)
            ->all();

        return $this->encode($names);
    }

    /**
     * @param  list<string>  $names
     */
    public function encode(array $names): string
    {
        return implode(', ', array_map(
            fn (string $name): string => $this->quoteName($name),
            $names
        ));
    }

    /**
     * Split the field into author names. English (,) and Persian (،) commas
     * separate names; a name wrapped in double quotes keeps literal commas,
     * and a doubled double quote inside a quoted name is one literal quote.
     * Surrounding whitespace is trimmed and empty names are dropped.
     *
     * @return list<string>
     */
    public function parse(string $text): array
    {
        $records = [];
        $field = '';
        $inQuotes = false;
        $atFieldStart = true;

        $characters = mb_str_split($text);
        $length = count($characters);

        for ($index = 0; $index < $length; $index++) {
            $character = $characters[$index];

            if ($inQuotes) {
                if ($character === '"') {
                    if ($index + 1 < $length && $characters[$index + 1] === '"') {
                        $field .= '"';
                        $index++;
                    } else {
                        $inQuotes = false;
                    }
                } else {
                    $field .= $character;
                }

                continue;
            }

            if ($character === '"' && $atFieldStart) {
                $inQuotes = true;
                $atFieldStart = false;

                continue;
            }

            if ($character === ',' || $character === '،') {
                $records[] = $field;
                $field = '';
                $atFieldStart = true;

                continue;
            }

            $field .= $character;

            if (trim($character) !== '') {
                $atFieldStart = false;
            }
        }

        $records[] = $field;

        return array_values(array_filter(
            array_map('trim', $records),
            fn (string $name): bool => $name !== ''
        ));
    }

    /**
     * The ambiguous name occurrences for a submitted text, each with the
     * candidate people. Used to render the disambiguation selectors.
     *
     * @return list<array{index:int,name:string,message:string,candidates:list<array{id:int,name:string,summary:string}>}>
     */
    public function ambiguities(Book $book, string $text): array
    {
        $analysis = $this->analyse($book, $text, []);

        return $this->ambiguityPayload($analysis['unresolved']);
    }

    /**
     * Resolve the text into an ordered plan, honouring explicit per-occurrence
     * choices. Returns an error and no plan when a name is ambiguous and
     * unresolved, or when a submitted choice does not match its name.
     *
     * @param  array<int|string, mixed>  $choices
     * @return array{items: list<array{type:string,id?:int,name?:string}>, ambiguities: list<array>, error: ?string}
     */
    public function plan(Book $book, string $text, array $choices): array
    {
        $analysis = $this->analyse($book, $text, $choices);

        if ($analysis['error'] !== null) {
            return [
                'items' => [],
                'ambiguities' => $this->ambiguities($book, $text),
                'error' => $analysis['error'],
            ];
        }

        if ($analysis['unresolved'] !== []) {
            return [
                'items' => [],
                'ambiguities' => $this->ambiguities($book, $text),
                'error' => 'More than one person matches some of the names. Choose the person for each one below, then save again.',
            ];
        }

        return ['items' => $analysis['items'], 'ambiguities' => [], 'error' => null];
    }

    /**
     * Apply the resolved plan to this book only. New person records are
     * created inside the caller's transaction. Only the "author" rows for this
     * book are replaced; translators, shared people and other books are not
     * touched. Returns false when the ordered assignments are already exactly
     * the resolved ids, so unrelated saves never rewrite the pivot rows.
     *
     * @param  list<array{type:string,id?:int,name?:string}>  $items
     */
    public function apply(Book $book, array $items): bool
    {
        $target = [];
        $created = [];

        foreach ($items as $item) {
            if (($item['type'] ?? null) === 'person') {
                $target[] = (int) $item['id'];

                continue;
            }

            if (($item['type'] ?? null) === 'new') {
                $name = (string) ($item['name'] ?? '');

                if (! isset($created[$name])) {
                    $created[$name] = (int) Person::query()->create(['name' => $name])->id;
                }

                $target[] = $created[$name];
            }
        }

        $target = array_values(array_unique($target));

        $current = $book->authors
            ->map(fn (Person $person): int => (int) $person->id)
            ->all();

        if ($target === $current) {
            return false;
        }

        DB::table('book_person')
            ->where('book_id', $book->id)
            ->where('role', 'author')
            ->whereNotIn('person_id', $target)
            ->delete();

        foreach ($target as $sortOrder => $personId) {
            DB::table('book_person')->updateOrInsert(
                ['book_id' => $book->id, 'person_id' => $personId, 'role' => 'author'],
                ['sort_order' => $sortOrder]
            );
        }

        $book->unsetRelation('authors');

        return true;
    }

    /**
     * @param  array<int|string, mixed>  $choices
     * @return array{items: list<array<string,mixed>>, error: ?string, unresolved: list<array{index:int,name:string,candidateIds:list<int>}>}
     */
    private function analyse(Book $book, string $text, array $choices): array
    {
        $names = $this->parse($text);

        $currentIds = [];
        $currentNames = [];

        foreach ($book->authors as $person) {
            $currentIds[] = (int) $person->id;
            $currentNames[] = trim((string) $person->name);
        }

        $currentCount = [];
        foreach ($currentNames as $name) {
            $currentCount[$name] = ($currentCount[$name] ?? 0) + 1;
        }

        $occurrenceCount = [];
        foreach ($names as $name) {
            $occurrenceCount[$name] = ($occurrenceCount[$name] ?? 0) + 1;
        }

        $candidates = [];
        foreach (array_unique($names) as $name) {
            $candidates[$name] = Person::query()
                ->whereRaw('trim(name) = ?', [$name])
                ->orderBy('id')
                ->pluck('name', 'id')
                ->all();
        }

        $consumed = [];
        $items = [];
        $unresolved = [];

        foreach ($names as $index => $name) {
            $candidateIds = array_map('intval', array_keys($candidates[$name]));

            $slotIds = [];
            foreach ($currentIds as $position => $id) {
                if ($currentNames[$position] === $name && ! isset($consumed[$id])) {
                    $slotIds[] = $id;
                }
            }

            $choice = array_key_exists($index, $choices) ? $choices[$index] : null;

            if (is_array($choice)) {
                return [
                    'items' => [],
                    'error' => 'A submitted author choice was not valid. Choose again from the list.',
                    'unresolved' => [],
                ];
            }

            if ($choice !== null && $choice !== '') {
                if (! is_scalar($choice) || ! ctype_digit((string) $choice) || ! in_array((int) $choice, $candidateIds, true)) {
                    return [
                        'items' => [],
                        'error' => 'A submitted choice is not one of the people named “'.$name.'”. Choose again from the list.',
                        'unresolved' => [],
                    ];
                }

                $chosenId = (int) $choice;
                $consumed[$chosenId] = true;
                $items[] = ['type' => 'person', 'id' => $chosenId];

                continue;
            }

            // An unchanged book whose submitted names mirror its current
            // authors maps each occurrence to that author, preserving both the
            // person id and the order even when several people share a name.
            if ($occurrenceCount[$name] === ($currentCount[$name] ?? 0) && $slotIds !== []) {
                $autoResolved = $slotIds[0];
            } elseif (count($slotIds) === 1) {
                $autoResolved = $slotIds[0];
            } elseif (count($candidateIds) === 1) {
                $autoResolved = $candidateIds[0];
            } elseif ($candidateIds === []) {
                $items[] = ['type' => 'new', 'name' => $name];

                continue;
            } else {
                $unresolved[] = ['index' => $index, 'name' => $name, 'candidateIds' => $candidateIds];
                $items[] = ['type' => 'unresolved', 'index' => $index, 'name' => $name];

                continue;
            }

            $consumed[$autoResolved] = true;
            $items[] = ['type' => 'person', 'id' => (int) $autoResolved];
        }

        return ['items' => $items, 'error' => null, 'unresolved' => $unresolved];
    }

    /**
     * @param  list<array{index:int,name:string,candidateIds:list<int>}>  $unresolved
     * @return list<array{index:int,name:string,message:string,candidates:list<array{id:int,name:string,summary:string}>}>
     */
    private function ambiguityPayload(array $unresolved): array
    {
        $payload = [];

        foreach ($unresolved as $occurrence) {
            $payload[] = [
                'index' => $occurrence['index'],
                'name' => $occurrence['name'],
                'message' => 'More than one person is named “'.$occurrence['name'].'”. Choose the person you want to assign.',
                'candidates' => $this->candidateDetails($occurrence['candidateIds']),
            ];
        }

        return $payload;
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{id:int,name:string,summary:string}>
     */
    private function candidateDetails(array $ids): array
    {
        $ids = array_values(array_unique($ids));

        $people = Person::query()
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->get(['id', 'name']);

        // Titles only: candidate summaries must never expose private files.
        $linkRows = DB::table('book_person')
            ->join('books', 'books.id', '=', 'book_person.book_id')
            ->whereIn('book_person.person_id', $ids)
            ->orderBy('book_person.person_id')
            ->orderBy('books.id')
            ->get(['book_person.person_id', 'books.title']);

        $titles = [];
        $counts = [];

        foreach ($linkRows as $row) {
            $personId = (int) $row->person_id;
            $counts[$personId] = ($counts[$personId] ?? 0) + 1;

            if (count($titles[$personId] ?? []) < self::TITLES_PER_CANDIDATE) {
                $titles[$personId][] = (string) $row->title;
            }
        }

        $details = [];

        foreach ($people as $person) {
            $id = (int) $person->id;
            $count = $counts[$id] ?? 0;

            if ($count === 0) {
                $summary = 'no linked books';
            } else {
                $shown = $titles[$id] ?? [];
                $summary = $count.' '.Str::plural('book', $count).': '.implode(', ', $shown);

                if ($count > count($shown)) {
                    $summary .= ' (+'.($count - count($shown)).' more)';
                }
            }

            $details[] = ['id' => $id, 'name' => (string) $person->name, 'summary' => $summary];
        }

        return $details;
    }

    private function quoteName(string $name): string
    {
        if (
            str_contains($name, ',')
            || str_contains($name, '،')
            || str_contains($name, '"')
        ) {
            return '"'.str_replace('"', '""', $name).'"';
        }

        return $name;
    }
}
