<?php

namespace App\Services\Consultas\Fontes\Advocacia;

use App\Services\Consultas\Contracts\FonteReconheceNumero;

abstract class TjbaPjeFonteBase extends EsajProcessosFonteBase implements FonteReconheceNumero
{
    public function provider(): string
    {
        return 'tjba_pje';
    }

    public function sistema(): string
    {
        return 'pje';
    }

    public function grausAtendidos(): array
    {
        return [$this->caderno() === 'primeiro-grau' ? 1 : 2];
    }

    public function slug(): string
    {
        return 'tjba-pje/'.$this->caderno();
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

    public function reconheceNumero(string $numeroCnj, ?string $sistema = null): bool
    {
        return $sistema === null || strtolower($sistema) === 'pje';
    }

    public function aceitaBuscaPorOab(): bool
    {
        return (bool) config('consultas.providers.tjba_pje.busca_partes_habilitada', false);
    }

    public function aceitaBuscaPorDocumento(): bool
    {
        return (bool) config('consultas.providers.tjba_pje.busca_partes_habilitada', false);
    }

    public function pronta(): bool
    {
        return (bool) config('consultas.providers.tjba_pje.habilitado') && filled(config('services.twocaptcha.key'))
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas'), true);
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.providers.tjba_pje.custo_captcha', 0.04);
    }

    public function params(array $alvo): array
    {
        $p = parent::params($alvo);
        if (empty($p['processo']) && empty($p['documento']) && empty($p['oab'])) {
            $p['nome_parte'] = trim((string) ($alvo['nome_parte'] ?? $alvo['nome'] ?? $alvo['razao_social'] ?? ''));
        }
        // Vigilância: só a autuação recente, para não refazer a partição inteira todo dia.
        if (empty($p['processo']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($alvo['autuacao_desde'] ?? ''))) {
            $p['autuacao_desde'] = $alvo['autuacao_desde'];
        }

        return $p;
    }

    public function aplicavelPara(array $alvo): bool
    {
        $p = $this->params($alvo);

        return ! empty($p['processo']) || ($this->aceitaBuscaPorDocumento()
            && (! empty($p['documento']) || ! empty($p['oab']) || ! empty($p['nome_parte'])));
    }

    protected function chavesExtras(): array
    {
        return array_merge(parent::chavesExtras(), ['sistema_origem', 'busca_nominal', 'identidade_confirmada']);
    }

    /** Sem teto: o provider particiona por data de autuação e declara o que ficar pendente. */
    public function tetoDaRelacao(): ?int
    {
        return null;
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $out = parent::normalizar($raw, $status);
        if ($raw['data'][0]['relacao_truncada'] ?? false) {
            $out[$this->chave()]['mensagem'] .= ' Lista possivelmente incompleta: algum período de autuação tem mais processos do que a consulta pública exibe. Os processos listados são reais.';
        }
        if ($raw['data'][0]['processos'][0]['busca_nominal'] ?? false) {
            $out[$this->chave()]['mensagem'] .= ' Busca por nome: confirme a identidade das partes; homônimos podem aparecer.';
        }

        return $out;
    }

    public function movimentacoesDe(array $registro): array
    {
        $out = parent::movimentacoesDe($registro);
        usort($out, fn ($a, $b) => strcmp($b['data'], $a['data']));

        return $out;
    }
}
