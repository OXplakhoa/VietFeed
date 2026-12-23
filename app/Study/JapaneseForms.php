<?php

namespace App\Study;

/** Turns an inflected Japanese word (食べました, 発表された) into the dictionary forms it may come from. */
final class JapaneseForms
{
    private const MAX_STEPS = 6;

    private const MAX_FORMS = 80;

    /** Godan rows: dictionary ending => [a-stem, i-stem, e-stem, o-stem, past endings without た/だ]. */
    private const GODAN = [
        'う' => ['わ', 'い', 'え', 'お', 'った'], 'つ' => ['た', 'ち', 'て', 'と', 'った'], 'る' => ['ら', 'り', 'れ', 'ろ', 'った'],
        'む' => ['ま', 'み', 'め', 'も', 'んだ'], 'ぶ' => ['ば', 'び', 'べ', 'ぼ', 'んだ'], 'ぬ' => ['な', 'に', 'ね', 'の', 'んだ'],
        'く' => ['か', 'き', 'け', 'こ', 'いた'], 'ぐ' => ['が', 'ぎ', 'げ', 'ご', 'いだ'], 'す' => ['さ', 'し', 'せ', 'そ', 'した'],
    ];

    /** Everyday kana forms that also look like another word: した is not 下, なった is not なう. */
    private const USUAL = [
        'した' => 'する', 'して' => 'する', 'なった' => 'なる', 'なって' => 'なる', 'あった' => 'ある', 'あって' => 'ある',
        'いた' => 'いる', 'いて' => 'いる', 'きた' => 'くる', 'きて' => 'くる', 'きました' => 'くる', 'でした' => 'です',
        'とった' => 'とる', 'とって' => 'とる', 'わかった' => 'わかる', 'わかって' => 'わかる', 'できた' => 'できる',
    ];

    /** @var array<string, list<array{0: string, 1: string, 2: string}>>|null last character => [ending, replacement, word class] */
    private static ?array $rules = null;

    /**
     * @return array<string, list<string>> form => word classes it may have (v1, v5, vs, vk, adj-i), empty for the word itself
     *                                     and for USUAL forms; best guess first
     */
    public static function candidates(string $word): array
    {
        $forms = isset(self::USUAL[$word]) ? [self::USUAL[$word] => [], $word => []] : [$word => []];
        $queue = [[$word, 0]];
        while ($queue !== [] && count($forms) < self::MAX_FORMS) {
            [$form, $steps] = array_shift($queue);
            if ($steps >= self::MAX_STEPS) {
                continue;
            }
            if (isset(self::USUAL[$form])) {
                $forms[self::USUAL[$form]] ??= [];
            }
            foreach (self::rules()[mb_substr($form, -1)] ?? [] as [$ending, $replacement, $class]) {
                // A bare ending (ました) is no word, but a whole irregular form (来た => 来る) is.
                if (! str_ends_with($form, $ending) || ($form === $ending && mb_strlen($replacement) === 1)) {
                    continue;
                }
                $base = substr($form, 0, -strlen($ending)).$replacement;
                if (! array_key_exists($base, $forms)) {
                    $queue[] = [$base, $steps + 1];
                    $forms[$base] = [$class];
                } elseif ($forms[$base] !== []) {
                    $forms[$base][] = $class;
                }
            }
            // Nouns that take する are listed without it: 発表する => 発表.
            if (str_ends_with($form, 'する') && $form !== 'する') {
                $forms[substr($form, 0, -strlen('する'))] ??= ['vs'];
            }
        }

        return $forms;
    }

    private static function rules(): array
    {
        if (self::$rules !== null) {
            return self::$rules;
        }

        $polite = ['ます', 'ました', 'ません', 'ませんでした', 'ましょう', 'まして', 'たい', 'ながら', 'なさい', 'そう', 'すぎる'];
        $negative = ['ない', 'なかった', 'なく', 'なくて', 'なければ', 'ず', 'ぬ'];
        $past = ['た', 'て', 'たら', 'たり'];
        $rules = [];
        $add = function (string $stem, array $endings, string $base, string $class) use (&$rules): void {
            foreach ($endings as $ending) {
                $rules[] = [$stem.$ending, $base, $class];
            }
        };

        $add('', [...$polite, ...$negative, ...$past, 'られる', 'させる', 'れば', 'よう'], 'る', 'v1');
        foreach (self::GODAN as $u => [$a, $i, $e, $o, $ta]) {
            $add($a, [...$negative, 'れる', 'せる'], $u, 'v5');
            $add($i, ['', ...$polite], $u, 'v5'); // the bare stem joins clauses: 見つかり、救助された
            $add($e, ['ば', 'る'], $u, 'v5');
            $add($o, ['う'], $u, 'v5');
            $voiced = str_ends_with($ta, 'だ');
            $add(mb_substr($ta, 0, 1), $voiced ? ['だ', 'で', 'だら', 'だり'] : $past, $u, 'v5');
        }
        $add('行っ', $past, '行く', 'v5');
        $add('し', [...$polite, ...$negative, ...$past, 'よう'], 'する', 'vs');
        $add('', ['される', 'させる', 'できる', 'すれば'], 'する', 'vs');
        foreach (['来' => '来る', 'き' => 'くる', 'こ' => 'くる'] as $stem => $base) {
            $add($stem, [...$polite, ...$negative, ...$past, 'られる', 'よう'], $base, 'vk');
        }
        $add('', ['かった', 'くない', 'くなかった', 'くて', 'く', 'ければ', 'さ', 'そう'], 'い', 'adj-i');
        foreach (['て', 'で'] as $te) {
            $add($te, ['いる', 'る', 'おく', 'しまう', 'くる', 'いく', 'ある', 'もらう', 'くれる'], $te, 'te');
        }

        self::$rules = [];
        foreach ($rules as $rule) {
            self::$rules[mb_substr($rule[0], -1)][] = $rule;
        }

        return self::$rules;
    }
}
