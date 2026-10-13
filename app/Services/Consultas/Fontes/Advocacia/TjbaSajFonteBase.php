<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteAcervoHistorico;

/** Legado SAJ da API oficial; consulta histórica, sem promessa de atualização para monitoramento. */
abstract class TjbaSajFonteBase extends EsajProcessosFonteBase implements FonteAcervoHistorico
{
    public function provider(): string
    {
        return 'tjba_saj';
    }

    public function slug(): string
    {
        return 'tjba-saj/'.$this->caderno();
    }

    protected function tribunal(): string
    {
        return 'tjba';
    }

    protected function estadoPorExtenso(): string
    {
        return 'da Bahia';
    }

    public function tribunaisAtendidos(): array
    {
        return ['8.05'];
    }

    public function aceitaBuscaPorOab(): bool
    {
        return true;
    }

    public function pronta(): bool
    {
        return (bool) config('consultas.providers.tjba_saj.habilitado', false)
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas', []), true);
    }

    public function params(array $alvo): array
    {
        $params = parent::params($alvo);
        if (empty($params['processo']) && empty($params['documento']) && empty($params['oab'])) {
            $params['nome_parte'] = trim((string) ($alvo['nome_parte'] ?? $alvo['nome'] ?? $alvo['razao_social'] ?? ''));
        }

        return $params;
    }

    public function aplicavelPara(array $alvo): bool
    {
        $params = $this->params($alvo);

        return ! empty($params['processo']) || ! empty($params['documento']) || ! empty($params['oab']) || ! empty($params['nome_parte']);
    }

    protected function chavesExtras(): array
    {
        return array_merge(parent::chavesExtras(), ['codigo', 'sistema_origem', 'acervo_historico', 'busca_nominal', 'identidade_confirmada']);
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        // O resumo e-SAJ espera partes legíveis; o payload oficial estruturado fica no raw/comprovante.
        foreach ($raw['data'][0]['processos'] ?? [] as $i => $registro) {
            $raw['data'][0]['processos'][$i]['partes'] = implode('; ', array_map(
                fn ($p) => trim(($p['tipo'] ?? '').': '.($p['nome'] ?? '')),
                (array) ($registro['partes'] ?? []),
            ));
        }
        $saida = parent::normalizar($raw, $status);
        $saida[$this->chave()]['mensagem'] = trim(($saida[$this->chave()]['mensagem'] ?? '').' Acervo histórico do SAJ: não comprova movimentações atuais dos processos migrados. Busca por nome exige conferir a identidade das partes.');
        if ($raw['data'][0]['relacao_truncada'] ?? false) {
            $saida[$this->chave()]['mensagem'] .= ' A relação atingiu o limite de leitura; refine a pesquisa.';
        }

        return $saida;
    }

    public function movimentacoesDe(array $registro): array
    {
        $movs = parent::movimentacoesDe($registro);
        usort($movs, fn ($a, $b) => strcmp($b['data'], $a['data']));

        return $movs;
    }

    public function tetoDaRelacao(): ?int
    {
        return max(1, (int) config('consultas.providers.tjba_saj.max_processos', 2000));
    }
}
