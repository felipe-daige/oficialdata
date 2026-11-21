@php
    $catalogo = \App\Support\Landing\FerramentasPublicas::all();
    $permitidos = array_column($destinosInicio, 'href');
    $grupos = [
        'consultas' => ['Nova consulta' => \App\Support\ConsultaPorAlvo::entrada(), 'Histórico' => '/app/consulta/historico'],
        'investigacao' => ['Abrir investigação' => '/app/investigacao', 'Busca de bens' => '/app/bens'],
        'calculadoras' => ['Atualizar valor' => '/app/atualizacao-judicial/novo?fluxo=atualizacao', 'Cumprimento de sentença' => '/app/atualizacao-judicial/novo?fluxo=sentenca', 'Custas processuais' => '/app/custo-processo/novo', 'Simular regime tributário' => '/app/calculos/regimes-tributarios'],
        'monitoramento' => ['Processos' => '/app/processos', 'Prazos e audiências' => '/app/prazos', 'Vigiar CPF/CNPJ' => '/app/vigilancia', 'OAB' => '/app/oab', 'CNPJs' => '/app/monitoramento'],
        'relatorios' => ['Relatórios de pessoa ou empresa' => '/app/relatorios'],
        'escritorio' => ['Mensagens da equipe' => '/app/mensagens', 'Tarefas e equipe' => '/app/tarefas', 'Conversas' => '/app/tarefas?aba=conversas', 'Clientes' => '/app/clientes', 'Arquivos' => '/app/arquivos', 'Equipe e acessos' => '/app/perfil/equipe'],
    ];
    $atorInicio = app()->bound(\App\Support\AccountContext::class) ? app(\App\Support\AccountContext::class)->actor() : auth()->user();
    if (! \App\Services\Relatorios\RelatorioPedidoService::liberadoPara($atorInicio)) {
        unset($grupos['relatorios']);
    } else {
        $grupos['relatorios'] = ['Essencial' => '/app/relatorios?tipo=essencial'];
        if (\App\Services\Relatorios\RelatorioPedidoService::completoLiberado($atorInicio)) {
            $grupos['relatorios']['Completo'] = '/app/relatorios?tipo=completo';
        }
        if ($atorInicio?->is_admin) {
            $grupos['relatorios']['Busca de bens'] = '/app/relatorios?tipo=bens';
        }
        if (\App\Services\Relatorios\RelatorioPedidoService::inquilinoLiberado($atorInicio)) {
            $grupos['relatorios']['Inquilino'] = '/app/relatorios?tipo=inquilino';
        }
        if (\App\Services\Relatorios\PedidoRelatorioImovel::liberadoPara($atorInicio)) {
            $grupos['relatorios']['Compra de imóvel'] = '/app/relatorios?tipo=imovel';
        }
        $grupos['relatorios']['Seus relatórios'] = '/app/relatorios/historico';
    }
    // A visão organiza a rotina; os gates abaixo continuam decidindo o acesso real.
    if ($visao === 'contador') {
        unset($grupos['monitoramento']);
        $grupos['consultas']['Monitorar CNPJs'] = '/app/monitoramento';
        unset($grupos['investigacao']['Busca de bens']);
        $grupos['calculadoras'] = ['Simular regime tributário' => '/app/calculos/regimes-tributarios'];
        $grupos['fiscal'] = ['Importar EFD' => '/app/importacao/efd', 'Importar XML' => '/app/importacao/xml', 'Notas fiscais' => '/app/notas', 'Clearance' => '/app/clearance/notas', 'BI fiscal' => '/app/bi/dashboard'];
        if (isset($grupos['relatorios'])) {
            unset($grupos['relatorios']['Busca de bens'], $grupos['relatorios']['Inquilino'], $grupos['relatorios']['Compra de imóvel']);
        }
        $ordemGrupos = ['consultas', 'fiscal', 'investigacao', 'calculadoras', 'relatorios', 'escritorio'];
    } elseif ($visao === 'imobiliaria') {
        unset($grupos['monitoramento'], $grupos['calculadoras']);
        if (isset($grupos['relatorios'])) {
            $ordemRelatorios = ['Inquilino', 'Compra de imóvel', 'Essencial', 'Completo', 'Busca de bens', 'Seus relatórios'];
            $grupos['relatorios'] = array_replace(array_intersect_key(array_fill_keys($ordemRelatorios, null), $grupos['relatorios']), $grupos['relatorios']);
        }
        $ordemGrupos = ['consultas', 'investigacao', 'relatorios', 'escritorio'];
    } else {
        unset($grupos['calculadoras']['Simular regime tributário'], $grupos['monitoramento']['CNPJs']);
        $ordemGrupos = ['consultas', 'investigacao', 'calculadoras', 'monitoramento', 'relatorios', 'escritorio'];
    }
    $grupos = array_replace(array_intersect_key(array_fill_keys($ordemGrupos, []), $grupos), $grupos);
    foreach ($grupos as $slug => $links) {
        $grupos[$slug] = array_filter($links, fn ($url) => ($slug === 'relatorios' && in_array('/app/relatorios', $permitidos, true)) || in_array($url, $permitidos, true) || in_array(strtok($url, '?'), $permitidos, true));
    }
    $grupos = array_filter($grupos);
    $entradasGrupos = [
        'consultas' => \App\Support\ConsultaPorAlvo::entrada(),
        'investigacao' => '/app/investigacao',
        'calculadoras' => $visao === 'contador' ? '/app/calculos/regimes-tributarios' : '/app/calculos',
        'monitoramento' => '/app/processos',
        'relatorios' => '/app/relatorios',
        'escritorio' => '/app/tarefas',
        'fiscal' => '/app/bi/dashboard',
    ];
    foreach ($grupos as $slug => $links) {
        if (! in_array($entradasGrupos[$slug], $permitidos, true)) {
            $entradasGrupos[$slug] = reset($links);
        }
    }
    $linhasRede = max(1, (int) ceil(count($grupos) / 2));
@endphp
<style>
.inicio-rede{max-width:1360px;margin:auto;padding:28px 32px 40px;color:var(--ui-text)}
.inicio-rede__header{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:24px}
.inicio-rede h1{margin:0;font-size:26px;line-height:1.3;font-weight:700;letter-spacing:-.025em}
.inicio-rede__header p{margin:4px 0 0;color:var(--ui-text-muted);font-size:14px;line-height:1.5}
.inicio-rede__painel{display:inline-flex;align-items:center;min-height:44px;color:var(--ui-text-muted);font-size:14px;white-space:nowrap}
.inicio-rede__mapa{position:relative;isolation:isolate;display:grid;grid-template-columns:minmax(0,1fr) 156px minmax(0,1fr);column-gap:48px;row-gap:48px;align-items:center;padding:28px 0 16px}
.inicio-rede__mapa::before{content:'';position:absolute;inset:0;z-index:-2;pointer-events:none;background:radial-gradient(ellipse at center,var(--ui-tint-action-bg),transparent 65%)}
.inicio-rede__linhas{position:absolute;inset:0;width:100%;height:100%;overflow:visible;pointer-events:none;z-index:-1;color:var(--ui-action)}
.inicio-rede__trilha{fill:none;stroke:currentColor;stroke-width:1.3;opacity:.24;transition:opacity .18s,stroke-width .18s}
.inicio-rede__trilha--filha{stroke-width:1;opacity:.16}
.inicio-rede__trilha.is-active{opacity:.85;stroke-width:2}
.inicio-rede__pulso{fill:none;stroke:currentColor;stroke-width:3;stroke-linecap:round;stroke-dasharray:2 98;stroke-dashoffset:100;opacity:0}
.inicio-rede__pulso.is-active{animation:inicio-rede-sinal 1.2s ease-out 1}
@keyframes inicio-rede-sinal{0%{stroke-dashoffset:100;opacity:0}15%,80%{opacity:1}100%{stroke-dashoffset:0;opacity:0}}
.inicio-rede__hub{grid-column:2;grid-row:1 / span var(--rede-linhas,3);justify-self:center;position:relative;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:10px;width:156px;min-height:156px;padding:18px 8px;border:1px solid var(--ui-border);border-radius:50%;background:var(--ui-surface);box-shadow:0 0 0 12px var(--ui-bg),0 0 0 13px var(--ui-border),0 0 0 26px var(--ui-bg),0 0 0 27px var(--ui-border)}
.inicio-rede__hub .brand-lockup{flex-direction:column;gap:8px}
.inicio-rede__hub .brand-lockup__name{font-size:20px}
.inicio-rede__hub>span:last-child{font-size:14px;color:var(--ui-text-muted)}
.inicio-rede__grupo{min-width:0;position:relative;display:flex;flex-direction:column;align-items:center;gap:22px}
.inicio-rede__grupo:nth-of-type(odd){grid-column:1}
.inicio-rede__grupo:nth-of-type(even){grid-column:3}
.inicio-rede__grupo:nth-of-type(1),.inicio-rede__grupo:nth-of-type(2){grid-row:1}
.inicio-rede__grupo:nth-of-type(3),.inicio-rede__grupo:nth-of-type(4){grid-row:2}
.inicio-rede__grupo:nth-of-type(5),.inicio-rede__grupo:nth-of-type(6){grid-row:3}
.inicio-rede__titulo{margin:0;max-width:100%;font-size:16px;line-height:1.3;font-weight:600}
.inicio-rede__titulo a{position:relative;display:flex;align-items:center;gap:12px;min-height:64px;padding:14px 20px;border:1px solid var(--ui-border);border-radius:16px;background:var(--ui-surface);color:var(--ui-text);text-decoration:none;box-shadow:0 5px 16px -12px #102f50;transition:border-color .18s,box-shadow .18s,transform .18s}
.inicio-rede__titulo a>span:last-child{font-size:18px;color:var(--ui-action);margin-left:8px}
.inicio-rede__icone{display:flex;align-items:center;justify-content:center;width:32px;height:32px;flex-shrink:0;color:var(--ui-action)}
.inicio-rede__icone svg{width:26px;height:26px}
.inicio-rede__links{display:flex;flex-wrap:wrap;justify-content:center;gap:12px;max-width:100%;margin:0;padding:0}
.inicio-rede__links>a{display:inline-flex;align-items:center;justify-content:center;min-height:44px;padding:10px 16px;border:1px solid var(--ui-border);border-radius:999px;background:var(--ui-surface);color:var(--ui-text);font-size:16px;line-height:1.3;text-decoration:none;transition:border-color .18s,background .18s}
.inicio-rede__grupo:is(:hover,:focus-within) .inicio-rede__titulo a{border-color:var(--ui-action);box-shadow:0 6px 20px -12px var(--ui-action)}
.inicio-rede__titulo a:hover{transform:translateY(-2px)}
.inicio-rede__links>a:hover{color:var(--ui-action);background:var(--ui-tint-action-bg);border-color:var(--ui-action)}
.inicio-rede :is(a,button):focus-visible{outline:2px solid var(--ui-action);outline-offset:4px}
@media(pointer:coarse){.inicio-rede__links>a{min-height:44px}}
@media(max-width:1100px) and (min-width:768px){
.inicio-rede{padding:24px 20px 32px}
.inicio-rede__mapa{grid-template-columns:minmax(0,1fr) 120px minmax(0,1fr);column-gap:32px;row-gap:40px}
.inicio-rede__hub{width:120px;min-height:120px;box-shadow:0 0 0 8px var(--ui-bg),0 0 0 9px var(--ui-border)}
.inicio-rede__hub .brand-lockup__name{font-size:16px}
.inicio-rede__hub>span:last-child{display:none}
.inicio-rede__links>a{padding:7px 10px}
}
@media(max-width:767px){
/* Celular não é a rede: o hub de 56px virava enfeite sem rótulo, as curvas viravam espaguete
   atrás de tiles de 150px e todo atalho custava DOIS toques (tile → popover). Aqui a rede se
   achata em lista: grupo como rótulo discreto, atalho como linha de largura inteira, um toque.
   Mesma régua da sidebar (2026-10-01): mais destinos visíveis, grupo sem caixa, fonte grande. */
.inicio-rede{padding:20px 16px 32px}
.inicio-rede h1{font-size:24px}
.inicio-rede__header{align-items:flex-start;gap:8px;margin-bottom:16px}
.inicio-rede__header p{display:none}
.inicio-rede__mapa{display:flex;flex-direction:column;align-items:stretch;gap:22px;padding:4px 0 0}
.inicio-rede__mapa::before,.inicio-rede__linhas,.inicio-rede__hub{display:none}
.inicio-rede__grupo{align-items:stretch;gap:2px}
/* Rótulo do grupo: continua link para a entrada, mas lê como seção, não como cartão. */
.inicio-rede__titulo{font-size:13px;font-weight:600;letter-spacing:.06em;text-transform:uppercase}
.inicio-rede__titulo a{gap:8px;min-height:32px;padding:0 4px;border:0;border-radius:0;background:none;box-shadow:none;color:var(--ui-text-muted)}
.inicio-rede__titulo a>span:last-child{margin-left:auto;font-size:14px}
.inicio-rede__icone{width:16px;height:16px}
.inicio-rede__icone svg{width:16px;height:16px}
.inicio-rede__grupo:is(:hover,:focus-within) .inicio-rede__titulo a{border:0;box-shadow:none}
.inicio-rede__titulo a:hover{transform:none;color:var(--ui-action)}
/* Atalho: linha de 48px com alvo de toque inteiro; separador no lugar de borda fechada. */
.inicio-rede__links{flex-direction:column;flex-wrap:nowrap;justify-content:flex-start;gap:0}
.inicio-rede__links>a{justify-content:flex-start;min-height:48px;padding:10px 4px;border:0;border-bottom:1px solid var(--ui-border);border-radius:0;background:none;text-align:left;font-size:16px;font-weight:500;line-height:1.35;overflow-wrap:anywhere}
.inicio-rede__links>a:last-child{border-bottom:0}
.inicio-rede__links>a::after{content:'\203a';margin-left:auto;padding-left:12px;color:var(--ui-text-faint);font-size:20px;line-height:1}
.inicio-rede__links>a:hover{background:none;border-color:var(--ui-border);color:var(--ui-action)}
.inicio-rede__links>a:active{background:var(--ui-tint-action-bg)}
}
@media(prefers-reduced-motion:reduce){.inicio-rede__pulso.is-active{animation:none}.inicio-rede *{transition:none!important}.inicio-rede__titulo a:hover{transform:none}}
</style>
<div id="dashboard-shell" class="inicio-rede">
    @include('autenticado.dashboard.partials.assistente')
    <header class="inicio-rede__header">
        <div><h2 style="margin:0;font-size:20px;font-weight:600">Suas ferramentas</h2><p>Escolha uma ferramenta. Siga direto para o que precisa.</p></div>
        <a href="{{ route('dashboard', ['painel' => 1]) }}" data-link data-no-active class="inicio-rede__painel">Ver painel ↗</a>
    </header>
    <nav class="inicio-rede__mapa" style="--rede-linhas: {{ $linhasRede }}" aria-label="Rede de ferramentas e atalhos">
        <svg class="inicio-rede__linhas" fill="none" aria-hidden="true"></svg>
        <div class="inicio-rede__hub" aria-label="OficialData, suas ferramentas conectadas"><x-brand-lockup size="lg" /><span>Seu escritório</span></div>
        @foreach($grupos as $slug => $links)
            <section class="inicio-rede__grupo" aria-labelledby="inicio-{{ $slug }}" data-rede-grupo="{{ $slug }}">
                <h2 id="inicio-{{ $slug }}" class="inicio-rede__titulo">
                    <a href="{{ $entradasGrupos[$slug] }}" data-link data-no-active>
                        <span class="inicio-rede__icone" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{!! $catalogo[$slug]['icone'] !!}</svg></span>
                        {{ $catalogo[$slug]['nome'] }}<span aria-hidden="true">↗</span>
                    </a>
                </h2>
                <div id="inicio-links-{{ $slug }}" class="inicio-rede__links" aria-label="Atalhos de {{ $catalogo[$slug]['nome'] }}">
                    @foreach($links as $rotulo => $url)
                        <a href="{{ $url }}" data-link data-no-active>{{ $rotulo }}</a>
                    @endforeach
                </div>
            </section>
        @endforeach
    </nav>
</div>
<script src="/js/dashboard.js?v={{ filemtime(public_path('js/dashboard.js')) }}"></script>
