<?php

namespace App\Services\Relatorios;

use App\Models\RelatorioPedido;

/**
 * O semáforo do relatório (§6 da spec) — por REGRA, nunca por IA. A IA só escreve o texto.
 *
 * Entrada: uma linha por fonte já lida (`LeitorResultados`), com `grupo` e `situacao`.
 *
 * 🔴 Base privada (`grupo = privada`) nunca acende cor nenhuma: é indício de fonte sem fé
 * pública, e o relatório que a usasse para pintar alguém de vermelho estaria apresentando indício
 * como registro oficial.
 *
 * ⚠️ `nao_consultada` também não acende: é a fonte que não se aplicava ao alvo ou estava fora do
 * ar ANTES do pedido (a tela já avisou). Quem acende amarelo é a fonte que TENTOU e não respondeu
 * — aí o relatório não pode dizer "sem apontamentos" sobre o que não viu.
 */
class Semaforo
{
    private const VERMELHO_SE_POSITIVA = ['sancao', 'tj_falencia', 'tj_criminal', 'cadastral'];

    private const AMARELO_SE_POSITIVA = ['processos', 'protesto', 'divida', 'fiscal', 'tj_civel', 'trabalhista', 'judicial_federal'];

    /**
     * Fonte criminal fora do TJ: mora no grupo da sua esfera (a certidão criminal da Justiça Federal
     * fica em `judicial_federal`, ao lado da cível, para o PDF agrupar por tribunal), mas positiva
     * pesa como a criminal do TJ.
     */
    private const VERMELHO_SE_POSITIVA_CHAVES = ['certidao_trf_criminal'];

    /**
     * @param  list<array{chave: string, rotulo?: string, grupo: string, situacao: string}>  $itens
     * @return array{cor: string, gatilhos: list<array{cor: string, texto: string, chave: string}>}
     */
    public function avaliar(array $itens): array
    {
        $gatilhos = [];

        foreach ($itens as $item) {
            $grupo = (string) ($item['grupo'] ?? '');
            $situacao = (string) ($item['situacao'] ?? '');
            $rotulo = (string) ($item['rotulo'] ?? $item['chave'] ?? '');

            if ($grupo === 'privada' || $grupo === 'identificacao') {
                continue;
            }

            if (self::apontamento($grupo, $situacao)) {
                $gatilhos[] = match (true) {
                    $situacao === LeitorResultados::INDETERMINADA => $this->gatilho(RelatorioPedido::SEMAFORO_AMARELO, "{$rotulo}: sem emissão online (indeterminada)", $item),
                    in_array((string) ($item['chave'] ?? ''), self::VERMELHO_SE_POSITIVA_CHAVES, true) => $this->gatilho(RelatorioPedido::SEMAFORO_VERMELHO, "Certidão criminal positiva: {$rotulo}", $item),
                    in_array($grupo, self::VERMELHO_SE_POSITIVA, true) => $this->gatilho(RelatorioPedido::SEMAFORO_VERMELHO, $this->textoVermelho($grupo, $rotulo), $item),
                    default => $this->gatilho(RelatorioPedido::SEMAFORO_AMARELO, $this->textoAmarelo($grupo, $rotulo), $item),
                };

                continue;
            }

            if ($situacao === LeitorResultados::NAO_RESPONDEU) {
                $gatilhos[] = $this->gatilho(RelatorioPedido::SEMAFORO_AMARELO, "{$rotulo}: a fonte não respondeu", $item);
            }
        }

        // Vermelho primeiro: é o que o leitor precisa ver no topo da capa.
        usort($gatilhos, fn ($a, $b) => ($a['cor'] === RelatorioPedido::SEMAFORO_VERMELHO ? 0 : 1) <=> ($b['cor'] === RelatorioPedido::SEMAFORO_VERMELHO ? 0 : 1));

        $cores = array_column($gatilhos, 'cor');
        $cor = in_array(RelatorioPedido::SEMAFORO_VERMELHO, $cores, true)
            ? RelatorioPedido::SEMAFORO_VERMELHO
            : ($cores !== [] ? RelatorioPedido::SEMAFORO_AMARELO : RelatorioPedido::SEMAFORO_VERDE);

        return ['cor' => $cor, 'gatilhos' => $gatilhos];
    }

    /**
     * A régua do apontamento: o que, lido pelo `LeitorResultados`, acende cor na capa do PDF —
     * positiva nos grupos de risco e indeterminada no fiscal. Base privada e identificação nunca.
     * A trilha do passo 4 usa a mesma régua, para a prévia na tela não divergir do relatório.
     */
    public static function apontamento(string $grupo, string $situacao): bool
    {
        if ($grupo === 'privada' || $grupo === 'identificacao') {
            return false;
        }
        if ($situacao === LeitorResultados::POSITIVA) {
            return in_array($grupo, self::VERMELHO_SE_POSITIVA, true) || in_array($grupo, self::AMARELO_SE_POSITIVA, true);
        }

        return $situacao === LeitorResultados::INDETERMINADA && $grupo === 'fiscal';
    }

    public static function rotulo(?string $cor): string
    {
        return match ($cor) {
            RelatorioPedido::SEMAFORO_VERMELHO => 'Alto risco',
            RelatorioPedido::SEMAFORO_AMARELO => 'Atenção',
            RelatorioPedido::SEMAFORO_VERDE => 'Sem apontamentos',
            default => '-',
        };
    }

    public static function hex(?string $cor): string
    {
        return match ($cor) {
            RelatorioPedido::SEMAFORO_VERMELHO => '#b91c1c',
            RelatorioPedido::SEMAFORO_AMARELO => '#b45309',
            RelatorioPedido::SEMAFORO_VERDE => '#047857',
            default => '#6b7280',
        };
    }

    private function textoVermelho(string $grupo, string $rotulo): string
    {
        return match ($grupo) {
            'sancao' => "Consta em lista de sanções: {$rotulo}",
            'tj_falencia' => "Falência ou recuperação judicial: {$rotulo}",
            'tj_criminal' => "Certidão criminal positiva: {$rotulo}",
            'cadastral' => "Situação cadastral irregular: {$rotulo}",
            default => $rotulo,
        };
    }

    private function textoAmarelo(string $grupo, string $rotulo): string
    {
        return match ($grupo) {
            'processos' => "Processos encontrados: {$rotulo}",
            'protesto' => "Protesto em cartório: {$rotulo}",
            'divida' => "Dívida ativa da União: {$rotulo}",
            'fiscal' => "Certidão fiscal positiva: {$rotulo}",
            default => "Certidão positiva: {$rotulo}",
        };
    }

    private function gatilho(string $cor, string $texto, array $item): array
    {
        return ['cor' => $cor, 'texto' => $texto, 'chave' => (string) ($item['chave'] ?? '')];
    }
}
