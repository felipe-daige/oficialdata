<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteComprovanteFicha;
use App\Services\Consultas\Contracts\FonteForaDoCatalogo;
use App\Services\Consultas\Contracts\FonteSemComprovanteDaOrigem;
use App\Services\Consultas\Fontes\FonteDadosInfoSimples;
use App\Services\VendasItbi\ValorPorVendas;
use Carbon\CarbonImmutable;

/** Quanto vale um apartamento pelas vendas do prédio no ITBI. Vendida só pela API de documentos (a Ficha do Imóvel). */
final class ValorImovelVendasFonte extends FonteDadosInfoSimples implements FonteComprovanteFicha, FonteForaDoCatalogo, FonteSemComprovanteDaOrigem
{
    public function chave(): string
    {
        return 'valor_imovel_vendas';
    }

    public function slug(): string
    {
        return 'imovel/valor-vendas';
    }

    public function provider(): string
    {
        return 'vendas_itbi';
    }

    public function pronta(): bool
    {
        return true;
    }

    public function aceitaPessoa(): array
    {
        return ['PF', 'PJ'];
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.fontes.valor_imovel_vendas', 4.90);
    }

    public function params(array $alvo): array
    {
        return ['cep' => (string) ($alvo['imovel_cep'] ?? ''), 'numero' => (string) ($alvo['imovel_numero'] ?? ''), 'area' => (float) ($alvo['imovel_area'] ?? 0)];
    }

    public function aplicavelPara(array $alvo): bool
    {
        return $this->calcular($alvo)['encontrado'];
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return $this->calcular($alvo)['motivo'] ?? 'Não há vendas suficientes neste prédio.';
    }

    private function calcular(array $alvo): array
    {
        return app(ValorPorVendas::class)->calcular(...$this->params($alvo));
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if (! in_array($status, ['sucesso', 'indeterminado'], true)) {
            return parent::normalizar($raw, $status);
        }

        return $this->blocoFiltrado($this->mapearSucesso($raw['data'][0] ?? []) + [
            'status_consulta' => strtoupper($status),
            'consultado_em' => $raw['header']['requested_at'] ?? null,
            'mensagem' => $this->mensagem($raw),
        ]);
    }

    protected function mapearSucesso(array $data): array
    {
        return ($data['encontrado'] ?? false) ? ['estimativa' => $data] : [];
    }

    public function colunasComprovante(): array
    {
        return [];
    }

    public function fichasComprovante(array $bloco): array
    {
        $e = $bloco['estimativa'] ?? null;
        if ($e === null) {
            return [['titulo' => 'Valor pelas vendas do prédio', 'meta' => $bloco['mensagem'] ?? null, 'itens' => [], 'listas' => []]];
        }
        $reais = fn ($v) => 'R$ '.number_format((float) $v, 0, ',', '.');
        $m2 = fn ($v) => number_format((float) $v, 2, ',', '.').' m²';
        $data = fn ($v) => $v ? CarbonImmutable::parse($v)->format('d/m/Y') : 'não informada';
        $p = $e['predio'];

        return [
            ['titulo' => 'Valor estimado', 'meta' => null, 'itens' => [
                ['rotulo' => 'Endereço', 'valor' => "{$p['logradouro']}, {$p['numero']}, {$p['cidade']}/{$p['uf']}"],
                ['rotulo' => 'Área usada', 'valor' => $m2($e['area']), 'nota' => \Illuminate\Support\Str::ucfirst($p['area_rotulo']).'.'],
                ['rotulo' => 'Valor central', 'valor' => $reais($e['valor'])],
                ['rotulo' => 'Faixa provável', 'valor' => 'de '.$reais($e['minimo']).' a '.$reais($e['maximo']),
                    'nota' => 'No nosso teste com vendas já feitas, o valor ficou dentro da faixa em cerca de 7 de cada 10 casos.'],
                ['rotulo' => 'Preço por metro quadrado', 'valor' => $reais($e['valor_m2'])],
            ], 'listas' => []],
            ['titulo' => 'Vendas usadas', 'meta' => count($e['vendas']).' vendas de apartamentos parecidos, no mesmo prédio, nos últimos 12 meses', 'itens' => [], 'listas' => [[
                'titulo' => 'Da mais nova para a mais antiga', 'linhas' => array_map(fn ($v) => $data($v['data']).', '.$m2($v['area']).': '.$reais($v['valor']).' ('.$reais($v['valor_m2']).' por m²)', $e['vendas']),
            ]]],
            ['titulo' => 'De onde vem', 'meta' => null, 'itens' => [
                ['rotulo' => 'Origem', 'valor' => $e['orgao'].', dados do ITBI'],
                ['rotulo' => 'Valor de cada venda', 'valor' => ucfirst($e['valor_rotulo'])],
                ['rotulo' => 'Dados até', 'valor' => $data($e['dados_ate'])],
                ['rotulo' => 'O que não entra', 'valor' => 'Andar, vaga, reforma e estado do apartamento não aparecem nos dados. Esta estimativa não é laudo de avaliação.'],
            ], 'listas' => []],
        ];
    }
}
