<?php

namespace App\Support;

/**
 * O vocabulário do registro de veículos em forma de LEITURA.
 *
 * 🔴 A ficha de placa é a única fonte do produto que devolve enum cru — `EM_CIRCULACAO`,
 * `ALIENACAO_FIDUCIARIA_FILE_VEICULOS` — e ele vazava inteiro para as quatro telas que mostram um
 * veículo: card do canvas, ficha do bem, dossiê em PDF e o detalhe de `/app/consultas`. Underline
 * no meio da palavra é lixo de transporte, não dado; quem lê a restrição decide penhora.
 *
 * ⚠️ **Traduzir na INGESTÃO não basta e por isso isto existe.** O `detalhes` (jsonb) do bem é
 * gravado uma vez e lido para sempre: todo veículo consultado antes desta classe já está no banco
 * com o enum cru, e reescrever o jsonb seria apagar o que a origem respondeu. Então a tradução é de
 * RENDERIZAÇÃO — cada tela chama daqui, e o registro continua fiel ao que veio.
 */
final class Veiculo
{
    /**
     * Acentos que o caminho genérico não teria como adivinhar.
     *
     * ⚠️ Medidos: `EM_CIRCULACAO`, `PRINCIPAL_CONDUTOR` (fixture `placa.txt`) e
     * `ALIENACAO_FIDUCIARIA_FILE_VEICULOS` (resultado real, 2026-08-27). O resto é o vocabulário
     * corrente de restrição veicular — termo fora daqui não some, cai no genérico e perde só o
     * acento.
     */
    private const TERMOS = [
        'EM_CIRCULACAO' => 'Em circulação',
        'CIRCULACAO' => 'Em circulação',
        'PRINCIPAL_CONDUTOR' => 'Principal condutor',
        'ALIENACAO_FIDUCIARIA' => 'Alienação fiduciária',
        'ARRENDAMENTO_MERCANTIL' => 'Arrendamento mercantil (leasing)',
        'RESERVA_DE_DOMINIO' => 'Reserva de domínio',
        'RESERVA_DOMINIO' => 'Reserva de domínio',
        'ROUBO_FURTO' => 'Roubo ou furto',
        'ROUBO_E_FURTO' => 'Roubo ou furto',
        'RESTRICAO_JUDICIAL' => 'Restrição judicial',
        'BLOQUEIO_JUDICIAL' => 'Bloqueio judicial',
        'RENAJUD' => 'Bloqueio judicial (RENAJUD)',
        'COMUNICACAO_DE_VENDA' => 'Comunicação de venda',
        'COMUNICACAO_VENDA' => 'Comunicação de venda',
        'INSPECAO_PENDENTE' => 'Inspeção pendente',
        'RESTRICAO_ADMINISTRATIVA' => 'Restrição administrativa',
        'RESTRICAO_TRIBUTARIA' => 'Restrição tributária',
        'BAIXADO' => 'Baixado',
        'SINISTRO' => 'Sinistro',
    ];

    /**
     * Chaves de `BemEncontrado::detalhes` que carregam enum do registro de veículos.
     *
     * Fora desta lista nada é tocado: nome de proprietário, chassi e marca/modelo são texto da
     * origem e reescrevê-los seria estragar dado que já lia bem.
     */
    private const CAMPOS = [
        'situacao_veiculo', 'situacao', 'restricoes', 'tipo_veiculo', 'especie',
        'combustivel', 'origem_veiculo', 'origem',
    ];

    /**
     * O token do registro em forma de leitura: `EM_CIRCULACAO` → `Em circulação`.
     *
     * 🔴 O sufixo do arquivo de origem cai fora no casamento por PREFIXO. A base devolve
     * `ALIENACAO_FIDUCIARIA_FILE_VEICULOS`: `FILE_VEICULOS` é o nome da tabela de onde o bot leu,
     * não parte da restrição, e imprimi-lo escreveria na ficha jurídica um pedaço do encanamento
     * da origem. O termo em si — o que decide se há o que penhorar — é preservado inteiro.
     */
    public static function termo(mixed $valor): ?string
    {
        $bruto = strtoupper(trim((string) ($valor ?? '')));

        if ($bruto === '') {
            return null;
        }

        if (isset(self::TERMOS[$bruto])) {
            return self::TERMOS[$bruto];
        }

        // Prefixo mais LONGO vence: `RESERVA_DE_DOMINIO` antes de `RESERVA_DOMINIO`, e nunca um
        // termo curto sequestrando a leitura de um mais específico.
        $melhor = null;

        foreach (self::TERMOS as $chave => $humano) {
            if (str_starts_with($bruto, $chave.'_') && ($melhor === null || strlen($chave) > strlen($melhor))) {
                $melhor = $chave;
            }
        }

        if ($melhor !== null) {
            return self::TERMOS[$melhor];
        }

        // Sem underline não há o que consertar: `GASOLINA` e `I/M.BENZ C180` passam intocados.
        if (! str_contains($bruto, '_')) {
            return (string) $valor;
        }

        $texto = mb_strtolower(str_replace('_', ' ', $bruto));

        return mb_strtoupper(mb_substr($texto, 0, 1)).mb_substr($texto, 1);
    }

    /**
     * O `detalhes` do bem com os campos de enum já legíveis — o resto intocado.
     *
     * @param  array<string, mixed>  $detalhes
     * @return array<string, mixed>
     */
    public static function detalhesLegiveis(array $detalhes): array
    {
        foreach (self::CAMPOS as $campo) {
            if (! isset($detalhes[$campo])) {
                continue;
            }

            $detalhes[$campo] = is_array($detalhes[$campo])
                ? array_values(array_filter(array_map(
                    fn ($item) => is_array($item) ? $item : self::termo($item),
                    $detalhes[$campo],
                )))
                : (self::termo($detalhes[$campo]) ?? $detalhes[$campo]);
        }

        return $detalhes;
    }
}
