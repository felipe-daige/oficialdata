<?php

namespace App\Support\Monitoramento;

/**
 * Legenda do WhatsApp dos avisos processuais (avulso e resumo), embaixo da imagem do tipo
 * ({@see \App\Support\Whatsapp\ImagemAviso}).
 *
 * Formato aprovado pelo Felipe em 18/11/2026, por envio real ao celular: o ato em negrito, depois
 * UMA informação por linha com rótulo ("Processo:", "Data:", "Classe:", "Tribunal:"), e o link
 * sozinho no fim. Linha sem dado some. Partes e vara ficam na ficha, não na mensagem.
 *
 * Sem emoji nem travessão (texto ao cliente). `*`, `_` e `~` vindos do tribunal são retirados:
 * no WhatsApp eles abrem negrito/itálico/riscado.
 *
 * Recebe o array do {@see \App\Services\Monitoramento\ContextoAvisoProcessual::de()}.
 */
final class MensagemWhatsappProcessual
{
    public const MAX_ITENS_RESUMO = 5;

    /** Categoria que vale uma linha "Tipo:"; as demais novidades não ganham rótulo. */
    private const TIPOS = [
        'intimacoes_prazos' => 'Intimação ou prazo',
        'decisoes_sentencas' => 'Decisão ou sentença',
        'audiencias_pericias' => 'Audiência ou perícia',
        'constricoes_pagamentos' => 'Constrição ou pagamento',
        'encerramentos' => 'Encerramento',
    ];

    public static function aviso(array $d): string
    {
        $linhas = ['*'.self::ato($d).'*'];
        if (isset(self::TIPOS[$d['categoria_chave'] ?? ''])) {
            $linhas[] = '*Tipo:* '.self::TIPOS[$d['categoria_chave']];
        }

        $linhas[] = '';
        $linhas[] = '*Processo:* '.$d['numero'];
        $linhas = array_merge($linhas, self::rotuladas([
            'Data' => $d['data_ato'] ?? null,
            'Classe' => $d['classe'] ?? null,
            'Tribunal' => $d['origem'] ?? null,
            'Cliente' => ! empty($d['tem_cliente']) ? ($d['cliente'] ?? null) : null,
        ]));

        $linhas[] = '';
        $linhas[] = 'Ver no OficialData:';
        $linhas[] = $d['url'];

        return implode("\n", $linhas);
    }

    /**
     * @param  list<array>  $itens  contextos já ordenados
     */
    public static function resumo(array $itens, string $urlAcervo): string
    {
        $total = count($itens);
        $processos = count(array_unique(array_column($itens, 'numero')));
        $linhas = [$total.' '.($total === 1 ? 'novidade' : 'novidades').' em '
            .$processos.' '.($processos === 1 ? 'processo' : 'processos')];

        foreach (array_slice($itens, 0, self::MAX_ITENS_RESUMO) as $item) {
            $linhas[] = '';
            $linhas[] = '*'.self::ato($item, 120).'*';
            $linhas[] = '*Processo:* '.$item['numero'];
            $linhas = array_merge($linhas, self::rotuladas([
                'Data' => $item['data_ato'] ?? null,
                'Cliente' => ! empty($item['tem_cliente']) ? ($item['cliente'] ?? null) : null,
            ]));
        }

        if ($total > self::MAX_ITENS_RESUMO) {
            $resto = $total - self::MAX_ITENS_RESUMO;
            $linhas[] = '';
            $linhas[] = '+ '.$resto.' '.($resto === 1 ? 'novidade' : 'novidades').' no acervo';
        }

        $linhas[] = '';
        $linhas[] = 'Ver todos no OficialData:';
        $linhas[] = $urlAcervo;

        return implode("\n", $linhas);
    }

    private static function ato(array $d, int $max = 300): string
    {
        $ato = self::limpo($d['ato_completo'] ?? $d['ato'] ?? '');

        return mb_strlen($ato) > $max ? rtrim(mb_substr($ato, 0, $max - 3)).'...' : $ato;
    }

    /** @param  array<string, ?string>  $campos  rótulo => valor; vazio some */
    private static function rotuladas(array $campos): array
    {
        $linhas = [];
        foreach ($campos as $rotulo => $valor) {
            $valor = self::limpo($valor);
            if ($valor !== '') {
                // Rótulo em negrito (pedido do Felipe, 18/11/2026): a legenda vira ficha escaneável.
                $linhas[] = '*'.$rotulo.':* '.$valor;
            }
        }

        return $linhas;
    }

    private static function limpo(?string $texto): string
    {
        return trim(str_replace(['*', '_', '~', '—'], ['', '', '', '-'], (string) $texto));
    }
}
