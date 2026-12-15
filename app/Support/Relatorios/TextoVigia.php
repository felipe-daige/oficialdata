<?php

namespace App\Support\Relatorios;

use App\Models\RelatorioPedido;
use App\Support\Reports\MarcaPdf;
use Carbon\CarbonImmutable;

/**
 * Textos do Vigia até a escritura lidos pelo cliente (alerta na área, e-mail, WhatsApp e PDF).
 *
 * 🔴 Sem CPF/CNPJ do vendedor (o nome identifica), sem travessão e sem emoji; no WhatsApp, uma
 * informação por linha.
 */
class TextoVigia
{
    /** @param  array{tipo: string, vendedor?: string, dados: array<string, mixed>}  $novo */
    public static function alerta(array $novo): string
    {
        $d = (array) $novo['dados'];
        $quem = filled($novo['vendedor'] ?? null) ? $novo['vendedor'].': ' : '';

        return match ($novo['tipo']) {
            'processo' => $quem.'processo que não aparecia na primeira consulta. '
                .implode(', ', array_filter([
                    $d['classe'] ?? null,
                    'nº '.$d['numero'],
                    filled($d['distribuicao'] ?? null) ? 'distribuído em '.self::data((string) $d['distribuicao']) : null,
                ])).'.',
            'protesto' => $d['data'] === null
                ? $quem.(int) $d['quantidade'].' protesto(s) em '.$d['cidade'].'/'.$d['uf'].'; antes eram '.(int) ($d['antes'] ?? 0).'.'
                : $quem.'protesto que não aparecia na primeira consulta. '.implode(', ', array_filter([
                    $d['cidade'].'/'.$d['uf'],
                    $d['valor'] !== null ? 'R$ '.number_format((float) $d['valor'], 2, ',', '.') : null,
                    'em '.self::data((string) $d['data']),
                ])).'.',
            'matricula' => 'Matrícula: ato novo '.$d['ato'].' ('.self::tipoAto((string) $d['tipo_ato']).') desde a primeira consulta.',
            // Processo do ônus judicial lido toda semana (14/12/2026).
            'processo_onus_andou', 'processo_onus_arquivado' => self::processoOnus($novo['tipo'], $d),
            default => $quem.'novidade na consulta.',
        };
    }

    /** "Processo da penhora (Av.5), nº 0001234-56.2019.8.13.0024: ..." */
    private static function processoOnus(string $tipo, array $d): string
    {
        $onus = mb_strtolower(\App\Services\Cartorio\LeituraMatricula::TIPOS_ONUS[$d['tipo_onus'] ?? ''] ?? 'constrição');
        $numero = \App\Models\Processo::formatarNumero((string) ($d['numero'] ?? '')) ?? (string) ($d['numero'] ?? '');
        $quem = 'Processo da '.$onus.(filled($d['ato'] ?? null) ? ' ('.$d['ato'].')' : '').', nº '.$numero.': ';
        if ($tipo === 'processo_onus_arquivado') {
            return $quem.'foi arquivado. A '.$onus.' continua na matrícula até a baixa no cartório: peça a baixa antes da escritura.';
        }
        $m = (array) ($d['ultima_movimentacao'] ?? []);

        return $quem.'movimentação nova'.(filled($m['data'] ?? null) ? ' em '.self::data((string) $m['data']) : '').': '.rtrim((string) ($m['texto'] ?? ''), '.').'.';
    }

    public static function whatsapp(RelatorioPedido $pedido, array $alerta): string
    {
        $imovel = (array) data_get($pedido->composicao, 'opcoes.imovel', []);

        return implode("\n", [
            'Vigia até a escritura: aviso',
            'Imóvel: matrícula '.($imovel['matricula'] ?? '').', cartório '.($imovel['cartorio'] ?? '').' de '.($imovel['municipio'] ?? '').'/'.($imovel['uf'] ?? ''),
            (string) $alerta['texto'],
            'Confira os detalhes na sua conta antes de assinar.',
            self::assinatura($pedido),
        ]);
    }

    public static function final(RelatorioPedido $pedido): string
    {
        $imovel = (array) data_get($pedido->composicao, 'opcoes.imovel', []);
        $n = count((array) data_get($pedido->composicao, 'vigia.alertas', []));

        return implode("\n", [
            'Vigia até a escritura: relatório final',
            'Imóvel: matrícula '.($imovel['matricula'] ?? '').', cartório '.($imovel['cartorio'] ?? '').' de '.($imovel['municipio'] ?? '').'/'.($imovel['uf'] ?? ''),
            $n === 0 ? 'Nenhuma novidade no acompanhamento.' : ($n === 1 ? '1 aviso no acompanhamento.' : $n.' avisos no acompanhamento.'),
            'O relatório está no PDF desta mensagem.',
            self::assinatura($pedido),
        ]);
    }

    public static function assinatura(RelatorioPedido $pedido): string
    {
        return data_get($pedido->composicao, 'marca') === MarcaPdf::FICHA ? 'Ficha do Imóvel' : 'OficialData';
    }

    /** "2026-12-01" e "01/12/2026" saem "01/12/2026"; outro formato sai como veio. */
    public static function data(string $data): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}/', $data) ? CarbonImmutable::parse(substr($data, 0, 10))->format('d/m/Y') : $data;
    }

    public static function tipoAto(string $tipo): string
    {
        return match ($tipo) {
            'transmissao' => 'transmissão',
            'onus' => 'ônus',
            'cancelamento' => 'cancelamento',
            default => 'registro',
        };
    }
}
