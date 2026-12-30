<?php

namespace App\Study;

use Illuminate\Support\Facades\DB;

/** Word lookup in the imported dictionaries (see dictionary:import) and common-words.php. No AI, no network. */
final class OfflineDictionary
{
    public const COLLECTION = 'dictionary_entries';

    private const MAX_GROUPS = 5;

    private const MAX_MEANINGS = 8;

    private const JA_WORD_CHARS = 14;

    private const EN_PHRASE_WORDS = 5;

    /** Words that only hold a sentence together: not worth a button of their own when others are there. */
    private const GLUE = [
        'en' => 'a an the of to in on at by for from with as and or but that this these those it its is are was were be been am has have had do does did will would can could may might shall should not no he she they we you i him her them us his their our your my who which what there here than then so if into',
        'ja' => 'は が を に で と も の へ や か な ね よ ぞ わ し て から まで より など だけ しか ほど ため ために には では とは でも また する した して しまう いる いた ある あった なる なった なり これ それ あれ この その あの ここ そこ です ます でした だ だった こと もの よう ように という といった として による により によって について において における に対して れる られる ない なく なお ながら たち さん くん ちゃん さま',
    ];

    private const NAME_TYPES = [
        'person' => 'tên người', 'surname' => 'họ', 'given' => 'tên', 'fem' => 'tên nữ', 'masc' => 'tên nam', 'place' => 'địa danh',
        'station' => 'nhà ga', 'organization' => 'tổ chức', 'company' => 'công ty',
    ];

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
        'dealt' => 'deal', 'mistook' => 'mistake', 'mistaken' => 'mistake',
    ];

    /** @var array<string, array<string, mixed>|null> "lang:word" => document, null when missing */
    private array $loaded = [];

    /** @return array<string, mixed>|null null when the word is not in the dictionaries */
    public function find(string $text, string $lang, string $targetLang): ?array
    {
        $entry = match ($lang) {
            'en' => $this->english($text),
            'ja' => $this->japanese($text),
            default => null,
        };

        return $entry === null ? null : $this->present($entry, $targetLang, $text);
    }

    /**
     * Every dictionary word of a selection, in reading order. English is cut at spaces, longest known phrase first;
     * Japanese has no spaces, so it is cut by the longest dictionary word from each position.
     *
     * @return list<array<string, mixed>>
     */
    public function words(string $text, string $lang, string $targetLang): array
    {
        $found = match ($lang) {
            'en' => $this->englishWords($text),
            'ja' => $this->japaneseWords($text),
            default => [],
        };
        $glue = array_flip(explode(' ', self::GLUE[$lang] ?? ''));
        // "in the bank" keeps its three words; a longer run would drown in them. Japanese particles always go.
        if (count($found) > ($lang === 'ja' ? 1 : 4)) {
            $useful = array_filter($found, fn (array $word): bool => ! isset($glue[mb_strtolower($word['text'])]));
            $found = $useful === [] ? $found : $useful;
        }

        $words = [];
        foreach ($found as $word) {
            $shown = $this->present($word['entry'], $targetLang, $word['text']);
            if ($shown['entries'] !== []) {
                $words[$shown['headword']] ??= ['text' => $word['text']] + $shown;
            }
        }

        return array_values($words);
    }

    /**
     * The whole Japanese word or name around a tapped piece of it: 早苗 inside 高市早苗首相 gives 高市早苗.
     * Never a whole expression: tapping 命 in 命に別状はない means 命. Marking all of it still finds the expression.
     *
     * @return array{text: string, before: int, after: int} characters added on each side (negative: cut)
     */
    public function around(string $before, string $text, string $after): array
    {
        $full = $before.$text.$after;
        [$from, $to] = [mb_strlen($before), mb_strlen($before.$text)];
        $first = $from;
        while ($first > 0 && preg_match('/[\p{Han}\p{Katakana}ー]/u', mb_substr($full, $first - 1, 1)) === 1) {
            $first--;
        }
        $best = null;
        foreach ($this->japaneseMatches(mb_substr($full, $first), $from - $first + 1, expressions: false) as $start => [$length]) {
            [$start, $end] = [$first + $start, $first + $start + $length];
            if (($end >= $to || $start === $from) && $end > $from && ($best === null || $end - $start > $best[1] - $best[0])) {
                $best = [$start, $end];
            }
        }
        // Never shrink what the reader marked: endings such as 発表しましたので stay as they are.
        [$start, $end] = [min($best[0] ?? $from, $from), max($best[1] ?? $to, $to)];

        return ['text' => mb_substr($full, $start, $end - $start), 'before' => $from - $start, 'after' => $end - $to];
    }

    /** @return list<array{text: string, entry: array<string, mixed>}> */
    private function englishWords(string $text): array
    {
        $text = str_replace('’', "'", $text);
        $runs = [];
        foreach ((array) preg_split('/[^\p{L}\p{N}\'\s-]+/u', $text, flags: PREG_SPLIT_NO_EMPTY) as $run) {
            preg_match_all("/[\p{L}\p{N}]+(?:['-][\p{L}\p{N}]+)*/u", $run, $match);
            $runs[] = $match[0];
        }
        $phrases = function (array $run, int $at, int $size): array {
            $tail = mb_strtolower(implode(' ', array_slice($run, $at + 1, $size - 1)));

            return array_map(fn (string $form): string => $form.' '.$tail, self::englishForms(mb_strtolower($run[$at])));
        };
        $all = [];
        foreach ($runs as $run) {
            foreach ($run as $at => $word) {
                array_push($all, ...self::englishForms((string) preg_replace("/'s$/", '', mb_strtolower($word))));
                for ($size = min(self::EN_PHRASE_WORDS, count($run) - $at); $size > 1; $size--) {
                    array_push($all, ...$phrases($run, $at, $size));
                }
            }
        }
        $this->load('en', $all); // one query for the whole selection

        $words = [];
        foreach ($runs as $run) {
            for ($at = 0; $at < count($run); $at += $size) {
                $entry = null;
                for ($size = min(self::EN_PHRASE_WORDS, count($run) - $at); $size > 1; $size--) {
                    foreach ($phrases($run, $at, $size) as $phrase) {
                        $candidate = $this->load('en', [$phrase])[$phrase] ?? [];
                        if (($candidate['entries'] ?? []) !== []) {
                            $entry = $candidate;
                            break 2;
                        }
                    }
                }
                $entry ??= $this->english($run[$at]);
                if ($entry !== null) {
                    $words[] = ['text' => implode(' ', array_slice($run, $at, $size)), 'entry' => $entry];
                }
            }
        }

        return $words;
    }

    /** @return list<array{text: string, entry: array<string, mixed>}> */
    private function japaneseWords(string $text): array
    {
        $matches = $this->japaneseMatches($text);
        $words = [];
        for ($at = 0, $end = mb_strlen($text); $at < $end; $at += $matches[$at][0] ?? 1) {
            if (isset($matches[$at])) {
                $words[] = ['text' => mb_substr($text, $at, $matches[$at][0]), 'entry' => $matches[$at][1]];
            }
        }

        return $words;
    }

    /** @return array<int, array{0: int, 1: array<string, mixed>}> start => [length, entry] of the best word that starts there */
    private function japaneseMatches(string $text, int $starts = PHP_INT_MAX, bool $expressions = true): array
    {
        $chars = mb_str_split($text);
        $prefixes = $ids = [];
        foreach (array_slice($chars, 0, $starts, true) as $start => $char) {
            $prefix = '';
            foreach (array_slice($chars, $start, self::JA_WORD_CHARS) as $next) {
                if (preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}ー々〆ヶ・]/u', $next) !== 1) {
                    break;
                }
                $prefix .= $next;
                // Only a kana ending can be an inflection.
                $forms = preg_match('/\p{Hiragana}$/u', $prefix) === 1 ? JapaneseForms::candidates($prefix) : [$prefix => []];
                $prefixes[$start][mb_strlen($prefix)] = [$prefix, $forms];
                foreach ($forms as $form => $_) {
                    $ids[$form] = true;
                }
            }
        }
        $found = $this->load('ja', array_map(strval(...), array_keys($ids)));

        $words = $names = [];
        foreach ($prefixes as $start => $byLength) {
            foreach (array_reverse($byLength, true) as $length => [$prefix, $forms]) {
                // One kana alone is a particle, unless it is all there is.
                if (! isset($words[$start]) && ($length > 1 || count($chars) === 1 || preg_match('/\p{Han}/u', $prefix) === 1)) {
                    foreach ($forms as $form => $classes) {
                        $entry = $this->usable($found[$form] ?? null, $classes);
                        if ($entry !== null && ($expressions || ! self::isExpression($entry))) {
                            $words[$start] = [$length, $entry];
                            break;
                        }
                    }
                }
                if ($length > 1 && ($found[$prefix]['names'] ?? []) !== [] && preg_match('/^\p{Hiragana}/u', $prefix) !== 1) {
                    $names[$start][] = [$length, $found[$prefix]];
                }
            }
        }
        foreach ($names as $start => $longestFirst) {
            foreach ($longestFirst as [$length, $entry]) {
                $word = $words[$start][0] ?? 0;
                if ($length <= $word) {
                    break;
                }
                // 新大 is a surname, but 新大統領 is "new president": a word that runs past the name wins.
                $crossed = array_filter(range($start + 1, $start + $length - 1), fn (int $at): bool => $at + ($words[$at][0] ?? 0) > $start + $length
                    && preg_match('/^[\p{Han}\p{Katakana}ー]+$/u', mb_substr($text, $at, $words[$at][0])) === 1);
                $sure = $length === count($chars) || array_intersect($entry['names'][0]['types'], ['person', 'station', 'organization', 'company', 'place']) !== []
                    || preg_match('/^(?:さん|くん|ちゃん|氏|様|選手|容疑者|被告|監督|議員)/u', mb_substr($text, $start + $length, 3)) === 1;
                if ($crossed === [] && ($word === 0 || $word === 1 || $sure)) {
                    $words[$start] = [$length, $entry];
                    break;
                }
            }
        }

        return $words;
    }

    /** Several words joined by particles (気になる), going by the first part of speech known. */
    private static function isExpression(array $entry): bool
    {
        $known = array_values(array_filter(array_column($entry['entries'] ?? [], 'pos')));

        return ($known[0] ?? null) === 'phrase' && preg_match('/\p{Hiragana}/u', $entry['word']) === 1;
    }

    /** The entry when it has meanings and its word class allows this inflection; an old spelling (赤信號) leads to the current one. */
    private function usable(?array $entry, array $classes): ?array
    {
        if ($entry === null || ($classes !== [] && array_intersect($classes, $entry['classes'] ?? []) === [])) {
            return null;
        }
        if (($entry['entries'] ?? []) !== []) {
            return $entry;
        }
        foreach (isset($entry['lemmas']) ? $this->load('ja', $entry['lemmas']) : [] as $base) {
            if (($base['entries'] ?? []) !== []) {
                return $base;
            }
        }

        return null;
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
    public static function englishForms(string $word): array
    {
        $forms = [$word];
        if (isset(self::IRREGULAR[$word])) {
            // "said" is also a kind of cloth and "rose" a flower, but in the news they are verbs.
            $forms = in_array($word, ['left', 'shot'], true) ? [$word, self::IRREGULAR[$word]] : [self::IRREGULAR[$word], $word];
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
                $entry = $this->usable($found[$form] ?? null, $classes);
                if ($entry !== null) {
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
        $words = array_values(array_unique($words));
        $missing = array_values(array_filter($words, fn (string $word): bool => ! array_key_exists($lang.':'.$word, $this->loaded)));
        if ($missing !== []) {
            $this->loaded += array_fill_keys(array_map(fn (string $word): string => $lang.':'.$word, $missing), null);
            $cursor = DB::connection('mongodb')->getCollection(self::COLLECTION)->find(
                ['_id' => ['$in' => array_map(fn (string $word): string => $lang.':'.$word, $missing)]],
                ['typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array']],
            );
            foreach ($cursor as $entry) {
                $this->loaded[$lang.':'.$entry['word']] = $entry;
            }
            foreach ($missing as $word) {
                // Phrases such as "central bank", and "which", are in no free dictionary; Japanese words only refine what was imported.
                $entry = $this->loaded[$lang.':'.$word] ?? ($lang === 'en' ? ['lang' => $lang, 'word' => $word] : null);
                if ($entry !== null && isset(self::common($lang)[$word])) {
                    $this->loaded[$lang.':'.$word] = self::withCommon($entry, self::common($lang)[$word]);
                }
            }
        }

        $found = [];
        foreach ($words as $word) {
            if (isset($this->loaded[$lang.':'.$word])) {
                $found[$word] = $this->loaded[$lang.':'.$word];
            }
        }

        return $found;
    }

    /** @return array<string, list<string>> */
    private static function common(string $lang): array
    {
        static $words = null;
        $words ??= require __DIR__.'/common-words.php';

        return $words[$lang] ?? [];
    }

    /** Puts the hand-written Vietnamese meanings first; for Japanese they replace the free list, which knows one reading only. */
    private static function withCommon(array $entry, array $lines): array
    {
        $groups = [];
        foreach ($lines as $line) {
            $parts = explode('|', $line);
            $meanings = array_pop($parts);
            $groups[] = ['pos' => array_pop($parts), 'reading' => $parts[0] ?? null, 'lang' => 'vi', 'source' => null, 'common' => true, 'meanings' => explode('; ', $meanings)];
        }
        $rest = $entry['entries'] ?? [];
        if ($entry['lang'] === 'ja') {
            $rest = array_filter($rest, fn (array $group): bool => $group['lang'] !== 'vi');
        }

        return ['entries' => [...$groups, ...$rest]] + $entry;
    }

    /** @return array<string, mixed> */
    private function present(array $entry, string $targetLang, string $text): array
    {
        $japanese = $entry['lang'] === 'ja';
        $all = array_values(array_filter($entry['entries'] ?? [], fn (array $group): bool => $group['meanings'] !== []));
        $affix = fn (array $group): int => (int) in_array($group['pos'], ['suffix', 'prefix'], true);
        $spoken = array_filter($all, fn (array $group): bool => isset($group['reading']));
        usort($spoken, fn (array $a, array $b): int => [-(int) ($a['common'] ?? 0), $affix($a)] <=> [-(int) ($b['common'] ?? 0), $affix($b)]);

        // Meanings in the reader's language, or in the other one when there are none.
        $inTarget = array_filter($all, fn (array $group): bool => $group['lang'] === $targetLang);
        $groups = $inTarget === [] ? $all : $inTarget;
        if ($japanese && in_array('Bunchaway', array_column($groups, 'source'), true)) {
            $groups = array_filter($groups, fn (array $group): bool => $group['source'] !== 'Wiktionary');
        }
        if ($japanese) {
            usort($groups, fn (array $a, array $b): int => (int) ($b['common'] ?? 0) <=> (int) ($a['common'] ?? 0));
        }

        $reading = $entry['reading'] ?? array_values($groups)[0]['reading'] ?? $spoken[0]['reading'] ?? null;
        $rows = $sources = [];
        foreach ($groups as $group) {
            $pos = $group['pos'] ?: ($japanese ? ($spoken[0]['pos'] ?? $all[1]['pos'] ?? '') : '');
            $rows[$pos.'|'.($group['reading'] ?? $reading)][] = $group;
            $sources[] = $group['source'];
        }
        // "stayed" and "staying" are verbs, so the verb meanings come first.
        if (! $japanese && (isset(self::IRREGULAR[mb_strtolower($text)]) || preg_match('/(?:ed|ing)$/i', $text) === 1) && mb_strtolower($text) !== mb_strtolower($entry['word'])) {
            uksort($rows, fn (string $a, string $b): int => (int) str_starts_with($b, 'verb|') <=> (int) str_starts_with($a, 'verb|'));
        }

        $entries = [];
        foreach (array_slice($rows, 0, self::MAX_GROUPS, true) as $key => $same) {
            [$pos, $rowReading] = explode('|', $key, 2);
            $entries[] = [
                'part_of_speech' => isset(self::LABELS[$pos]) ? __(self::LABELS[$pos]) : null,
                'reading' => $rowReading !== (string) $reading && $rowReading !== '' ? $rowReading : null,
                'lang' => $same[0]['lang'],
                'meanings' => self::mixMeanings($same),
            ];
        }
        if (($entry['names'] ?? []) !== []) {
            [$entries, $reading, $sources] = $this->withNames($entry, $entries, $reading, $sources, $targetLang);
        }

        return [
            'mode' => 'word',
            'headword' => $entry['headword'] ?? $entry['word'],
            'reading' => $reading,
            'entries' => $entries,
            'sources' => array_values(array_unique(array_filter($sources))),
        ];
    }

    /** Words spelled alike take turns, so "stay" shows more than the ropes of a ship. */
    private static function mixMeanings(array $groups): array
    {
        $lists = array_column($groups, 'meanings');
        $mixed = [];
        for ($i = 0; $i < max(array_map(count(...), $lists)); $i++) {
            foreach ($groups as $g => $group) {
                // Hand-written meanings stay together at the top.
                if ($i === 0 && $group['source'] === null) {
                    array_push($mixed, ...$lists[$g]);
                } elseif (isset($lists[$g][$i])) {
                    $mixed[] = $lists[$g][$i];
                }
            }
        }

        $unique = [];
        foreach ($mixed as $meaning) {
            $unique[mb_strtolower(rtrim($meaning, '. '))] ??= $meaning;
        }

        return array_slice(array_values($unique), 0, self::MAX_MEANINGS);
    }

    /** A name gets one row per reading, the usual one first; a plain word that is also a name gets one row more. */
    private function withNames(array $entry, array $entries, ?string $reading, array $sources, string $targetLang): array
    {
        $names = $entry['names'];
        $isWord = $entries !== [];
        // 桜 is also a surname, read the same: nothing to add. トランプ (playing cards) or a name read differently is worth a row.
        if ($isWord && $names[0]['reading'] !== null && $entries[0]['part_of_speech'] !== __(self::LABELS['name'])
            && ($names[0]['reading'] === $reading || $names[0]['votes'] < 20)) {
            return [$entries, $reading, $sources];
        }
        $reading ??= $names[0]['reading'];
        foreach (array_slice($names, 0, $isWord ? 1 : 4) as $name) {
            $types = array_filter(array_map(fn (string $type): ?string => self::NAME_TYPES[$type] ?? null, $name['types']));
            $types = array_map(fn (string $type): string => __($type), array_slice(array_values($types), 0, 2));
            // The notes in brackets are English ("prime minister of Japan").
            $latin = $targetLang === 'en' ? $name['latin'] : trim((string) preg_replace('/\s*\(.*$/', '', $name['latin']));
            $row = [
                'part_of_speech' => __(self::LABELS['name']),
                'reading' => $name['reading'] !== $reading ? $name['reading'] : null,
                'lang' => 'ja-Latn',
                'meanings' => [$latin.($types === [] ? '' : ' ('.implode(', ', $types).')')],
            ];
            $last = array_key_last($entries);
            if ($last !== null && [$entries[$last]['part_of_speech'], $entries[$last]['reading']] === [$row['part_of_speech'], $row['reading']]) {
                $entries[$last]['meanings'][] = $row['meanings'][0];
            } else {
                $entries[] = $row;
            }
        }

        return [$entries, $reading, [...$sources, 'JMnedict']];
    }
}
