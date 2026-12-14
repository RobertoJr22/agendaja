<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Filtro de conteúdo para adultos (+18) e palavrões, em todo o texto que as pessoas escrevem.
 * É de propósito apertado: apanha disfarces como «p0rn0», «p.u.t.a», «caraaalho» ou «F0D4».
 * Palavras com outro sentido comum (ex.: «puto», «bicha», «nude», «acompanhante», «gozar as férias», «pelada») ficam de fora.
 */
class ContentFilter
{
    public const MESSAGE = 'Este texto tem palavras impróprias. O AgendaJá não permite conteúdo para adultos nem palavrões.';

    /** Palavras inteiras (sem acentos). */
    private const WORDS = [
        // Português
        'puta', 'putas', 'putinha', 'putona', 'putaria', 'puteiro', 'caralho', 'caralhos', 'crl', 'krl', 'foda', 'fodas', 'fodase',
        'fdp', 'pqp', 'vsf', 'tnc', 'porra', 'merda', 'cona', 'conas', 'buceta', 'boceta', 'xoxota', 'xereca', 'piroca', 'cu', 'cus',
        'viado', 'arrombado', 'arrombada', 'cuzao', 'punheta', 'siririca', 'boquete', 'tesao', 'tesuda', 'tesudo', 'safada', 'safado',
        'nudes', 'nudez', 'sexo', 'erotico', 'erotica', 'eroticos', 'eroticas', 'prostituta',
        'prostituto', 'prostituicao', 'mamada', 'transar', 'transa', 'pornografia', 'porno', 'pornos',
        // Inglês, que também se usa
        'porn', 'porno', 'xxx', 'nsfw', 'hentai', 'milf', 'fuck', 'fucking', 'fucker', 'shit', 'bitch', 'pussy', 'dick', 'cock', 'boobs',
        'tits', 'sexy', 'nude', 'nudes', 'escort', 'onlyfans', 'camgirl', 'sexting', 'blowjob', 'horny', 'slut', 'whore',
    ];

    /** Começos de palavra (apanham as variações). */
    private const STEMS = [
        'pornogr', 'caralh', 'foder', 'fodid', 'fodend', 'putari', 'putinh', 'punhet', 'masturb', 'orgasm', 'boquet', 'prostitu',
        'buceti', 'bocet', 'xoxot', 'xerec', 'piroc', 'siriric', 'arromb', 'transand', 'fuck', 'pornh',
    ];

    /** Juntando tudo (para «only fans», «x v i d e o s»…). */
    private const JOINED = ['onlyfans', 'xvideos', 'pornhub', 'xhamster', 'redtube', 'brazzers', 'chaturbate'];

    /** Palavras desta lista que, sem acento, se confundem com coisas normais (ex.: «nude» é cor de unhas). */
    private const SAFE = ['nude'];

    public static function isClean(?string $text): bool
    {
        return self::find($text) === null;
    }

    /** A primeira coisa imprópria encontrada (para os testes e o registo), ou null. */
    public static function find(?string $text): ?string
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        if (str_contains($text, '🔞')) {
            return '🔞';
        }

        $plain = self::normalize($text);
        $tokens = preg_split('/[^a-z]+/', $plain, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // Letras soltas seguidas («p u t a», «p.u.t.a») contam como uma palavra.
        $joined = [];
        $run = '';
        foreach ($tokens as $t) {
            if (strlen($t) === 1) {
                $run .= $t;

                continue;
            }
            if (strlen($run) > 1) {
                $joined[] = $run;
            }
            $run = '';
        }
        if (strlen($run) > 1) {
            $joined[] = $run;
        }

        $words = array_diff(self::WORDS, self::SAFE);
        // Versões sem letras repetidas, só as que continuam a ser palavras (≥ 3 letras): «xxx» → «x» não conta.
        $squeezed = array_values(array_filter(array_map([self::class, 'squeeze'], $words), fn ($w) => strlen($w) >= 3));

        foreach (array_merge($tokens, $joined) as $token) {
            if (str_contains($token, 'xxx')) {
                return 'xxx';
            }
            foreach ([$token, self::squeeze($token)] as $t) {
                if (in_array($t, $words, true) || (strlen($t) >= 3 && in_array($t, $squeezed, true))) {
                    return $t;
                }
                foreach (self::STEMS as $stem) {
                    if (str_starts_with($t, $stem) || str_starts_with($t, self::squeeze($stem))) {
                        return $t;
                    }
                }
            }
        }

        $compact = preg_replace('/[^a-z]+/', '', $plain);
        foreach (self::JOINED as $site) {
            if (str_contains($compact, $site)) {
                return $site;
            }
        }

        return null;
    }

    /** Minúsculas, sem acentos e com os números-letra trocados (0→o, 4→a, 3→e…). */
    private static function normalize(string $text): string
    {
        $text = Str::ascii(mb_strtolower($text, 'UTF-8'));

        return strtr($text, ['0' => 'o', '1' => 'i', '3' => 'e', '4' => 'a', '5' => 's', '7' => 't', '@' => 'a', '$' => 's', '!' => 'i', '|' => 'i']);
    }

    /** Letras repetidas contam como uma («caraaalho» = «caralho», «porra» = «pora»). */
    private static function squeeze(string $word): string
    {
        return preg_replace('/(.)\1+/', '$1', $word);
    }
}
