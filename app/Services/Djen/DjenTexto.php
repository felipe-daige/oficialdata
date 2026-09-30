<?php

namespace App\Services\Djen;

/** Texto do DJEN: remove conteúdo não textual e preserva os parágrafos da publicação. */
final class DjenTexto
{
    public const TETO = 20000;

    public static function limpar(?string $html): string
    {
        $t = html_entity_decode((string) $html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $t = preg_replace('~<(style|script|head)\b[^>]*>.*?</\1\s*>~is', '', $t) ?? '';
        $t = preg_replace('~<!--.*?-->~s', '', $t) ?? '';
        $t = preg_replace('~</?(?:p|div|li|h[1-6]|tr|section|article)\b[^>]*>|<br\b[^>]*>~i', "\n", $t) ?? '';
        $t = preg_replace('~</(?:td|th)>~i', ' ', $t) ?? '';
        $t = strip_tags($t);

        // Registros antigos perderam as tags style, mas conservaram o CSS no início.
        // Remover apenas regras com seletores e propriedades reconhecíveis, nunca chaves do teor.
        $t = preg_replace('~\A\s*(?:(?:body|#[a-z][\w-]*|\.[a-z][\w-]*)\s*\{\s*(?:padding|margin|font|line-height|max-width|text-align|color|background)[^{}]*\}\s*;?\s*)+~i', '', $t) ?? '';
        // Seções recorrentes também separam cabeçalhos legados que chegaram sem tags.
        $t = preg_replace('/(?<=[^\s])(?=(?:RELATOR(?:A)?|EXEQUENTE|EXECUTADO|REQUERENTE|REQUERIDO|ADVOGADO(?:\(A\))?):)/u', "\n\n", $t) ?? '';
        $t = preg_replace('/[^\S\n]+/u', ' ', $t) ?? '';
        $t = preg_replace('/ *\n[ \n]*/u', "\n\n", $t) ?? '';

        return mb_substr(trim($t), 0, self::TETO);
    }

    /** Organiza somente cabeçalhos reconhecidos; o teor integral continua disponível. */
    public static function apresentar(?string $html): array
    {
        $texto = self::limpar($html);
        $rotulos = 'Relator(?:a|\(a\))?|Agravante|Agravado|Agravada|Apelante|Apelado|Apelada|Exequente|Executado|Executada|Requerente|Requerido|Requerida|Interessado|Interessada|Advogado(?:a|\(a\))?|Advogada';
        $campos = [];
        $titulo = '';
        $corpo = $texto;

        // Sem uma fronteira explícita entre cabeçalho e decisão, não adivinhar onde acaba um nome.
        if (preg_match('/(?:^|\s)(Pelo exposto|Ante o exposto|Diante do exposto|Vistos(?:[.,:]| os autos)|Trata-se|DECISÃO\b|DESPACHO\b|ACÓRDÃO\b)/u', $texto, $inicio, PREG_OFFSET_CAPTURE)
            && $inicio[1][1] > 0 && $inicio[1][1] < 4000) {
            $cabecalho = substr($texto, 0, $inicio[1][1]);
            if (preg_match_all('/(?<![\p{L}])('.$rotulos.')\s*:/iu', $cabecalho, $matches, PREG_OFFSET_CAPTURE)) {
                $titulo = trim(substr($cabecalho, 0, $matches[0][0][1]));
                foreach ($matches[0] as $i => $match) {
                    $de = $match[1] + strlen($match[0]);
                    $ate = $matches[0][$i + 1][1] ?? strlen($cabecalho);
                    $campos[] = ['rotulo' => $matches[1][$i][0], 'valor' => trim(substr($cabecalho, $de, $ate - $de))];
                }
                $corpo = trim(substr($texto, $inicio[1][1]));
            }
        }

        if ($campos === [] && ($estrutura = self::separarPublicacaoSaj($texto))) {
            $titulo = $estrutura['titulo'];
            $campos = $estrutura['campos'];
            $corpo = $estrutura['corpo'];
        }

        // A leitura expandida mantém todo o texto, mesmo quando não reconhecemos a estrutura.
        $integral = preg_replace('/(?<![\p{L}])('.$rotulos.')\s*:/iu', "\n\n$1:", $corpo) ?? $texto;
        $integral = preg_replace('/\n{3,}/', "\n\n", $integral) ?? $integral;
        $previa = preg_replace('/\s+/u', ' ', $corpo) ?? $corpo;

        return [
            'titulo' => $titulo,
            'campos' => $campos,
            'previa' => \Illuminate\Support\Str::limit($previa, 220),
            'integral' => trim($integral),
            'resumo' => self::resumir($corpo),
            'expansivel' => $texto !== '',
        ];
    }

    /** Formato do diário paulista: não atribuir polo a nomes separados apenas por hífens. */
    private static function separarPublicacaoSaj(string $texto): ?array
    {
        if (! preg_match('/^Processo\s+\d{7}-\d{2}\.\d{4}\.\d\.\d{2}\.\d{4}\s+-\s+/u', $texto)) {
            return null;
        }
        $blocos = preg_split('/\s+-\s+(?:-\s+)*/u', $texto) ?: [];
        $inicio = null;
        foreach ($blocos as $i => $bloco) {
            if ($i >= 3 && preg_match('/^(?:Manifeste-se|Intime-se|Intimem-se|Vistos|Defiro|Indefiro|Ante o exposto|Pelo exposto)\b/u', $bloco)) {
                $inicio = $i;
                break;
            }
        }
        if ($inicio === null) {
            return null;
        }
        $campos = [
            ['rotulo' => 'Classe', 'valor' => $blocos[1]],
            ['rotulo' => 'Assunto', 'valor' => $blocos[2]],
        ];
        if ($inicio > 3) {
            $campos[] = ['rotulo' => 'Partes citadas', 'valor' => implode("\n", array_slice($blocos, 3, $inicio - 3))];
        }
        $corpo = implode(' - ', array_slice($blocos, $inicio));
        if (preg_match('/\s+-\s+ADV:\s*(.+)$/us', $corpo, $adv, PREG_OFFSET_CAPTURE)) {
            $lista = preg_split('/(?<=\)),\s*/u', $adv[1][0]) ?: [];
            // Só separar a lista se cada entrada tiver identificação OAB completa.
            if ($lista && count(array_filter($lista, fn ($nome) => preg_match('/^.+\(OAB[^()]+\)$/u', trim($nome)))) === count($lista)) {
                $campos[] = ['rotulo' => 'Advogados', 'valor' => implode("\n", array_unique(array_map('trim', $lista)))];
                $corpo = trim(substr($corpo, 0, $adv[0][1]));
            }
        }

        return ['titulo' => $blocos[0], 'campos' => $campos, 'corpo' => $corpo];
    }

    /** Resumo de comandos explícitos, sem inferir prazo, polo ou orientação jurídica. */
    private static function resumir(string $corpo): array
    {
        $texto = trim(preg_replace('/\s+/u', ' ', $corpo) ?? $corpo);
        if (preg_match('/^(?:Pelo exposto|Ante o exposto|Diante do exposto),?[^"“”]{0,500}?não conheço d[oa] (Agravo de Instrumento|recurso)\b(?<restante>[^"“”]{0,500})/iu', $texto, $m)) {
            $resumo = [
                ['rotulo' => 'Decisão', 'valor' => 'Recurso não conhecido'],
                ['rotulo' => 'Recurso', 'valor' => $m[1]],
            ];
            if (preg_match('/(?:em razão da|por|pela) deserção\b/iu', $m['restante'])) {
                $resumo[] = ['rotulo' => 'Motivo', 'valor' => 'Deserção'];
            }

            return $resumo;
        }
        if (preg_match('/^Manifeste-se a parte autora em termos de regular prosseguimento do feito\./iu', $texto)) {
            return [
                ['rotulo' => 'Providência', 'valor' => 'Manifestar-se sobre o prosseguimento do processo'],
                ['rotulo' => 'Destinatário', 'valor' => 'Parte autora'],
            ];
        }

        return [];
    }
}
