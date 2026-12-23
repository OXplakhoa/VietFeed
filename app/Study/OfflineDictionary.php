<?php

namespace App\Study;

use Illuminate\Support\Facades\DB;

/** Word lookup in the imported dictionaries (see dictionary:import): Vietnamese Wiktionary and JMdict. No AI, no network. */
final class OfflineDictionary
{
    public const COLLECTION = 'dictionary_entries';

    private const MAX_GROUPS = 5;

    private const MAX_MEANINGS = 8;

    private const LABELS = [
        'noun' => 'Danh từ', 'verb' => 'Động từ', 'adj' => 'Tính từ', 'adv' => 'Trạng từ', 'name' => 'Tên riêng',
        'pron' => 'Đại từ', 'prep' => 'Giới từ', 'conj' => 'Liên từ', 'intj' => 'Thán từ', 'num' => 'Số từ',
        'particle' => 'Trợ từ', 'phrase' => 'Cụm từ', 'abbrev' => 'Viết tắt', 'prefix' => 'Tiền tố', 'suffix' => 'Hậu tố',
    ];

    /** Common irregular forms the Vietnamese Wiktionary has no page for, or no link to the base word. */
    private const IRREGULAR = [
        'am' => 'be', 'is' => 'be', 'are' => 'be', 'was' => 'be', 'were' => 'be', 'been' => 'be',
        'came' => 'come', 'made' => 'make', 'said' => 'say', 'took' => 'take', 'taken' => 'take', 'got' => 'get',
        'gave' => 'give', 'given' => 'give', 'found' => 'find', 'told' => 'tell', 'left' => 'leave', 'felt' => 'feel',
        'kept' => 'keep', 'held' => 'hold', 'brought' => 'bring', 'began' => 'begin', 'begun' => 'begin', 'wrote' => 'write',
        'written' => 'write', 'stood' => 'stand', 'lost' => 'lose', 'paid' => 'pay', 'met' => 'meet', 'sent' => 'send',
        'built' => 'build', 'fell' => 'fall', 'fallen' => 'fall', 'spoke' => 'speak', 'spoken' => 'speak', 'led' => 'lead',
        'grew' => 'grow', 'grown' => 'grow', 'won' => 'win', 'taught' => 'teach', 'caught' => 'catch', 'bought' => 'buy',
        'sold' => 'sell', 'fought' => 'fight', 'threw' => 'throw', 'thrown' => 'throw', 'chose' => 'choose', 'chosen' => 'choose',
        'broke' => 'break', 'broken' => 'break', 'drove' => 'drive', 'driven' => 'drive', 'spent' => 'spend', 'stole' => 'steal',
        'stolen' => 'steal', 'shown' => 'show', 'known' => 'know', 'knew' => 'know', 'seen' => 'see', 'saw' => 'see',
        'done' => 'do', 'did' => 'do', 'had' => 'have', 'has' => 'have', 'ran' => 'run', 'rose' => 'rise',
        'risen' => 'rise', 'hid' => 'hide', 'hidden' => 'hide', 'shot' => 'shoot', 'struck' => 'strike', 'sought' => 'seek',
        'beaten' => 'beat', 'flew' => 'fly', 'flown' => 'fly', 'wore' => 'wear', 'worn' => 'wear', 'drew' => 'draw',
        'drawn' => 'draw', 'went' => 'go', 'gone' => 'go', 'thought' => 'think', 'heard' => 'hear', 'meant' => 'mean',
        'dealt' => 'deal',
    ];

    /** @return array<string, mixed>|null null when the word is not in the dictionaries */
    public function find(string $text, string $lang, string $targetLang): ?array
    {
        $entry = match ($lang) {
            'en' => $this->english($text),
            'ja' => $this->japanese($text),
            default => null,
        };

        return $entry === null ? null : $this->present($entry, $targetLang);
    }

    private function english(string $text): ?array
    {
        $word = trim(str_replace('’', "'", $text), " \t.,;:!?\"“”‘()[]…'");
        $word = (string) preg_replace("/'s$/", '', $word);
        $candidates = self::englishForms(mb_strtolower($word));
        $found = $this->load('en', $candidates);
        foreach ($candidates as $candidate) {
            $entry = self::matchCase($found[$candidate] ?? [], $word);
            if ($entry !== null) {
                return $entry;
            }
            // "sentenced" only says "past tense of sentence": show "sentence".
            $lemmas = $found[$candidate]['lemmas'] ?? [];
            foreach ($lemmas === [] ? [] : $this->load('en', $lemmas) as $base) {
                $base = self::matchCase($base, $word);
                if ($base !== null) {
                    return $base;
                }
            }
        }

        return null;
    }

    /** "US" is not "us", and "who" is not "WHO": keep the entries whose capitals fit the selected word, same spelling first. */
    private static function matchCase(array $entry, string $word): ?array
    {
        $spelling = fn (array $group): string => $group['word'] ?? $entry['word'];
        $isAcronym = fn (string $text): bool => mb_strlen($text) > 1 && $text === mb_strtoupper($text) && $text !== mb_strtolower($text);
        $rest = mb_substr($word, 1);
        $groups = $same = [];
        foreach ($entry['entries'] ?? [] as $group) {
            if ($spelling($group) === $word) {
                $same[] = $group;
            } elseif (! $isAcronym($word) && ! ($isAcronym($spelling($group)) && $rest === mb_strtolower($rest))) {
                $groups[] = $group;
            }
        }
        $groups = [...$same, ...$groups];

        return $groups === [] ? null : ['headword' => $spelling($groups[0]), 'entries' => $groups] + $entry;
    }

    /** @return list<string> the word, then the base forms regular endings may come from */
    private static function englishForms(string $word): array
    {
        $forms = [$word];
        if (isset(self::IRREGULAR[$word])) {
            $forms[] = self::IRREGULAR[$word];
        }
        foreach (['ies' => ['y'], 'ied' => ['y'], 'ier' => ['y'], 'iest' => ['y'], 'es' => ['', 'e'], 's' => [''], 'ed' => ['', 'e'], 'ing' => ['', 'e'], 'er' => ['', 'e'], 'est' => ['', 'e'], 'ly' => ['']] as $ending => $bases) {
            if (! str_ends_with($word, $ending) || strlen($word) < strlen($ending) + 2) {
                continue;
            }
            $stem = substr($word, 0, -strlen($ending));
            foreach ($bases as $base) {
                $forms[] = $stem.$base;
            }
            if (preg_match('/([b-df-hj-np-tv-z])\1$/', $stem) === 1) {
                $forms[] = substr($stem, 0, -1);
            }
        }

        return array_values(array_unique(array_filter($forms, fn (string $form): bool => $form !== '')));
    }

    /** Longest dictionary word at the start of the selection, so trailing particles and endings do no harm. */
    private function japanese(string $text): ?array
    {
        $text = (string) preg_replace('/^[「『（〈《【・、。\s]+|[」』）〉》】・、。！？\s]+$/u', '', $text);
        $byLength = [];
        for ($length = mb_strlen($text); $length >= 1; $length--) {
            $prefix = mb_substr($text, 0, $length);
            // One kana alone is a particle or a cut word; one kanji or a selection of just that is fine.
            if ($length === 1 && $prefix !== $text && preg_match('/\p{Han}/u', $prefix) !== 1) {
                break;
            }
            $byLength[$length] = JapaneseForms::candidates($prefix);
        }

        $found = $this->load('ja', array_values(array_unique(array_merge(...array_map(
            fn (array $forms): array => array_map(strval(...), array_keys($forms)), $byLength,
        )))));
        foreach ($byLength as $length => $forms) {
            foreach ($forms as $form => $classes) {
                $entry = $found[$form] ?? null;
                if ($entry !== null && ($classes === [] || array_intersect($classes, $entry['classes'] ?? []) !== [])) {
                    if (($entry['entries'] ?? []) === []) {
                        // An old spelling (赤信號) only points to the current one (赤信号).
                        $bases = $this->load('ja', $entry['lemmas'] ?? []);
                        $entry = array_values(array_filter($bases, fn (array $base): bool => ($base['entries'] ?? []) !== []))[0] ?? null;
                        if ($entry === null) {
                            continue;
                        }
                    }

                    // More words follow: this is a phrase to translate, not one word.
                    return preg_match('/[\p{Han}\p{Katakana}]/u', mb_substr($text, $length)) === 1 ? null : $entry;
                }
            }
        }

        return null;
    }

    /** @return array<string, array<string, mixed>> keyed by word */
    private function load(string $lang, array $words): array
    {
        $found = [];
        $cursor = DB::connection('mongodb')->getCollection(self::COLLECTION)->find(
            ['_id' => ['$in' => array_map(fn (string $word): string => $lang.':'.$word, $words)]],
            ['typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array']],
        );
        foreach ($cursor as $entry) {
            $found[$entry['word']] = $entry;
        }

        return $found;
    }

    /** @return array<string, mixed> */
    private function present(array $entry, string $targetLang): array
    {
        $groups = array_filter($entry['entries'], fn (array $group): bool => $group['meanings'] !== []);
        $inTarget = fn (array $group): int => $group['lang'] === $targetLang ? 0 : 1;
        usort($groups, fn (array $a, array $b): int => [$inTarget($a), -(int) ($a['common'] ?? 0)] <=> [$inTarget($b), -(int) ($b['common'] ?? 0)]);
        $groups = array_slice($groups, 0, self::MAX_GROUPS);
        $reading = $entry['reading'] ?? $groups[0]['reading'] ?? null;

        return [
            'mode' => 'word',
            'headword' => $entry['headword'] ?? $entry['word'],
            'reading' => $reading,
            'entries' => array_map(fn (array $group): array => [
                'part_of_speech' => isset(self::LABELS[$group['pos'] ?? '']) ? __(self::LABELS[$group['pos']]) : null,
                'reading' => ($group['reading'] ?? null) !== $reading ? ($group['reading'] ?? null) : null,
                'lang' => $group['lang'],
                'meanings' => array_slice($group['meanings'], 0, self::MAX_MEANINGS),
            ], $groups),
            'sources' => array_values(array_unique(array_column($groups, 'source'))),
        ];
    }
}
