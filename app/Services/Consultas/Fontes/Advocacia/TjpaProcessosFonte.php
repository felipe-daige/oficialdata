<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteReconheceNumero;

/**
 * TJPA pela Consulta Unificada de Processos, por número e por CPF/CNPJ — 15/11/2026. Roda no nó
 * `rpa-tjpa` (Chrome honesto + saída residencial), porque o portal tem F5 Shape + reCAPTCHA + token
 * TOTP e não aceita HTTP puro. Provider e medições:
 * {@see \App\Services\Consultas\Providers\TjpaProcessosProvider}.
 */
class TjpaProcessosFonte extends EsajProcessosFonteBase implements FonteReconheceNumero
{
    public function chave(): string
    {
        return 'tjpa_processos_primeiro_grau';
    }

    public function provider(): string
    {
        return 'tjpa_processos';
    }

    public function sistema(): string
    {
        return 'unificada';
    }

    public function slug(): string
    {
        return 'tjpa-processos/primeiro-grau';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function tribunal(): string
    {
        return 'tjpa';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Pará';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.14'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }

    /** Único sistema público de consulta processual do tribunal: todo número do TJPA é dele. */
    public function reconheceNumero(string $numeroCnj, ?string $sistema = null): bool
    {
        return $sistema === null || strtolower($sistema) === 'unificada' || strtolower($sistema) === 'tjpa';
    }

    public function aceitaBuscaPorOab(): bool
    {
        return false;
    }

    public function aceitaBuscaPorDocumento(): bool
    {
        return true;
    }

    public function pronta(): bool
    {
        return (bool) config('consultas.providers.tjpa_processos.habilitado')
            && filled(config('rpa.token'))
            && filled(config('rpa.tjpa_processos.base_url'))
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas'), true);
    }

    /** Leitura pura: R$ 0 de origem, só a passagem (proxy residencial). Custo nosso, não preço. */
    public function custoCreditos(): float
    {
        return (float) config('consultas.providers.tjpa_processos.custo_passagem', 0.02);
    }

    /** Por documento sai só a 1ª página (o F5 clampa o IP a cada chamada); o resto fica declarado. */
    public function tetoDaRelacao(): ?int
    {
        return null;
    }

    public function aplicavelPara(array $alvo): bool
    {
        $p = $this->params($alvo);

        return ! empty($p['processo']) || ! empty($p['documento']);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'Informe o CPF/CNPJ da parte ou o número do processo.';
    }

    protected function chavesExtras(): array
    {
        return array_merge(parent::chavesExtras(), ['advogados', 'sistema_origem', 'identidade_confirmada']);
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $out = parent::normalizar($raw, $status);
        if (! isset($out[$this->chave()])) {
            return $out;
        }
        $c = &$out[$this->chave()];
        $c['tem_mais_paginas'] = false;

        // 🔴 Uma busca por IP: por CPF/CNPJ a origem tem N processos no total, mas só a 1ª página
        // (10) atravessa o F5. O que não coube fica DECLARADO pelo total — relação parcial não é
        // ausência. docs/provedores/tjpa/processos.md.
        $dados = (array) ($raw['data'][0] ?? []);
        $totalOrigem = (int) ($dados['total_encontrado'] ?? 0);
        $mostrados = (int) ($dados['mostrados'] ?? 0);
        // Não é `relacao_limitada` (isso é teto da origem, acervo maior que o número): aqui o total
        // é EXATO (`qtdRegistrosTotal`), só não coube tudo numa passagem. Declaramos pela mensagem.
        if (! empty($dados['relacao_truncada']) && $totalOrigem > $mostrados) {
            $c['mensagem'] = trim(($c['mensagem'] ?? '')
                ." Lista parcial: o TJPA tem {$totalOrigem} processo(s) para este documento e a consulta "
                ."pública entrega 10 por passagem; mostramos os {$mostrados} primeiros. Os processos listados são reais.");
        }
        $c['mensagem'] = trim(($c['mensagem'] ?? '').' Processos em segredo de justiça não aparecem na consulta pública.');

        return $out;
    }
}
