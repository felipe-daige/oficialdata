{{-- Tela inicial (entrega 2 da navegação, 10/12/2026): uma busca, os seis assuntos da landing,
     o que a conta fez por último, o que ela acompanha e o atendimento. Desenho:
     docs/superpowers/specs/2026-12-10-navegacao-plataforma-design.md (local). Sem preço por
     consulta aqui, como na home da landing. --}}
@php
    $assuntos = [
        ['nome' => 'Pessoas', 'sub' => 'Cadastro, processos e bens', 'href' => '/app/consultas?assunto=pessoas', 'd' => 'M12 12a4 4 0 100-8 4 4 0 000 8zM4 21a8 8 0 0116 0'],
        ['nome' => 'Empresas', 'sub' => 'Sócios, certidões e dívidas', 'href' => '/app/consultas?assunto=empresas', 'd' => 'M4 21V5l8-2v18M12 8h8v13M8 8h.01M8 12h.01M8 16h.01M16 12h.01M16 16h.01'],
        ['nome' => 'Imóveis', 'sub' => 'Matrícula, ônus e IPTU', 'href' => '/app/consultas?assunto=imoveis', 'd' => 'M3 11l9-7 9 7M5 10v10h14V10M10 20v-5h4v5'],
        ['nome' => 'Veículos', 'sub' => 'Placa e proprietário', 'href' => '/app/consultas?entrada=placa', 'd' => 'M5 16h14M6 16l1.5-5h9L18 16M5 16v3M19 16v3M8 16h.01M16 16h.01'],
        ['nome' => 'Jurídico', 'sub' => 'Processos e certidões', 'href' => '/app/consultas?assunto=juridico', 'd' => 'M12 3v18M7 21h10M5 7h14M5 7l-3 7a3 3 0 006 0zM19 7l-3 7a3 3 0 006 0z'],
        ['nome' => 'Dívidas e restrições', 'sub' => 'Protestos e dívida ativa', 'href' => '/app/consultas?assunto=dividas', 'd' => 'M12 3a9 9 0 100 18 9 9 0 000-18zM12 8v5M12 16h.01'],
    ];
    $quando = function ($data): string {
        if (! $data) {
            return '';
        }
        $local = $data->copy()->setTimezone('America/Sao_Paulo');
        $hoje = now('America/Sao_Paulo');

        return match (true) {
            $local->isSameDay($hoje) => 'hoje, '.$local->format('H:i'),
            $local->isSameDay($hoje->copy()->subDay()) => 'ontem',
            default => $local->format('d/m/Y'),
        };
    };
@endphp
<style>
.inicio{max-width:1120px;margin:auto;padding:28px 32px 40px;display:flex;flex-direction:column;gap:20px;color:var(--ui-text)}
.inicio__busca{display:flex;flex-direction:column;gap:14px;padding:28px;border:1px solid var(--ui-border);border-radius:16px;background:var(--ui-surface)}
.inicio__busca h1{margin:0;font-size:30px;line-height:1.25;font-weight:700;letter-spacing:-.01em}
.inicio__busca>p{margin:0;font-size:16px;color:var(--ui-text-muted)}
.inicio__form{display:flex;flex-wrap:wrap;gap:10px}
.inicio__form input{flex:1 1 320px;min-height:56px;padding:0 18px;border:1.5px solid var(--ui-border-strong);border-radius:12px;background:var(--ui-surface);color:var(--ui-text);font:inherit;font-size:17px}
.inicio__form input::placeholder{color:var(--ui-text-faint)}
.inicio__form button{min-height:56px;padding:0 28px;border:0;border-radius:12px;background:var(--ui-action-solido);color:#fff;font:inherit;font-size:17px;font-weight:600;cursor:pointer}
.inicio__form button:hover{background:var(--ui-action-hover)}
.inicio__rotulo{margin:6px 0 0;font-size:14px;color:var(--ui-text-muted)}
.inicio__assuntos{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px}
.inicio__assunto{display:flex;flex-direction:column;gap:8px;padding:16px;border:1px solid var(--ui-border);border-radius:12px;background:var(--ui-surface-muted);color:var(--ui-text);text-decoration:none;transition:border-color .18s,background .18s}
.inicio__assunto:hover{border-color:var(--ui-action);background:var(--ui-tint-action-bg)}
.inicio__assunto svg{width:26px;height:26px;color:var(--ui-action)}
.inicio__assunto strong{font-size:16px;font-weight:600}
.inicio__assunto span{font-size:14px;line-height:1.35;color:var(--ui-text-muted)}
.inicio__linha{display:flex;flex-wrap:wrap;gap:20px}
.inicio__bloco{min-width:0;display:flex;flex-direction:column;gap:4px;padding:24px;border:1px solid var(--ui-border);border-radius:16px;background:var(--ui-surface)}
.inicio__bloco--recentes{flex:3 1 420px}
.inicio__bloco--acompanhando{flex:2 1 300px}
.inicio__bloco-topo{display:flex;align-items:center;gap:12px;margin-bottom:8px}
.inicio__bloco h2{margin:0;font-size:18px;font-weight:600}
.inicio__bloco-topo a{margin-left:auto;font-size:15px;font-weight:500;color:var(--ui-action)}
.inicio__item{display:flex;align-items:center;gap:14px;min-height:60px;padding:8px 4px;border-top:1px solid var(--ui-border-soft);color:var(--ui-text);text-decoration:none}
.inicio__item:hover .inicio__item-titulo{color:var(--ui-action)}
.inicio__item-texto{flex:1;min-width:0;display:flex;flex-direction:column;gap:2px}
.inicio__item-titulo{font-size:16px;font-weight:600;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.inicio__item-detalhe{font-size:14px;color:var(--ui-text-muted)}
.inicio__selo{flex-shrink:0;border-radius:999px;padding:4px 10px;font-size:14px;font-weight:600;color:#fff;white-space:nowrap}
.inicio__vazio{margin:0;padding:12px 4px;border-top:1px solid var(--ui-border-soft);font-size:15px;color:var(--ui-text-muted)}
.inicio__whatsapp{display:flex;flex-wrap:wrap;align-items:center;gap:16px;padding:24px 28px;border:1px solid var(--ui-border);border-radius:16px;background:#0e2140;color:#f6f9ff}
.inicio__whatsapp div{flex:1 1 320px;display:flex;flex-direction:column;gap:4px}
.inicio__whatsapp strong{font-size:18px;font-weight:600}
.inicio__whatsapp span{font-size:15px;color:#c9d6ea}
.inicio__whatsapp a{display:inline-flex;align-items:center;gap:10px;min-height:48px;padding:0 22px;border-radius:12px;background:#1f7a45;color:#fff;font-size:16px;font-weight:600;text-decoration:none}
.inicio__whatsapp a:hover{background:#196639}
.inicio .inicio-assistente{margin:0}
.inicio .inicio-assistente .inicio-assistente__titulo{font-size:24px;margin:14px 0 10px}
.inicio :is(a,button,input):focus-visible{outline:2px solid var(--ui-focus,var(--ui-action));outline-offset:3px}
@media(max-width:767px){
.inicio{padding:20px 16px 32px;gap:16px}
.inicio__busca{padding:20px}
.inicio__busca h1{font-size:24px}
.inicio__form button{flex:1 1 100%}
.inicio__assuntos{grid-template-columns:repeat(2,minmax(0,1fr))}
.inicio__bloco,.inicio__whatsapp{padding:20px}
.inicio__bloco--recentes,.inicio__bloco--acompanhando{flex:1 1 100%}
.inicio .inicio-assistente .inicio-assistente__titulo{font-size:20px}
}
</style>
<div id="dashboard-shell" class="inicio" data-inicio>
    @if($bonusConvite ?? false)
        @include('autenticado.dashboard.partials.bonus-convite')
    @endif

    @if(($trialResumo['is_active'] ?? false) || ($trialResumo['is_expired'] ?? false))
        @include('autenticado.dashboard.partials.trial')
    @endif

    @if($podeConsultar ?? false)
        <section class="inicio__busca" aria-labelledby="inicio-titulo">
            <h1 id="inicio-titulo">Quem você quer investigar?</h1>
            <p>Digite o documento e escolha o que quer saber. Você vê o custo antes de confirmar.</p>
            <form class="inicio__form" method="GET" action="{{ route('app.dashboard.busca') }}" role="search" data-inicio-busca>
                <label for="inicio-busca" class="sr-only">CPF, CNPJ, placa ou matrícula</label>
                <input id="inicio-busca" name="q" type="search" autocomplete="off" maxlength="120" placeholder="CPF, CNPJ, placa ou matrícula">
                <button type="submit">Buscar</button>
            </form>
            <p class="inicio__rotulo">Ou comece por um assunto</p>
            <nav class="inicio__assuntos" aria-label="Assuntos">
                @foreach($assuntos as $assunto)
                    <a href="{{ $assunto['href'] }}" class="inicio__assunto" data-link data-no-active>
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $assunto['d'] }}"/></svg>
                        <strong>{{ $assunto['nome'] }}</strong>
                        <span>{{ $assunto['sub'] }}</span>
                    </a>
                @endforeach
            </nav>
        </section>
    @endif

    <div class="inicio__linha">
        <section class="inicio__bloco inicio__bloco--recentes" aria-labelledby="inicio-recentes" data-inicio-recentes>
            <div class="inicio__bloco-topo">
                <h2 id="inicio-recentes">Continue de onde parou</h2>
                @if($podeVerHistorico ?? false)
                    <a href="/app/consulta/historico" data-link data-no-active>Ver histórico</a>
                @endif
            </div>
            @forelse($recentes ?? [] as $item)
                <a href="{{ $item['url'] }}" class="inicio__item" data-link data-no-active>
                    <span class="inicio__item-texto">
                        <span class="inicio__item-titulo">{{ $item['titulo'] }}</span>
                        <span class="inicio__item-detalhe">{{ $item['detalhe'] }}{{ $quando($item['data']) !== '' ? ' · '.$quando($item['data']) : '' }}</span>
                    </span>
                    @if($item['status'])
                        <span class="w-32 shrink-0 text-center"><span class="inicio__selo" style="background-color: {{ $item['status']['hex'] }}">{{ $item['status']['label'] }}</span></span>
                    @endif
                </a>
            @empty
                <p class="inicio__vazio">Sua primeira consulta aparece aqui.</p>
            @endforelse
        </section>

        @if(! empty($acompanhando))
            <section class="inicio__bloco inicio__bloco--acompanhando" aria-labelledby="inicio-acompanhando" data-inicio-acompanhando>
                <div class="inicio__bloco-topo"><h2 id="inicio-acompanhando">Acompanhando</h2></div>
                @foreach($acompanhando as $linha)
                    <a href="{{ $linha['url'] }}" class="inicio__item" data-link data-no-active>
                        <span class="inicio__item-texto">
                            <span class="inicio__item-titulo">{{ $linha['titulo'] }}</span>
                            <span class="inicio__item-detalhe">{{ $linha['detalhe'] }}</span>
                        </span>
                    </a>
                @endforeach
            </section>
        @endif
    </div>

    @include('autenticado.dashboard.partials.assistente')

    @if(! empty($whatsappUrl))
        <section class="inicio__whatsapp" aria-labelledby="inicio-whatsapp">
            <div>
                <strong id="inicio-whatsapp">Prefere que um especialista faça por você?</strong>
                <span>Mande o caso no WhatsApp e a gente monta a investigação.</span>
            </div>
            <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 01-11.6 7.1L4 20l1-4.4A8 8 0 1121 12z"/></svg>
                Falar no WhatsApp
            </a>
        </section>
    @endif
</div>
<script src="/js/dashboard.js?v={{ filemtime(public_path('js/dashboard.js')) }}"></script>
