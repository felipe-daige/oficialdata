<?php

namespace App\Services\Consultas\Fontes\Advocacia;

/** Reusa o envelope processual; o software da origem é SPROC, não e-SAJ. */
class TjtoSprocHistoricoFonte extends EsajProcessosFonteBase
{
    public function chave(): string
    {
        return 'tjto_sproc_historico';
    }

    public function provider(): string
    {
        return 'tjto_sproc';
    }

    public function slug(): string
    {
        return 'tjto-sproc/historico';
    }

    protected function tribunal(): string
    {
        return 'tjto';
    }

    protected function estadoPorExtenso(): string
    {
        return 'do Tocantins';
    }

    protected function caderno(): string
    {
        return 'historico';
    }

    public function siglaCurta(): string
    {
        return 'TJTO-SPROC';
    }

    /** Protocolos antigos ficam no resultado; não alimentam o acervo operacional CNJ. */
    public function registrosDe(array $raw): array
    {
        return [];
    }

    public function tribunaisAtendidos(): array
    {
        return [];
    }

    public function grausAtendidos(): array
    {
        return [];
    }

    public function aceitaNumeroProcesso(): bool
    {
        return false;
    }

    public function aceitaBuscaPorDocumento(): bool
    {
        return false;
    }

    public function aceitaBuscaPorOab(): bool
    {
        return false;
    }

    public function aceitaPessoa(): array
    {
        return ['PJ'];
    }

    public function tetoDaRelacao(): ?int
    {
        return null;
    }

    public function pronta(): bool
    {
        return (bool) config('consultas.providers.tjto_sproc.habilitado', false)
            && in_array($this->chave(), config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function params(array $alvo): array
    {
        return ['processo' => trim((string) ($alvo['processo'] ?? '')),
            'documento' => preg_replace('/\D/', '', (string) ($alvo['documento'] ?? $alvo['cnpj'] ?? '')),
            'nome_parte' => trim((string) ($alvo['nome_parte'] ?? $alvo['razao_social'] ?? $alvo['nome'] ?? ''))];
    }

    public function aplicavelPara(array $alvo): bool
    {
        $p = $this->params($alvo);

        return (bool) preg_match('/^\d{4}\.\d{4}\.\d{4}-\d\/\d{1,3}$/', $p['processo'])
            || (strlen($p['documento']) === 14 && mb_strlen($p['nome_parte']) >= 5 && mb_strlen($p['nome_parte']) <= 40);
    }

    public function motivoIndisponivel(array $alvo): string
    {
        return 'O SPROC histórico exige CNPJ e razão social (5 a 40 caracteres), ou protocolo antigo com recurso. Não oferece acompanhamento por CNJ.';
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        if (! in_array($status, ['sucesso', 'indeterminado', 'nao_aplicavel'], true)) {
            return [];
        }
        $data = $raw['data'][0] ?? [];
        $registros = $data['processos'] ?? [];
        if ($status === 'nao_aplicavel') {
            return $this->bloco(['status' => 'INDISPONIVEL', 'mensagem' => $raw['_motivo'] ?? $this->motivoIndisponivel([])]);
        }
        foreach ($registros as &$registro) {
            $movimentos = $registro['ultimas_movimentacoes'] ?? [];
            if (! ($registro['movimentacoes_nao_servidas'] ?? true)) {
                $registro['total_movimentacoes'] = count($movimentos);
                $registro['ultima_movimentacao'] = isset($movimentos[0]) ? $movimentos[0]['data'].' — '.$movimentos[0]['movimento'] : '';
            }
            $registro['partes'] = implode('; ', array_map(fn ($p) => ($p['tipo'] ?? '').': '.($p['nome'] ?? ''), $registro['partes'] ?? []));
        }
        unset($registro);

        return $this->bloco(['status' => $status === 'sucesso' && $registros !== [] ? 'Positiva' : 'INDETERMINADO',
            'nada_consta' => false, 'total_registros' => count($registros), 'registros' => $registros,
            'total_detalhados' => count($registros) - ($data['fichas_truncadas'] ?? 0),
            'fichas_truncadas' => $data['fichas_truncadas'] ?? 0, 'acervo_historico' => true,
            'tem_mais_paginas' => false, 'pagina_atual' => 1, 'total_paginas' => 1,
            'mensagem' => 'Histórico cível SPROC, localizado por razão social e confirmado pelo CNPJ publicado quando pesquisado por parte. '
                .'Números antigos preservados; fichas não detalhadas continuam na relação. Não comprova ausência nem acompanhamento de processos atuais ou migrados.',
            'consultado_em' => now()->toIso8601String()]);
    }
}
