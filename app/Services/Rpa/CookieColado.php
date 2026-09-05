<?php

namespace App\Services\Rpa;

/**
 * Extrai o cabeçalho `Cookie` de qualquer coisa que um humano consiga copiar do navegador.
 *
 * 🔴 Existe porque a instrução "copie o cabeçalho Cookie do DevTools" falhou na primeira tentativa
 * real (2026-08-19): o que veio colado foram os headers de RESPOSTA de um arquivo de CDN de
 * terceiro (`securiti.ai`), que não carrega cookie nenhum. Instrução que depende de a pessoa
 * escolher a requisição certa e a seção certa do painel é instrução que vai falhar — então o
 * comando passa a aceitar o que o navegador oferece copiar de verdade:
 *
 *   1. "Copy as cURL" (o botão direito do DevTools) — `-H 'cookie: …'` ou `-b '…'`
 *   2. o bloco de headers colado inteiro — acha a linha `cookie:` no meio do ruído
 *   3. o valor puro `nome=valor; nome2=valor2`
 *
 * E recusa explicitamente o caso que já aconteceu, com a explicação do que fazer — em vez de
 * mandar um cookie inútil para o portal e devolver "sessão expirada", que não ensina nada.
 */
class CookieColado
{
    /** Cookies que sozinhos não são sessão: se só vier isso, a pessoa pegou a requisição errada. */
    private const IRRELEVANTES = ['_ga', '_gid', '_gat', '_fbp', '_clck', '_clsk', 'OptanonConsent', 'OptanonAlertBoxClosed'];

    /**
     * @return array{cookie: ?string, erro: ?string}
     */
    public static function extrair(string $bruto): array
    {
        $texto = self::desescaparWindows(trim($bruto));

        if ($texto === '') {
            return ['cookie' => null, 'erro' => 'Nada foi colado.'];
        }

        $cookie = self::deCurl($texto) ?? self::deBlocoDeHeaders($texto) ?? self::deValorPuro($texto);

        if ($cookie === null) {
            return [
                'cookie' => null,
                'erro' => self::pareceRespostaDeCdn($texto)
                    ? 'Isso são os cabeçalhos de RESPOSTA de um arquivo de terceiro (CDN), que não '
                        .'carrega cookie. Escolha uma requisição cujo domínio seja `ridigital.org.br` '
                        .'e copie com o botão direito → Copy → Copy as cURL.'
                    : 'Não encontrei nenhum cookie no que foi colado. O jeito mais seguro é botão '
                        .'direito na requisição → Copy → Copy as cURL, e colar tudo aqui.',
            ];
        }

        $nomes = self::nomes($cookie);

        if ($nomes === []) {
            return ['cookie' => null, 'erro' => 'Achei um cabeçalho de cookie, mas sem nenhum par `nome=valor`.'];
        }

        // Só analytics/consentimento significa requisição errada — e falhar aqui é MUITO melhor que
        // falhar contra o portal, porque aqui dá para dizer o que fazer.
        if (array_diff($nomes, self::IRRELEVANTES) === []) {
            return [
                'cookie' => null,
                'erro' => 'Vieram só cookies de analytics/consentimento ('.implode(', ', $nomes).'). '
                    .'Falta o cookie de sessão do portal — pegue uma requisição para `ridigital.org.br` '
                    .'feita DEPOIS de você logar.',
            ];
        }

        return ['cookie' => $cookie, 'erro' => null];
    }

    /** @return list<string> */
    public static function nomes(string $cookie): array
    {
        return collect(explode(';', $cookie))
            ->map(fn ($p) => trim(explode('=', trim($p), 2)[0] ?? ''))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * O "Copy as cURL (cmd)" do Windows escapa com `^`: `^"` por aspas, `^%^` por `%`, `^&` por `&`
     * e `\^"` por aspas literais dentro do valor. Sem desfazer isso, o cookie chega corrompido —
     * `%2f` viraria `^%^2f` e a sessão não abriria.
     *
     * Some com todos os `^` (que é o caractere de escape do cmd e nunca faz parte de um cookie) e o
     * texto vira o formato bash normal, com `\"` para aspas literais.
     */
    private static function desescaparWindows(string $t): string
    {
        return str_contains($t, '^"') ? str_replace('^', '', $t) : $t;
    }

    private static function deCurl(string $t): ?string
    {
        // `-H 'cookie: …'` / `-H "Cookie: …"` / `-b '…'`. Os padrões toleram aspas ESCAPADAS
        // dentro do valor (`\"`), que aparecem de verdade: o `GCILB` do ONR vem entre aspas.
        if (preg_match('/-H\s+\'\s*cookie\s*:\s*((?:[^\'\\\\]|\\\\.)*)\'/is', $t, $m)
            || preg_match('/-H\s+"\s*cookie\s*:\s*((?:[^"\\\\]|\\\\.)*)"/is', $t, $m)) {
            return self::limpar($m[1]);
        }

        if (preg_match('/(?:^|\s)-b\s+\'((?:[^\'\\\\]|\\\\.)*)\'/is', $t, $m)
            || preg_match('/(?:^|\s)-b\s+"((?:[^"\\\\]|\\\\.)*)"/is', $t, $m)) {
            return self::limpar($m[1]);
        }

        return null;
    }

    /** Desfaz o escape de aspas que sobrou do formato do navegador. */
    private static function limpar(string $v): string
    {
        return trim(str_replace(['\\"', "\\'"], ['"', "'"], $v));
    }

    private static function deBlocoDeHeaders(string $t): ?string
    {
        // Uma linha `cookie: valor`, ou o rótulo `cookie` sozinho e o valor na linha seguinte —
        // que é como o painel do Chrome quebra headers longos ao copiar.
        $linhas = preg_split('/\R/', $t) ?: [];

        foreach ($linhas as $i => $linha) {
            if (preg_match('/^\s*cookie\s*:\s*(.+)$/i', $linha, $m) && trim($m[1]) !== '') {
                return trim($m[1]);
            }

            if (preg_match('/^\s*cookie\s*:?\s*$/i', $linha)) {
                $proxima = trim($linhas[$i + 1] ?? '');
                if ($proxima !== '' && str_contains($proxima, '=')) {
                    return $proxima;
                }
            }
        }

        return null;
    }

    private static function deValorPuro(string $t): ?string
    {
        // Uma linha só, com pares — o caso de quem copiou exatamente o valor.
        if (str_contains($t, "\n") || ! str_contains($t, '=')) {
            return null;
        }

        return trim(preg_replace('/^\s*cookie\s*:\s*/i', '', $t));
    }

    private static function pareceRespostaDeCdn(string $t): bool
    {
        return (bool) preg_match('/\b(x-amz-|cloudfront|AmazonS3|x-cache|content-security-policy)\b/i', $t);
    }
}
