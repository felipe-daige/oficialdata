<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Fontes\FonteListaInfoSimples;

/** Processos administrativos no sistema COMPROT do Ministério da Fazenda. */
class ComprotProcessoFonte extends FonteListaInfoSimples
{
    public function chave(): string
    {
        return 'comprot_processo';
    }

    public function slug(): string
    {
        return 'comprot/processo';
    }

    public function pronta(): bool
    {
        // O endpoint exige data_inicio e data_fim, mas a consulta avulsa atual não coleta período.
        // Manter hard-gated mesmo se a chave entrar na allowlist para nunca disparar 606 faturado.
        return false;
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.comprot_processo', 1.00);
    }

    protected function chavesLista(): array
    {
        return ['processos'];
    }

    /**
     * Contrato do painel InfoSimples, recebido em 2026-07-26 (sem chamada externa):
     * - origem: COMPROT-eGov;
     * - busca: cnpj, cpf ou processo; data_inicio e data_fim ISO são obrigatórios;
     * - fluxo preparado: cpf/cnpj + período explícito, ainda sem UI e portanto hard-gated;
     * - cada item de data[] representa um processo, com metadados, movimentos[] e
     *   posicionamentos[]; o resumo respeita o teto processual configurado;
     * - 611: origem incompleta; 612: nenhum registro; ambos billable no exemplo;
     * - comprovante pode aparecer em data[].site_receipt ou site_receipts[].
     *
     * Retestes autorizados de 2026-07-27 com dois CNPJs confirmaram code 615, billable=false, e a
     * mensagem explícita de que a API foi pausada temporariamente por instabilidade da origem.
     * Não repetir enquanto o provedor não reativar. Não definir período padrão sem decisão de
     * produto: datas ausentes/inválidas bloqueiam a chamada antes do provider.
     */
    public function params(array $alvo): array
    {
        return parent::params($alvo) + [
            'data_inicio' => trim((string) ($alvo['data_inicio'] ?? '')),
            'data_fim' => trim((string) ($alvo['data_fim'] ?? '')),
        ];
    }

    public function aplicavelPara(array $alvo): bool
    {
        $inicio = trim((string) ($alvo['data_inicio'] ?? ''));
        $fim = trim((string) ($alvo['data_fim'] ?? ''));

        return $this->dataIsoValida($inicio)
            && $this->dataIsoValida($fim)
            && $inicio <= $fim;
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'Informe data inicial e data final válidas no formato AAAA-MM-DD para consultar o COMPROT.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if ($status !== 'sucesso') {
            return parent::normalizar($raw, $status);
        }

        $processos = array_values(array_filter(
            (array) ($raw['data'] ?? []),
            fn ($processo) => is_array($processo),
        ));

        $adaptado = $raw;
        $adaptado['data'] = [[
            'processos' => $processos,
            'total' => is_numeric($raw['data_count'] ?? null)
                ? (int) $raw['data_count']
                : count($processos),
            'site_receipt' => $this->primeiroComprovanteDosProcessos($processos),
        ]];

        return parent::normalizar($adaptado, $status);
    }

    protected function camposResumo(): array
    {
        return [
            'assunto',
            'cnpj',
            'cpf',
            'documento_origem',
            'eprocesso',
            'interessado',
            'movimento_data',
            'movimentos',
            'numero',
            'orgao',
            'orgao_origem',
            'posicionamentos',
            'procedencia',
            'profisc',
            'protocolo_data',
            'rm',
            'sequencia',
            'sief',
            'situacao',
            'tipo',
            'uf',
        ];
    }

    protected function maxRegistros(): int
    {
        return max(1, (int) config('consultas.lista_max_registros_processual', 200));
    }

    private function dataIsoValida(string $data): bool
    {
        $valor = \DateTimeImmutable::createFromFormat('!Y-m-d', $data);

        return $valor !== false && $valor->format('Y-m-d') === $data;
    }

    private function primeiroComprovanteDosProcessos(array $processos): ?string
    {
        foreach ($processos as $processo) {
            $url = $processo['site_receipt'] ?? null;
            if (is_string($url) && trim($url) !== '') {
                return trim($url);
            }
        }

        return null;
    }
}
