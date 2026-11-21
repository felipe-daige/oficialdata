<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteReconheceNumero;

/**
 * TJRR pelo Projudi, 1º grau: por número e por CPF/CNPJ — 14/11/2026. É o sistema do tribunal; o
 * PJe de Roraima não acha nem processo de 2026 publicado no DJEN. Provider e medições:
 * {@see \App\Services\Consultas\Providers\TjrrProjudiProvider}.
 */
class TjrrProjudiPrimeiroGrauFonte extends EsajProcessosFonteBase implements FonteReconheceNumero
{
    public function chave(): string
    {
        return 'tjrr_projudi_primeiro_grau';
    }

    public function provider(): string
    {
        return 'tjrr_projudi';
    }

    public function sistema(): string
    {
        return 'projudi';
    }

    public function slug(): string
    {
        return 'tjrr-projudi/primeiro-grau';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
    }

    protected function tribunal(): string
    {
        return 'tjrr';
    }

    protected function estadoPorExtenso(): string
    {
        return 'de Roraima';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.23'];
    }

    public function grausAtendidos(): array
    {
        return [1];
    }

    /** Único sistema público de 1º grau do tribunal: todo número do TJRR é dele. */
    public function reconheceNumero(string $numeroCnj, ?string $sistema = null): bool
    {
        return $sistema === null || strtolower($sistema) === 'projudi';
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
        return (bool) config('consultas.providers.tjrr_projudi.habilitado') && filled(config('services.twocaptcha.key'))
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas'), true);
    }

    /** Captcha Tencent pago no 2Captcha: um por ~50 chamadas da origem. Custo nosso, não preço. */
    public function custoCreditos(): float
    {
        return (float) config('consultas.providers.tjrr_projudi.custo_captcha', 0.04);
    }

    /** O provider percorre a relação inteira de cada recorte; o que não coube vai declarado. */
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

        // 🔴 A origem recusa o recorte acima de um teto pequeno, e só deixa refinar por comarca e
        // vara. A vara que ainda estoura fica dita aqui pelo nome — relação cortada não é ausência.
        $pendentes = (array) ($raw['data'][0]['recortes_pendentes'] ?? []);
        if ($pendentes !== []) {
            $nomes = fn (string $motivo) => array_values(array_unique(array_map(fn ($p) => (string) ($p['vara'] ?? ''),
                array_filter($pendentes, fn ($p) => ($p['motivo'] ?? '') === $motivo))));
            $lista = fn (array $n) => implode('; ', array_slice($n, 0, 5)).(count($n) > 5 ? '; …' : '');
            $cheias = $nomes('excedeu');
            $puladas = $nomes('orcamento');
            $c['relacao_limitada'] = true;
            $c['mensagem'] = trim(($c['mensagem'] ?? '').' Lista incompleta.'
                .($cheias === [] ? '' : ' A consulta pública do Projudi de Roraima recusa listas com processos demais e só '
                    .'permite refinar por comarca e unidade; '.count($cheias).' unidade(s) nem assim couberam ('.$lista($cheias).').')
                .($puladas === [] ? '' : ' '.count($puladas).' unidade(s) não foram consultadas no tempo desta pesquisa ('.$lista($puladas).').')
                .' Os processos listados são reais.');
        }
        $c['mensagem'] = trim(($c['mensagem'] ?? '').' Sigilosos não aparecem na consulta pública.');

        return $out;
    }
}
