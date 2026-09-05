<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * Formata o texto das especificações de API para exibição.
 *
 * As specs (`EspecificacaoApi`) são escritas no mesmo dialeto dos docblocks do projeto: crase para
 * identificador e 🔴 para "isto custa dinheiro se você ignorar". Isso é ótimo para quem lê o código
 * e péssimo cru numa tela:
 *
 * - a crase aparece literalmente, e `idempotency_key` vira ruído em vez de código;
 * - 🔴 cai fora da fonte da área logada e renderiza como **tofu** (□) — medido em 2026-08-21.
 *
 * 🔴 Escapa ANTES de injetar marcação. O texto vem de spec nossa hoje, mas um formatador que
 * confia na origem é uma injeção esperando a primeira spec gerada a partir de dado externo.
 */
class TextoDoc
{
    /** Marcador de alerta usado nas specs, no mesmo dialeto dos docblocks. */
    private const ALERTA = '🔴';

    /**
     * O texto abre com o marcador de alerta?
     *
     * Existe para a view poder DESTACAR a linha inteira (fundo, faixa lateral) e não só a palavra
     * "Atenção:" no meio do parágrafo. Sem isto o Blade repetiria o literal 🔴, e o dia em que o
     * marcador mudasse a tela pararia de destacar sem ninguém perceber — o marcador tem um dono só.
     */
    public static function temAlerta(string $texto): bool
    {
        return str_starts_with(trim($texto), self::ALERTA);
    }

    /**
     * @param  string  $classeCodigo  classes do `<code>`, para a view escolher o tom da caixa
     */
    public static function formatar(
        string $texto,
        string $classeCodigo = 'font-mono text-[0.92em] bg-black/5 px-1 py-0.5 rounded',
    ): HtmlString {
        $seguro = e($texto);

        // Crase simples vira `<code>`. Sem aninhamento e sem multilinha de propósito: spec não é
        // markdown, e um parser completo aqui seria superfície de bug sem ganho nenhum.
        $seguro = preg_replace_callback(
            '/`([^`\n]{1,200})`/u',
            fn (array $m) => '<code class="'.e($classeCodigo).'">'.$m[1].'</code>',
            $seguro,
        ) ?? $seguro;

        // 🔴 no INÍCIO vira selo; no meio da frase, some. Selo no meio do parágrafo interrompe a
        // leitura sem acrescentar hierarquia — a frase já está dentro de uma caixa com nível.
        $prefixo = '';
        $marcado = str_starts_with(trim($seguro), self::ALERTA);
        if ($marcado) {
            $prefixo = '<strong class="font-semibold">Atenção:</strong> ';
        }
        $seguro = trim(str_replace(self::ALERTA, '', $seguro));

        return new HtmlString($prefixo.$seguro);
    }
}
