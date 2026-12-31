<?php

namespace App\Support\Egresso;

/**
 * Ponto de egresso → Declaracao, derivada das flags de hoje. Uma regra por família.
 *
 * 🔴 Cada ramo é a tradução LITERAL do que o provider fazia antes de migrar — o
 * `EgressoCaracterizacaoTest` é quem prova. Mudar um ramo é mudar o egresso de alguém.
 */
final class Catalogo
{
    /** Pontos que não são fonte do FonteRegistry mas saem para a rede. */
    public static function auxiliares(): array
    {
        $pontos = ['tjrj_certidoes', 'tjrj_certidoes_captcha', 'portal_transparencia_waf', 'rpa_navegador', 'crf_fgts', 'jucer_smoke', 'tjgo_ficha_publica_numero', 'tjgo_publicacoes_cnj', 'tjgo_servicos_publicos', 'tjgo_proad_publico', 'tjgo_certidoes', 'seeu_publico'];

        $pontos[] = 'onr_mapa';

        // TRF4: um ponto para o provider inteiro (os dois graus falam com o mesmo host).
        $pontos[] = 'trf4_consulta';

        // CEAT Digital pelo app de certidões do PJe: um ponto por TRT, porque a borda decide por
        // tribunal (ver `PjeCertidoesProvider::ponto`).
        foreach ((array) config('consultas.providers.pje_certidoes.trts', []) as $trt) {
            $pontos[] = 'trt'.(int) $trt.'_pje_certidoes';
        }
        if (config('consultas.providers.ceat_trt2_fisico.ativo')) {
            $pontos[] = 'trt2_ceat_fisico';
        }

        if (config('consultas.providers.ceat_trt15.ativo')) {
            $pontos[] = 'trt15_ceat_fisico';
        }

        if (config('consultas.providers.ceat_trt21.ativo')) {
            $pontos[] = 'trt21_ceat';
        }

        foreach (array_keys((array) config('consultas.providers.ceat_legado.portais', [])) as $trt) {
            $pontos[] = 'trt'.(int) $trt.'_ceat_legado';
        }

        // CEAT física pelo nó `rpa-ceat` (a saída é do COMPOSE, não do Laravel).
        foreach ((array) config('consultas.providers.ceat_rpa.trts', []) as $trt) {
            $pontos[] = 'trt'.(int) $trt.'_ceat_rpa';
        }

        foreach ((array) config('consultas.providers.esaj.portais', []) as $tribunal => $portal) {
            if (is_array($portal) && isset($portal['consulta_unificada'])) {
                $pontos[] = $tribunal.'_esaj_porta_eproc';
            }
        }

        return $pontos;
    }

    public static function declaracao(string $ponto): Declaracao
    {
        if ($ponto === 'onr_mapa') {
            return new Declaracao('onr_mapa', []);
        }

        // Consulta Processual do TRF4, 21/12/2026: o IP da VPS leva `500` com corpo vazio em todo
        // pedido (até `acao=principal`); pela ISP BR o mesmo pedido volta `200` com o formulário.
        // Busca, Turnstile aceito e fichas saem pela mesma saída. Sem ela, recusa.
        if ($ponto === 'trf4_consulta') {
            return config('consultas.providers.trf4_consulta.proxy_isp', true)
                ? new Declaracao('trf4', ['isp'], 'recusa', prontaExige: 'isp')
                : new Declaracao('trf4');
        }

        if ($ponto === 'cndt') {
            return new Declaracao('certidoes', config('rpa.cndt.via_proxy_residencial') ? ['residencial'] : []);
        }

        if (preg_match('/^(\w+?)_pje_consulta_api_(\w+)$/', $ponto, $m)) {
            $portal = config("consultas.providers.pje_consulta_api.portais.{$m[1]}");
            $flag = is_array($portal) ? (bool) ($portal['via_proxy_residencial'] ?? true) : true;

            // O pronta() do PJe exige o residencial ligado mesmo em TRT direto (congelado).
            return new Declaracao('trts', $flag ? ['residencial'] : [], 'direto', prontaExige: 'residencial');
        }

        // CEAT do TRT15 (sistema próprio): barra o IPv4 da VPS — residencial, e sem ele recusa.
        // TRT21: o token do AWS WAF é amarrado ao IP que o resolveu — residencial dos dois lados.
        if ($ponto === 'trt15_ceat_fisico' || $ponto === 'trt21_ceat') {
            return new Declaracao('trts', ['residencial'], 'recusa', prontaExige: 'residencial');
        }

        if (preg_match('/^trt(\d+)_ceat_legado$/', $ponto, $m)) {
            // O reCAPTCHA Enterprise do TRT1 reprova o score do datacenter: token e pedido saem pela
            // MESMA sessão residencial, e sem ela o ponto recusa. O TRT3 (captcha de imagem) sai direto.
            return in_array((int) $m[1], array_map('intval', (array) config('consultas.providers.ceat_legado.trts_residencial', [])), true)
                ? new Declaracao('trts', ['residencial'], 'recusa', prontaExige: 'residencial')
                : new Declaracao('trts');
        }

        if (preg_match('/^trt(\d+)_pje_certidoes$/', $ponto, $m)) {
            // Medido no IPv4 em 2026-09-28: quem barra o datacenter só responde pelo residencial,
            // então sem ele RECUSA (não sai direto para levar 403); os demais saem direto.
            $residencial = in_array((int) $m[1], array_map('intval', (array) config('consultas.providers.pje_certidoes.trts_residencial', [])), true);

            return $residencial
                ? new Declaracao('trts', ['residencial'], 'recusa', prontaExige: 'residencial')
                : new Declaracao('trts');
        }

        // PJe 1.x atrás do AWS WAF (TJPE, 14/11/2026): a borda desafia o IP de datacenter (`202` vazio
        // em todo pedido direto) e deixa passar o residencial (6/6 `200`, sem token). Sem ele, recusa.
        if (preg_match('/^(\w+?)_pje_(primeiro|segundo)_grau$/', $ponto, $m)
            && (bool) config("consultas.providers.pje_legado.portais.{$m[1]}.via_proxy_residencial", false)) {
            return new Declaracao('pje', ['residencial'], 'recusa', prontaExige: 'residencial');
        }

        // PJe Consulta Pública 2.x do TJBA, 15/12/2026: o 2º grau exige saída ISP BR.
        if (preg_match('/^(\w+?)_pje_(primeiro|segundo)_grau$/', $ponto, $m)
            && config("consultas.providers.pje_consulta_publica.portais.{$m[1]}.{$m[2]}-grau.proxy_isp", false)) {
            return new Declaracao('pje', ['isp'], 'recusa');
        }

        if (preg_match('/^(\w+?)_esaj_porta_eproc$/', $ponto)) {
            return new Declaracao('esaj', ['oracle', 'residencial'], 'recusa');
        }

        if (preg_match('/^(\w+?)_esaj_\w+$/', $ponto, $m)) {
            $portal = config("consultas.providers.esaj.portais.{$m[1]}");

            // `via_proxy` do e-SAJ é a ORACLE, não o residencial.
            return new Declaracao('esaj', is_array($portal) && ($portal['via_proxy'] ?? false) ? ['oracle'] : []);
        }

        if (preg_match('/^(\w+?)_eproc_(\w+)$/', $ponto, $m)) {
            $portal = config('consultas.providers.eproc.portais.'.$m[1].'.'.str_replace('_', '-', $m[2]));
            $portal = is_array($portal) ? $portal : [];

            if ($portal['via_proxy_residencial'] ?? false) {
                return new Declaracao('eproc', ['residencial'], 'recusa', prontaExige: 'residencial');
            }

            return new Declaracao('eproc', ($portal['via_proxy'] ?? false) ? ['oracle'] : []);
        }

        // CEAT física pelo nó `rpa-ceat` (a saída é do compose, pela ponte local do nó). TRT5 e TRT11
        // barram o IPv4 (`403`). TRT5 bloqueia também IP de fora do Brasil (`/acesso-localizacao-atual`)
        // — só o residencial `country-br` passa. TRT11 aceita o ISP (IP fixo, custo fixo, sem GB).
        // TRT7 (API) e TRT18 (Seam) respondem ao IPv4 direto. Medido em 2026-09-29.
        if (preg_match('/^trt(\d+)_ceat_rpa$/', $ponto, $m)) {
            return match ((int) $m[1]) {
                5 => new Declaracao('trts', ['residencial'], 'recusa', prontaExige: 'residencial', onde: 'compose'),
                11 => new Declaracao('trts', ['isp'], 'recusa', prontaExige: 'isp', onde: 'compose'),
                default => new Declaracao('trts', [], onde: 'compose'),
            };
        }

        // SEFA-PR (`SefazPrCndProvider`): direto, porque o residencial não tunela `.gov.br` (403 no
        // CONNECT, medido em 31/10/2026). `exige_residencial` manda token E pedido pela MESMA sessão
        // residencial, e sem ela recusa: sair direto com o token de outro IP seria recusa garantida.
        if ($ponto === 'sefaz_pr_cnd') {
            return (bool) config('consultas.providers.sefaz_pr.exige_residencial', false)
                ? new Declaracao('certidoes', ['residencial'], 'recusa')
                : new Declaracao('certidoes');
        }

        if ($ponto === 'seeu_publico') {
            return new Declaracao('projudi', ['residencial'], 'recusa', prontaExige: 'residencial');
        }

        if ($ponto === 'tjgo_certidoes') {
            return new Declaracao('certidoes', ['residencial'], 'recusa', prontaExige: 'residencial');
        }

        if ($ponto === 'tjgo_proad_publico') {
            return new Declaracao('direto');
        }
        if (in_array($ponto, ['tjgo_ficha_publica_numero', 'tjgo_publicacoes_cnj', 'tjgo_servicos_publicos'], true)) {
            return new Declaracao('projudi');
        }

        if ($ponto === 'tjgo_projudi_processos' || preg_match('/^\w+?_projudi_\w+$/', $ponto)) {
            return new Declaracao('projudi', ['residencial'], 'recusa', prontaExige: 'residencial');
        }

        $tjrjViaProxy = (bool) config('consultas.providers.tjrj_certidoes.via_proxy', false);

        return match ($ponto) {
            'tjrj_certidoes' => new Declaracao('certidoes', $tjrjViaProxy ? ['oracle'] : []),
            // O 2Captcha recebe `rpa.proxy` CRU e decide por `ativo` lá dentro (congelado).
            'tjrj_certidoes_captcha' => new Declaracao('certidoes', $tjrjViaProxy ? ['oracle'] : [], exigeAtivo: false),
            // O CapSolver recebe `rpa.proxy` CRU e NÃO olha `ativo` (congelado — decisão pendente).
            'portal_transparencia_waf' => new Declaracao('captcha', ['oracle'], exigeAtivo: false),
            'crf_fgts' => new Declaracao('certidoes', ['isp'], onde: 'compose'),
            // `jucer:smoke-login` só roda com a saída BR ligada (gate, não requisição própria).
            'jucer_smoke' => new Declaracao('rpa', ['oracle']),
            'rpa_navegador' => new Declaracao('rpa', ['oracle'], onde: 'compose'),
            default => new Declaracao('outros'),
        };
    }
}
