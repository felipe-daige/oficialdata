<?php

namespace App\Services\Djen;

use App\Models\OabMonitorada;
use App\Models\Processo;
use App\Services\Consultas\FonteRegistry;
use App\Services\Consultas\Fontes\Advocacia\EsajProcessosFonteBase;
use App\Services\Consultas\ProviderResolver;
use App\Services\Consultas\Tjmt\ColetaPaginada;
use App\Services\Monitoramento\ParteDoProcesso;

/** Carteira da OAB pela busca do PRÓPRIO tribunal, nos estados marcados — só onde foi medida. */
class CarteiraTribunalOab
{
    private const MAX_PAGINAS = 40; // 25 × 40 = teto de 1.000 do portal

    public function __construct(private FonteRegistry $registry, private ProviderResolver $providers, private ProgressoOab $progresso, private TjbaMilitanciaCarteira $militancia, private ParteDoProcesso $partes) {}

    /** @return list<EsajProcessosFonteBase> */
    private function fontesDe(array $ufs, ?OabMonitorada $oab = null): array
    {
        return array_values(array_filter($this->registry->todas(), fn ($f) => $f instanceof EsajProcessosFonteBase
            && $f->aceitaBuscaPorOab() && $f->pronta()
            // Só o TJGO tem contrato de carteira por inscrição com letra homologado.
            && ($oab === null || ($f->chave() === 'tjgo_projudi_processos'
                ? ($oab->complemento ?? '') !== '' : ($oab->complemento ?? '') === ''))
            && in_array(VarreduraOab::UFS_TJ[$f->tribunaisAtendidos()[0] ?? ''] ?? null, $ufs, true)));
    }

    /** @return array<string, 'completa'|'parcial'|'intimacoes'> */
    public function cobertura(array $ufs, ?OabMonitorada $oab = null): array
    {
        $comBusca = array_map(fn ($f) => VarreduraOab::UFS_TJ[$f->tribunaisAtendidos()[0]], $this->fontesDe(array_values(VarreduraOab::UFS_TJ), $oab));

        return collect($ufs)->mapWithKeys(fn ($uf) => [$uf => in_array($uf, ['BA', 'GO', 'MT'], true) && (in_array($uf, $comBusca, true) || ($uf === 'BA' && ($oab === null || ($oab->complemento ?? '') === '') && config('monitoramento_oab.tjba_militancia')))
            ? 'parcial' : (in_array($uf, $comBusca, true) ? 'completa' : 'intimacoes')])->all();
    }

    /** @return array{fontes: int, processos: int} */
    public function buscar(OabMonitorada $oab, array $fontesPendentes = []): array
    {
        $fontes = $this->fontesDe($oab->estados ?? [$oab->uf], $oab);
        if ($fontesPendentes !== []) {
            $fontes = array_values(array_filter($fontes, fn ($f) => in_array($f->chave(), $fontesPendentes, true)));
        }
        $total = 0;
        $unidades = array_map(fn ($f) => ['sigla' => $f->siglaCurta(), 'nome' => $this->nomeDe($f)], $fontes);
        $militancia = $fontesPendentes === [] && ($oab->complemento ?? '') === '' && config('monitoramento_oab.tjba_militancia') && in_array('BA', $oab->estados ?? [$oab->uf], true);
        if ($militancia) {
            array_unshift($unidades, ['sigla' => 'TJBA', 'nome' => 'TJBA — Militância']);
        }
        $this->progresso->carteiraInicio($oab, $unidades);

        if ($militancia) {
            // Coleção validada antes de qualquer gravação; falha sobe ao job para retry.
            $relacao = $this->militancia->consultar($oab->uf.$oab->numero, '01/01/1900', now('America/Sao_Paulo')->format('d/m/Y'));
            $total += \Illuminate\Support\Facades\DB::transaction(function () use ($oab, $relacao) {
                $novos = 0;
                foreach ($relacao['processos'] as $item) {
                    $p = Processo::withoutGlobalScopes()->firstOrCreate(
                        ['user_id' => $oab->user_id, 'numero_cnj' => $item['processo']],
                        ['tribunal' => '8.05', 'monitorado' => false, 'primeira_vez_em' => now(), 'ultima_vez_visto_em' => now()],
                    );
                    $this->partes->herdarNaCarteiraOab($p);
                    $extras = $p->extras ?? [];
                    $extras['tjba_militancia'][$oab->uf.$oab->numero] = ['inicio' => $relacao['inicio'], 'fim' => $relacao['fim'], 'atuacoes' => $item['atuacoes']];
                    $p->update(['extras' => $extras]);
                    $novo = ! \Illuminate\Support\Facades\DB::table('oab_processos')->where('oab_monitorada_id', $oab->id)->where('processo_id', $p->id)->exists();
                    $oab->vincular($p->id, 'tribunal');
                    $novos += $novo ? 1 : 0;
                }

                return $novos;
            });
            $this->progresso->carteiraFonte($oab, 1, $unidades[1]['nome'] ?? null);
        }

        $falhaTjba = null;
        $continuar = false;
        $pendentes = [];
        foreach ($fontes as $i => $fonte) {
            try {
                $total += $this->daFonte($oab, $fonte);
            } catch (\Throwable $e) {
                // Um portal que cai não pode levar os outros junto: a busca semanal tenta de novo.
                report($e);
                if (array_intersect(['8.05', '8.09', '8.11'], $fonte->tribunaisAtendidos())) {
                    $falhaTjba = $e;
                }
            }
            $checkpoint = match ($fonte->chave()) {
                'tjgo_projudi_processos' => $oab->carteira_tjgo,
                'tjmt_processos' => $oab->carteira_tjmt,
                default => null,
            };
            if (isset($checkpoint['concluida']) && ! $checkpoint['concluida']) {
                $continuar = true;
                $pendentes[] = $fonte->chave();
                $this->progresso->carteiraFonte($oab, $i + ($militancia ? 1 : 0), $this->nomeDe($fonte));

                continue;
            }
            $feitos = $i + 1 + ($militancia ? 1 : 0);
            $this->progresso->carteiraFonte($oab, $feitos, $unidades[$feitos]['nome'] ?? null);
        }

        if ($falhaTjba !== null) {
            throw new \RuntimeException('A busca da carteira no tribunal não foi concluída; os vínculos já encontrados foram preservados.', 0, $falhaTjba);
        }
        if ($continuar) {
            return ['fontes' => count($unidades), 'processos' => $total, 'continuar' => true, 'fontes_pendentes' => $pendentes];
        }
        $oab->update(['carteira_buscada_em' => now()]);
        $this->progresso->carteiraFim($oab);

        return ['fontes' => count($unidades), 'processos' => $total];
    }

    /** `TJSP-1` → `TJSP 1º grau`: o que a frase do cartão diz que está rodando. */
    private function nomeDe(EsajProcessosFonteBase $fonte): string
    {
        if ($fonte->chave() === 'tjgo_projudi_processos') {
            return 'TJGO — Projudi público, 1º e 2º grau';
        }

        if ($fonte->chave() === 'tjmt_processos') {
            return 'TJMT — Consulta Processual, 1º e 2º grau';
        }

        return explode('-', $fonte->siglaCurta())[0].' '.($fonte->grausAtendidos()[0] ?? 1).'º grau';
    }

    private function daFonte(OabMonitorada $oab, EsajProcessosFonteBase $fonte): int
    {
        if ($fonte->chave() === 'tjmt_processos') {
            return $this->daFonteTjmt($oab, $fonte);
        }
        if ($fonte->chave() === 'tjgo_projudi_processos') {
            return config('monitoramento_oab.tjgo_incluir_arquivados', true)
                ? $this->daFonteTjgoComArquivados($oab, $fonte)
                : $this->daFonteTjgo($oab, $fonte);
        }

        $total = 0;
        $provider = $this->providers->resolver($fonte->provider());
        for ($pagina = 1; $pagina <= self::MAX_PAGINAS; $pagina++) {
            $params = $fonte->params(['oab' => $oab->uf.$oab->numero.($oab->complemento ?? ''), 'pagina' => $pagina]) + ['somente_relacao' => true];
            $r = $provider->consultar($fonte->slug(), $params);
            if ($r->status !== 'sucesso') {
                if ($r->status !== 'nao_encontrado' && array_intersect(['8.05', '8.09', '8.11'], $fonte->tribunaisAtendidos())) {
                    throw new \RuntimeException('A origem não confirmou a consulta da carteira OAB.');
                }
                break;
            }
            $dados = $r->raw['data'][0] ?? [];
            if ($fonte->chave() === 'tjba_projudi_primeiro_grau') {
                $itens = $dados['processos'] ?? null;
                $numeros = is_array($itens) ? array_map(fn ($item) => preg_replace('/\D/', '', (string) ($item['processo'] ?? '')), $itens) : [];
                if (! is_array($itens) || ($dados['relacao_truncada'] ?? null) !== false
                    || ! isset($dados['total_encontrado']) || count($itens) !== (int) $dados['total_encontrado']
                    || count(array_unique($numeros)) !== count($numeros)
                    || array_filter($numeros, fn ($numero) => strlen($numero) !== 20 || substr($numero, 13, 3) !== '805')) {
                    throw new \RuntimeException('A relação Projudi não confirmou todos os processos únicos da carteira OAB.');
                }
            }
            foreach ($dados['processos'] ?? [] as $item) {
                $total += $this->entrar($oab, (string) ($item['processo'] ?? ''), $fonte, $item) ? 1 : 0;
            }
            // Projudi TJBA já coleta todas as páginas numa chamada. Não repetir a carteira
            // inteira e seu captcha para cada página que a origem informou.
            $relacaoIntegral = ($dados['relacao_truncada'] ?? null) === false
                && count($dados['processos'] ?? []) >= (int) ($dados['total_encontrado'] ?? PHP_INT_MAX);
            if ($relacaoIntegral || $pagina >= (int) ($dados['paginas'] ?? 1)) {
                break;
            }
        }

        return $total;
    }

    private function daFonteTjmt(OabMonitorada $oab, EsajProcessosFonteBase $fonte): int
    {
        $inscricao = $oab->oab()->paraDjen();
        $estado = $oab->carteira_tjmt ?? [];
        if (! ColetaPaginada::corresponde($estado, $inscricao) || ($estado['concluida'] ?? false)) {
            $estado = ColetaPaginada::iniciar($inscricao);
        }
        $provider = $this->providers->resolver($fonte->provider());
        $total = 0;
        for ($etapa = 0; $etapa < ColetaPaginada::PAGINAS_POR_LOTE; $etapa++) {
            $r = $provider->consultar($fonte->slug(), $fonte->params(['oab' => $inscricao,
                'pagina' => $estado['proxima_pagina']]) + ['somente_relacao' => true]);
            if (! in_array($r->status, ['sucesso', 'nao_encontrado'], true)) {
                throw new \RuntimeException('O TJMT não confirmou a consulta da carteira OAB.');
            }
            $dados = $r->raw['data'][0] ?? [];
            $anterior = $oab->carteira_tjmt;
            $estado = ColetaPaginada::avancar($estado, $dados, $fonte->paginaMaximaConsultavel());
            $total += \Illuminate\Support\Facades\DB::transaction(function () use ($dados, $oab, $fonte, $estado, $anterior) {
                $atual = OabMonitorada::lockForUpdate()->find($oab->id);
                if (! $atual || $atual->status !== 'ativa' || $atual->oab()->paraDjen() !== $oab->oab()->paraDjen()
                    || $atual->estados !== $oab->estados || $atual->carteira_tjmt != $anterior) {
                    throw new \RuntimeException('A inscrição ou a coleta mudou durante a consulta; resposta antiga descartada.');
                }
                $novos = 0;
                foreach ($dados['processos'] as $item) {
                    $novos += $this->entrar($oab, $item['processo'], $fonte, $item) ? 1 : 0;
                }
                $atual->update(['carteira_tjmt' => $estado]);
                $oab->setAttribute('carteira_tjmt', $estado);

                return $novos;
            });
            if ($estado['concluida']) {
                break;
            }
        }

        return $total;
    }

    /** Quatro páginas por job, até a última página anunciada, com checkpoint transacional. */
    private function daFonteTjgo(OabMonitorada $oab, EsajProcessosFonteBase $fonte): int
    {
        $inscricao = $oab->oab()->paraDjen();
        $estado = $oab->carteira_tjgo ?? [];
        if (($estado['inscricao'] ?? '') !== $inscricao || ($estado['concluida'] ?? false)) {
            $estado = ['inscricao' => $inscricao, 'proxima_pagina' => 1, 'concluida' => false, 'restritos' => 0];
        }
        // Retoma também checkpoints interrompidos pelo antigo teto de quarenta páginas.
        $estado['limitada'] = false;
        $inicio = max(1, (int) ($estado['proxima_pagina'] ?? 1));
        $total = 0;
        $provider = $this->providers->resolver($fonte->provider());
        for ($pagina = $inicio; $pagina <= $inicio + 3; $pagina++) {
            $r = $provider->consultar($fonte->slug(), $fonte->params(['oab' => $inscricao, 'pagina' => $pagina, 'carteira_oab' => true]));
            if ($r->status !== 'sucesso') {
                throw new \RuntimeException('O TJGO não confirmou a consulta da carteira OAB.');
            }
            $dados = $r->raw['data'][0] ?? [];
            $itens = $dados['processos'] ?? null;
            $numeros = is_array($itens) ? array_map(fn ($item) => is_array($item) ? preg_replace('/\D/', '', (string) ($item['processo'] ?? '')) : '', $itens) : [];
            if (! is_array($itens) || ! array_is_list($itens)
                || ($dados['pagina_atual'] ?? null) !== $pagina
                || ! is_int($dados['paginas'] ?? null) || $dados['paginas'] < $pagina
                || (isset($estado['paginas']) && $estado['paginas'] !== $dados['paginas'])
                || ($dados['fichas_truncadas'] ?? null) !== 0
                || ! is_int($dados['resultados_restritos'] ?? null) || $dados['resultados_restritos'] < 0
                || count(array_unique($numeros)) !== count($numeros)
                || array_filter($numeros, fn ($numero) => strlen($numero) !== 20 || substr($numero, 13, 3) !== '809')
                || array_filter($itens, fn ($item) => ! empty($item['leitura_rasa']) || ! empty($item['ficha_restrita']))) {
                throw new \RuntimeException('O TJGO não confirmou a página e as fichas públicas completas da carteira OAB.');
            }
            $estado = array_merge($estado, ['pagina_atual' => $pagina, 'paginas' => $dados['paginas'],
                'proxima_pagina' => $pagina + 1, 'restritos' => ($estado['restritos'] ?? 0) + $dados['resultados_restritos'],
                'concluida' => $pagina >= $dados['paginas'],
                'limitada' => false]);
            $total += \Illuminate\Support\Facades\DB::transaction(function () use ($itens, $oab, $fonte, $estado) {
                $novos = 0;
                foreach ($itens as $item) {
                    $novos += $this->entrar($oab, $item['processo'], $fonte, $item) ? 1 : 0;
                }
                $oab->update(['carteira_tjgo' => $estado]);

                return $novos;
            });
            if ($estado['concluida']) {
                break;
            }
        }

        return $total;
    }

    /** Dois recortes com checkpoints próprios, quatro páginas por job até concluir ambos. */
    private function daFonteTjgoComArquivados(OabMonitorada $oab, EsajProcessosFonteBase $fonte): int
    {
        $inscricao = $oab->oab()->paraDjen();
        $estado = $oab->carteira_tjgo ?? [];
        if (($estado['versao'] ?? 1) !== 2 || ($estado['inscricao'] ?? '') !== $inscricao || ($estado['concluida'] ?? false)) {
            // A primeira coleta da versão2 reinicia os recortes, preservando todos os vínculos existentes.
            $estado = ['versao' => 2, 'inscricao' => $inscricao, 'recorte' => 'arquivado', 'proxima_pagina' => 1,
                'paginas_lidas' => 0, 'restritos' => 0, 'concluida' => false, 'recortes' => []];
        }
        // Mantém página e recorte dos checkpoints limitados pela versão anterior.
        $estado['limitada'] = false;
        $provider = $this->providers->resolver($fonte->provider());
        $total = 0;
        for ($etapa = 0; $etapa < 4; $etapa++) {
            $recorte = $estado['recorte'];
            $pagina = (int) $estado['proxima_pagina'];
            $alvo = ['oab' => $inscricao, 'pagina' => $pagina, 'carteira_oab' => true];
            if ($recorte === 'arquivado') {
                $alvo['status_processo'] = 'arquivado';
            }
            $r = $provider->consultar($fonte->slug(), $fonte->params($alvo));
            $dados = $r->raw['data'][0] ?? [];
            $itens = $dados['processos'] ?? null;
            $numeros = is_array($itens) ? array_map(fn ($item) => is_array($item) ? preg_replace('/\\D/', '', (string) ($item['processo'] ?? '')) : '', $itens) : [];
            $anterior = $estado['recortes'][$recorte]['paginas'] ?? null;
            if ($r->status !== 'sucesso' || ! is_array($itens) || ! array_is_list($itens)
                || ($dados['pagina_atual'] ?? null) !== $pagina
                || ! is_int($dados['paginas'] ?? null) || $dados['paginas'] < $pagina
                || ($anterior !== null && $anterior !== $dados['paginas'])
                || ($dados['fichas_truncadas'] ?? null) !== 0
                || ! is_int($dados['resultados_restritos'] ?? null) || $dados['resultados_restritos'] < 0
                || count(array_unique($numeros)) !== count($numeros)
                || array_filter($numeros, fn ($numero) => strlen($numero) !== 20 || substr($numero, 13, 3) !== '809')
                || array_filter($itens, fn ($item) => ! empty($item['leitura_rasa']) || ! empty($item['ficha_restrita']))) {
                throw new \RuntimeException('O TJGO não confirmou a página completa e o total estável do recorte; vínculos preservados.');
            }
            $fimRecorte = $pagina >= $dados['paginas'];
            $estado['recortes'][$recorte] = ['pagina_atual' => $pagina, 'paginas' => $dados['paginas'],
                'concluida' => $fimRecorte, 'restritos' => ($estado['recortes'][$recorte]['restritos'] ?? 0) + $dados['resultados_restritos']];
            $estado['pagina_atual'] = $pagina;
            $estado['paginas'] = $dados['paginas'];
            $estado['paginas_lidas']++;
            $estado['restritos'] += $dados['resultados_restritos'];
            $estado['proxima_pagina'] = $pagina + 1;
            $estado['concluida'] = $fimRecorte && $recorte === 'padrao';
            if ($fimRecorte && $recorte === 'arquivado') {
                $estado['recorte'] = 'padrao';
                $estado['proxima_pagina'] = 1;
            }
            $total += \Illuminate\Support\Facades\DB::transaction(function () use ($itens, $oab, $fonte, $estado) {
                $novos = 0;
                foreach ($itens as $item) {
                    $novos += $this->entrar($oab, $item['processo'], $fonte, $item) ? 1 : 0;
                }
                $oab->update(['carteira_tjgo' => $estado]);

                return $novos;
            });
            if ($estado['concluida']) {
                break;
            }
        }

        return $total;
    }

    private function entrar(OabMonitorada $oab, string $formatado, EsajProcessosFonteBase $fonte, array $registro = []): bool
    {
        $numero = preg_replace('/\D/', '', $formatado);
        if (strlen($numero) !== 20) {
            return false;
        }

        $grauDoRegistro = in_array($fonte->chave(), ['tjgo_projudi_processos', 'tjmt_processos'], true);
        $dadosTjgo = $grauDoRegistro ? $fonte->dadosProcessoDe($registro) : [];
        $p = Processo::withoutGlobalScopes()->firstOrCreate(
            ['user_id' => $oab->user_id, 'numero_cnj' => $numero],
            ['numero_formatado' => $formatado, 'tribunal' => RegistrarComunicacoesDjen::segmentoDe($numero),
                'grau' => $grauDoRegistro ? ($dadosTjgo['grau'] ?? null) : ($fonte->grausAtendidos()[0] ?? 1), 'fonte_chave' => $fonte->chave(), 'monitorado' => false,
                'primeira_vez_em' => now(), 'ultima_vez_visto_em' => now()] + $dadosTjgo,
        );

        $this->partes->herdarNaCarteiraOab($p);
        $novo = ! \Illuminate\Support\Facades\DB::table('oab_processos')->where('oab_monitorada_id', $oab->id)->where('processo_id', $p->id)->exists();
        $oab->vincular($p->id, 'tribunal');

        return $novo;
    }
}
