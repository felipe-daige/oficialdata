<?php

namespace App\Services\Consultas\Fontes\Advocacia;

class TjbaProjudiPrimeiroGrauFonte extends EsajProcessosFonteBase implements \App\Services\Consultas\Contracts\FonteFichaCompletavel, \App\Services\Consultas\Contracts\FonteReconheceNumero
{
    public function chave(): string
    {
        return 'tjba_projudi_primeiro_grau';
    }

    public function provider(): string
    {
        return 'tjba_projudi';
    }

    public function sistema(): string
    {
        return 'projudi';
    }

    public function slug(): string
    {
        return 'tjba-projudi/primeiro-grau';
    }

    protected function caderno(): string
    {
        return 'primeiro-grau';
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

    public function grausAtendidos(): array
    {
        return [1];
    }

    public function reconheceNumero(string $numeroCnj, ?string $sistema = null): bool
    {
        return $sistema === null || strtolower($sistema) === 'projudi';
    }

    public function aceitaBuscaPorOab(): bool
    {
        return true;
    }

    public function aceitaBuscaPorDocumento(): bool
    {
        return true;
    }

    public function pronta(): bool
    {
        return (bool) config('consultas.providers.tjba_projudi.habilitado') && filled(config('services.twocaptcha.key'))
            && in_array($this->chave(), (array) config('advocacia.fontes_publicas_liberadas'), true);
    }

    public function custoCreditos(): float
    {
        return (float) config('consultas.providers.tjba_projudi.custo_captcha', 0.04);
    }

    public function tetoDaRelacao(): ?int
    {
        return null;
    }

    public function aplicavelPara(array $alvo): bool
    {
        $p = $this->params($alvo);

        return ! empty($p['processo']) || ! empty($p['documento']) || ! empty($p['oab']) || ! empty($p['nome_parte']);
    }

    public function params(array $alvo): array
    {
        $params = parent::params($alvo);
        if (empty($params['processo']) && empty($params['documento']) && empty($params['oab'])) {
            $params['nome_parte'] = trim((string) ($alvo['nome_parte'] ?? $alvo['nome'] ?? $alvo['razao_social'] ?? ''));
        }

        return $params;
    }

    protected function chavesExtras(): array
    {
        // `janela_movimentacoes` e `eventos_janela` já vêm do pai; `eventos_nao_publicados` é o
        // recorte NOMEADO desta origem (1..13 no caso medido), o que torna o corte auditável.
        return array_merge(parent::chavesExtras(), ['advogados', 'ficha_url', 'sistema_origem', 'busca_nominal', 'identidade_confirmada', 'documentos_publicos', 'documentos_publicos_pendentes', 'eventos_nao_publicados']);
    }

    public function enderecoDaFicha(array $extras): ?string
    {
        $url = $extras['ficha_url'] ?? null;

        return is_string($url) && preg_match('~^https://projudi\.tjba\.jus\.br/projudi/listagens/DadosProcesso\?numeroProcesso=\d+$~', $url) ? $url : null;
    }

    public function normalizar(array $raw, string $status = 'sucesso'): array
    {
        $out = parent::normalizar($raw, $status);
        if (! isset($out[$this->chave()])) {
            return $out;
        }
        // O provider já percorreu a relação inteira; não oferecer compra de páginas repetidas.
        $out[$this->chave()]['tem_mais_paginas'] = false;
        $total = count($raw['data'][0]['processos'] ?? []);
        $out[$this->chave()]['total_detalhados'] = $total - (int) ($raw['data'][0]['fichas_truncadas'] ?? $total);
        $out[$this->chave()]['mensagem'] .= ' Pesquisa pública do Projudi restrita aos processos ativos. Não cobre sigilosos, arquivados ou outros sistemas.';
        $pendentes = array_sum(array_map(fn ($p) => (int) ($p['documentos_publicos_pendentes'] ?? 0), $raw['data'][0]['processos'] ?? []));
        if ($pendentes > 0) {
            $out[$this->chave()]['mensagem'] .= ' '.$pendentes.' documento(s) público(s) ainda sem texto confirmado. Os eventos permanecem disponíveis; anexos completos não estão comprovados.';
        }
        // 🔴 O recorte vai na frase, não só no `extras`: a ficha do Projudi pode começar acima do
        // evento 1 e o cliente precisa ler isso onde lê o resultado. Medido em 06/11/2026.
        $recortes = array_values(array_filter(array_map(
            fn ($p) => is_array($p['eventos_nao_publicados'] ?? null) ? $p['eventos_nao_publicados'] : null,
            $raw['data'][0]['processos'] ?? []
        )));
        if ($recortes !== []) {
            $faixas = array_unique(array_map(fn ($r) => $r['de'].' a '.$r['ate'], $recortes));
            $out[$this->chave()]['mensagem'] .= count($recortes) === 1
                ? ' A origem não publica os eventos '.reset($faixas).' deste processo; os demais vieram em sequência contínua.'
                : ' Em '.count($recortes).' processo(s) a origem não publica os eventos iniciais ('.implode('; ', $faixas).'); os demais vieram em sequência contínua.';
        }
        if ($raw['data'][0]['busca_nominal'] ?? false) {
            $out[$this->chave()]['mensagem'] .= ' Busca por nome: confirme a identidade das partes; homônimos podem aparecer.';
        }

        return $out;
    }
}
