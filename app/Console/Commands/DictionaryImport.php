<?php

namespace App\Console\Commands;

use App\Study\OfflineDictionary;
use Generator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use MongoDB\Collection;
use PDO;
use RuntimeException;

/**
 * Loads the free dictionaries behind word lookup. All files are CC BY-SA:
 *   Vietnamese Wiktionary  https://kaikki.org/dictionary/downloads/vi/vi-extract.jsonl.gz
 *   JMdict (EDRDG)         http://ftp.edrdg.org/pub/Nihongo/JMdict_e.gz
 *   JMnedict (EDRDG)       http://ftp.edrdg.org/pub/Nihongo/JMnedict.xml.gz (Japanese names and places)
 *   Bunchaway              https://github.com/bunchaway/tu-dien-nhat-viet, final.csv (Japanese to Vietnamese)
 *   Skypedia               https://github.com/skypediacode/english-vietnamese-dictionary, dictionary_en_vi.db (phrases and IPA)
 */
final class DictionaryImport extends Command
{
    protected $signature = 'dictionary:import {--wiktionary= : vi-extract.jsonl.gz} {--jmdict= : JMdict_e.gz}
        {--jmnedict= : JMnedict.xml.gz} {--bunchaway= : final.csv} {--skypedia= : dictionary_en_vi.db}';

    protected $description = 'Import the offline dictionaries used by word lookup';

    private const BATCH = 2000;

    private const MAX_ENTRIES = 16;

    private const MAX_NAMES = 6;

    private const MAX_MEANING_CHARS = 200;

    /** Glosses that only point to another word: "Quá khứ và phân từ quá khứ của sentence". */
    private const FORM_OF = '/^(?:động từ (?:chia|quá khứ)|(?:quá khứ|phân từ|hiện tại|số nhiều|so sánh|dạng|cách viết))[^;:]* của ([\p{L}\'’ -]+)\.?$/iu';

    private const JMDICT_POS = [
        'n' => 'noun', 'v' => 'verb', 'adj' => 'adj', 'adv' => 'adv', 'pn' => 'pron', 'conj' => 'conj', 'int' => 'intj',
        'num' => 'num', 'prt' => 'particle', 'exp' => 'phrase', 'pref' => 'prefix', 'suf' => 'suffix',
    ];

    private const SKYPEDIA_POS = [
        'N' => 'noun', 'V' => 'verb', 'A' => 'adj', 'D' => 'adv', 'E' => 'prep', 'P' => 'pron', 'C' => 'conj', 'idiom' => 'phrase',
        'phrase' => 'phrase', 'name' => 'name', 'noun' => 'noun', 'verb' => 'verb', 'adj' => 'adj', 'adv' => 'adv', 'abbrev' => 'abbrev',
    ];

    private array $batch = [];

    public function handle(): int
    {
        $files = [];
        foreach (['wiktionary' => true, 'jmdict' => true, 'jmnedict' => false, 'bunchaway' => false, 'skypedia' => false] as $name => $required) {
            $files[$name] = (string) $this->option($name);
            if (($required || $files[$name] !== '') && ! is_file($files[$name])) {
                $this->error("--{$name} must be the path of the downloaded file.");

                return self::FAILURE;
            }
        }

        // Build beside the live collection and swap at the end, so lookups never see half a dictionary.
        $database = DB::connection('mongodb')->getMongoDB();
        $staging = $database->selectCollection(OfflineDictionary::COLLECTION.'_import');
        $staging->drop();
        // Entries keep this order, so the Vietnamese meanings come before the English ones.
        foreach (['bunchaway', 'wiktionary', 'jmdict', 'jmnedict'] as $name) {
            foreach ($files[$name] === '' ? [] : $this->{$name}($files[$name]) as $write) {
                $this->write($staging, $write);
            }
        }
        $this->flush($staging);
        if ($files['skypedia'] !== '') {
            $this->skypedia($staging, $files['skypedia']);
        }

        $counts = array_map(fn (string $lang): int => $staging->countDocuments(['lang' => $lang]), ['en' => 'en', 'ja' => 'ja']);
        if (min($counts) === 0) {
            $this->error('A file had no usable entries; the current dictionary was kept.');

            return self::FAILURE;
        }
        $staging->rename(OfflineDictionary::COLLECTION, null, ['dropTarget' => true]);
        $this->info("Imported {$counts['en']} English and {$counts['ja']} Japanese words");

        return self::SUCCESS;
    }

    private function wiktionary(string $path): Generator
    {
        foreach ($this->lines($path) as $line) {
            $row = json_decode($line, true);
            $lang = $row['lang_code'] ?? null;
            $word = $row['word'] ?? '';
            $pos = $row['pos'] ?? '';
            if (! in_array($lang, ['en', 'ja'], true) || $word === '' || in_array($pos, ['romanization', 'character'], true)
                || ($lang === 'ja' && preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}]/u', $word) !== 1)) {
                continue;
            }

            $meanings = [];
            $lemma = null;
            foreach ($row['senses'] ?? [] as $sense) {
                $gloss = $this->clean((string) (array_slice($sense['glosses'] ?? [], -1)[0] ?? ''));
                $target = $sense['form_of'][0]['word'] ?? (preg_match(self::FORM_OF, $gloss, $match) === 1 ? $match[1] : null);
                if ($target !== null) {
                    $lemma ??= mb_strtolower(trim($target));
                } elseif ($gloss !== '') {
                    $meanings[] = $gloss;
                }
            }
            if ($meanings === [] && $lemma === null) {
                continue;
            }

            $set = [];
            $entry = ['pos' => $pos, 'lang' => 'vi', 'source' => 'Wiktionary', 'meanings' => $meanings];
            if ($lang === 'en') {
                if ($word !== mb_strtolower($word)) {
                    $entry['word'] = $word; // US and us share one document
                }
                foreach ($row['sounds'] ?? [] as $sound) {
                    // Some old entries hold American respelling (/stŏp/, /kärd/) in the IPA field.
                    if (is_string($sound['ipa'] ?? null) && preg_match('/[āēīōūăĕĭŏŭä]/u', $sound['ipa']) !== 1) {
                        $set['reading'] = '/'.trim($sound['ipa'], '/[] ').'/';
                        break;
                    }
                }
            } else {
                foreach ($row['forms'] ?? [] as $form) {
                    if (isset($form['ruby']) && ($form['form'] ?? '') === $word) {
                        $entry['reading'] = $this->rubyReading($word, $form['ruby']);
                        break;
                    }
                }
            }
            $lemmas = $lemma !== null && $lemma !== mb_strtolower($word) ? ['lemmas' => [$lemma]] : [];
            yield [$lang, $lang === 'en' ? mb_strtolower($word) : $word, $word, $set, $meanings === [] ? null : $entry, $lemmas];
        }
    }

    /** One Vietnamese gloss per written form, senses numbered "1. …", no readings. */
    private function bunchaway(string $path): Generator
    {
        $file = fopen($path, 'rb') ?: throw new RuntimeException('Cannot open '.$path);
        try {
            while (($row = fgetcsv($file, escape: '')) !== false) {
                [$word, $text] = [(string) preg_replace('/^\x{FEFF}|\s+$/u', '', (string) $row[0]), (string) ($row[1] ?? '')];
                $meanings = array_values(array_filter(array_map($this->clean(...), (array) preg_split('/(?:^|\R)\s*\d+\.\s+|\R/u', $text))));
                if ($word !== '' && $meanings !== []) {
                    yield ['ja', $word, $word, [], ['pos' => '', 'lang' => 'vi', 'source' => 'Bunchaway', 'meanings' => $meanings], []];
                }
            }
        } finally {
            fclose($file);
        }
    }

    /**
     * Fills the gaps of the Vietnamese Wiktionary only: phrases, missing words and IPA. Inflected forms are left out
     * ("said" is listed as a kind of cloth there), because lookup already leads from them to the base word.
     */
    private function skypedia(Collection $staging, string $path): void
    {
        $db = new PDO('sqlite:'.$path, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY]);
        $known = [];
        foreach ($staging->find(['lang' => 'en'], ['projection' => ['word' => 1, 'reading' => 1]]) as $doc) {
            $known[$doc['word']] = isset($doc['reading']);
        }
        // Read once: the file has no index on word_id, so asking per word would scan the whole table every time.
        $sounds = $db->query('SELECT word_id, ipa FROM pronunciations ORDER BY id DESC')->fetchAll(PDO::FETCH_KEY_PAIR);
        $rows = $db->query('SELECT w.id, w.word, d.pos, d.definition FROM words w JOIN word_definitions x ON x.word_id = w.id JOIN definitions d ON d.id = x.definition_id ORDER BY w.id, x.id', PDO::FETCH_ASSOC);
        $word = null;
        $save = function (?array $word) use ($staging, $known): void {
            if ($word === null) {
                return;
            }
            $key = mb_strtolower($word['word']);
            $bases = array_filter(OfflineDictionary::englishForms($key), fn (string $form): bool => $form !== $key && isset($known[$form]));
            if (! isset($known[$key]) && ($bases === [] || str_contains($key, ' '))) {
                foreach ($word['groups'] as $pos => $meanings) {
                    $this->write($staging, ['en', $key, $word['word'], $word['ipa'], ['pos' => $pos, 'lang' => 'vi', 'source' => 'Skypedia', 'meanings' => $meanings]
                        + ($key === $word['word'] ? [] : ['word' => $word['word']]), []]);
                }
            } elseif (($known[$key] ?? true) === false && $word['ipa'] !== []) {
                $this->write($staging, ['en', $key, $word['word'], $word['ipa'], null, []]);
            }
        };
        foreach ($rows as $row) {
            if ($row['id'] !== ($word['id'] ?? null)) {
                $save($word);
                $ipa = trim((string) ($sounds[$row['id']] ?? ''), '/[] ');
                $word = ['id' => $row['id'], 'word' => trim($row['word']), 'groups' => [], 'ipa' => $ipa === '' ? [] : ['reading' => '/'.$ipa.'/']];
            }
            $word['groups'][self::SKYPEDIA_POS[$row['pos']] ?? ''][] = $this->clean($row['definition']);
        }
        $save($word);
        $this->flush($staging);
    }

    /**
     * Names and places. A name may have a dozen readings and the file does not say which is usual, so each one gets a vote
     * from every longer name that contains it with that reading: 大谷翔平 (おおたにしょうへい) speaks for 大谷 = おおたに.
     */
    private function jmnedict(string $path): Generator
    {
        $votes = [];
        foreach ($this->names($path) as [$word, $reading, $types]) {
            if ($word !== $reading && mb_strlen($word) <= 4) {
                $votes[$word.'|'.$reading] = 0;
            }
        }
        foreach ($this->names($path) as [$word, $reading, $types]) {
            $length = mb_strlen($word);
            if ($word === $reading || $length < 3 || array_intersect($types, ['person', 'station', 'place', 'organization', 'company']) === []) {
                continue;
            }
            $kana = mb_strlen($reading);
            for ($cut = 1; $cut < $length; $cut++) {
                [$start, $end] = [mb_substr($word, 0, $cut), mb_substr($word, $cut)];
                for ($at = 1; $at < $kana; $at++) {
                    foreach ([$start.'|'.mb_substr($reading, 0, $at), $end.'|'.mb_substr($reading, $at)] as $pair) {
                        if (isset($votes[$pair])) {
                            $votes[$pair]++;
                        }
                    }
                }
            }
        }
        foreach ($this->names($path) as [$word, $reading, $types, $latin]) {
            yield ['ja', $word, $word, [], null, [], [
                'reading' => $word === $reading ? null : $reading, 'types' => $types, 'latin' => $latin,
                'votes' => ($votes[$word.'|'.$reading] ?? 0) + count($types) - 1,
            ]];
        }
    }

    /** @return Generator<array{0: string, 1: string, 2: list<string>, 3: string}> word, reading, types, Latin spelling */
    private function names(string $path): Generator
    {
        $entry = null;
        foreach ($this->lines($path) as $line) {
            if (str_starts_with($line, '<entry>')) {
                $entry = ['keb' => [], 'reb' => [], 'name_type' => [], 'trans_det' => []];
            } elseif ($entry !== null && str_starts_with($line, '</entry>')) {
                // Kana names without kanji are kept only in katakana (トランプ): hiragana ones would shadow plain words.
                $words = $entry['keb'] ?: array_filter($entry['reb'], fn (string $word): bool => preg_match('/^[\p{Katakana}ー・＝]{2,}$/u', $word) === 1);
                foreach ($entry['reb'] === [] ? [] : $words as $word) {
                    yield [$word, $entry['reb'][0], array_values(array_unique($entry['name_type'])), $this->clean($entry['trans_det'][0] ?? '')];
                }
                $entry = null;
            } elseif ($entry !== null && preg_match('#^<(keb|reb|name_type|trans_det)>(.*)</#u', $line, $match) === 1) {
                $entry[$match[1]][] = trim(html_entity_decode($match[2], ENT_QUOTES | ENT_XML1), '&;');
            }
        }
    }

    /** JMdict puts one element on each line, so it is read line by line instead of loading 60 MB of XML. */
    private function jmdict(string $path): Generator
    {
        $entry = null;
        foreach ($this->lines($path) as $line) {
            if (str_starts_with($line, '<entry>')) {
                $entry = ['keb' => [], 'reb' => [], 'common' => false, 'senses' => [], 'kana' => false];
            } elseif ($entry === null) {
                continue;
            } elseif (str_starts_with($line, '</entry>')) {
                yield from $this->jmdictWrites($entry);
                $entry = null;
            } elseif (str_starts_with($line, '<sense>')) {
                $entry['senses'][] = ['pos' => [], 'gloss' => []];
            } elseif (preg_match('#^<(keb|reb|ke_pri|re_pri|pos|misc|gloss)\b[^>]*>(.*)</#u', $line, $match) === 1) {
                $value = html_entity_decode($match[2], ENT_QUOTES | ENT_XML1);
                $sense = count($entry['senses']) - 1;
                match ($match[1]) {
                    'keb', 'reb' => $entry[$match[1]][] = $value,
                    'ke_pri', 're_pri' => $entry['common'] = $entry['common'] || preg_match('/^(news1|ichi1|spec1|gai1)$/', $value) === 1,
                    'misc' => $entry['kana'] = $entry['kana'] || $value === '&uk;',
                    'pos' => $entry['senses'][$sense]['pos'][] = trim($value, '&;'),
                    'gloss' => $entry['senses'][$sense]['gloss'][] = $value,
                };
            }
        }
    }

    private function jmdictWrites(array $entry): Generator
    {
        $groups = $classes = [];
        $codes = [];
        foreach ($entry['senses'] as $sense) {
            $codes = $sense['pos'] ?: $codes; // an empty list repeats the previous sense's
            foreach ($codes as $code) {
                $class = match (true) {
                    str_starts_with($code, 'v1') => 'v1',
                    str_starts_with($code, 'v5') => 'v5',
                    str_starts_with($code, 'vs') => 'vs',
                    $code === 'vk', $code === 'adj-i' => $code,
                    default => null,
                };
                if ($class !== null) {
                    $classes[$class] = true;
                }
            }
            $pos = $this->jmdictPos($codes[0] ?? '');
            if ($sense['gloss'] !== []) {
                $groups[$pos][] = $this->clean(implode('; ', array_slice($sense['gloss'], 0, 4)));
            }
        }
        if ($entry['reb'] === [] || $groups === []) {
            return;
        }

        $words = $entry['keb'];
        if ($words === [] || $entry['kana'] || $entry['common']) {
            $words = [...$words, ...$entry['reb']];
        }
        foreach (array_unique($words) as $word) {
            foreach ($groups as $pos => $meanings) {
                yield ['ja', $word, $word, [], [
                    'pos' => $pos, 'lang' => 'en', 'source' => 'JMdict', 'meanings' => $meanings,
                    'reading' => $word === $entry['reb'][0] ? null : $entry['reb'][0],
                    // A kanji word read as kana only is a weaker match than a word normally written that way.
                    'common' => $entry['common'] && ($entry['keb'] === [] || $entry['kana'] || in_array($word, $entry['keb'], true)),
                ], $classes === [] ? [] : ['classes' => array_keys($classes)]];
            }
        }
    }

    private function jmdictPos(string $code): string
    {
        $family = explode('-', $code)[0];

        return self::JMDICT_POS[$family] ?? match (true) {
            preg_match('/^v[0-9sktrzin]/', $code) === 1 => 'verb',
            $code === 'ctr' => 'suffix',
            default => '',
        };
    }

    private function rubyReading(string $word, array $ruby): string
    {
        $reading = '';
        foreach ($ruby as [$base, $kana]) {
            $at = strpos($word, $base);
            if ($at === false) {
                break;
            }
            $reading .= substr($word, 0, $at).$kana;
            $word = substr($word, $at + strlen($base));
        }

        return $reading.$word;
    }

    private function clean(string $text): string
    {
        return mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, self::MAX_MEANING_CHARS, '…');
    }

    private function lines(string $path): Generator
    {
        $file = gzopen($path, 'rb') ?: throw new RuntimeException('Cannot open '.$path);
        $bytes = 0;
        try {
            while (($line = gzgets($file)) !== false) {
                $bytes += strlen($line);
                yield rtrim($line, "\r\n");
            }
            // gzgets() ends a half-downloaded file like a complete one; gzip keeps the real size in its last 4 bytes.
            if (unpack('V', (string) file_get_contents($path, offset: max(0, filesize($path) - 4)))[1] !== ($bytes & 0xFFFFFFFF)) {
                throw new RuntimeException($path.' is incomplete. Download it again; the current dictionary was kept.');
            }
        } finally {
            gzclose($file);
        }
    }

    private function write(Collection $collection, array $write): void
    {
        [$lang, $key, $headword, $set, $entry, $lists] = $write;
        $name = $write[6] ?? null;
        $update = ['$setOnInsert' => ['lang' => $lang, 'word' => $key, 'headword' => $headword]];
        if ($set !== []) {
            $update['$set'] = $set;
        }
        if ($entry !== null) {
            $update['$push'] = ['entries' => ['$each' => [$entry], '$slice' => self::MAX_ENTRIES]];
        }
        if ($name !== null) {
            $update['$push'] = ['names' => ['$each' => [$name], '$sort' => ['votes' => -1], '$slice' => self::MAX_NAMES]];
        }
        if ($lists !== []) {
            $update['$addToSet'] = array_map(fn (array $values): array => ['$each' => $values], $lists);
        }
        $this->batch[] = ['updateOne' => [['_id' => $lang.':'.$key], $update, ['upsert' => true]]];
        if (count($this->batch) >= self::BATCH) {
            $this->flush($collection);
        }
    }

    private function flush(Collection $collection): void
    {
        if ($this->batch !== []) {
            $collection->bulkWrite($this->batch);
            $this->batch = [];
        }
    }
}
