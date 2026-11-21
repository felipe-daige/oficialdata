@php
    $user ??= Auth::user();
    $n = $configuracoes['notificacoes'] ?? [];
    $emailAtivo = $n['email_ativo'] ?? false;
    $sevMin = $n['alertas_severidade_minima'] ?? 'media';
    $resumoFreq = $n['resumo_frequencia'] ?? 'semanal';
    $cadencia = $n['alertas_monitoramento_cadencia'] ?? 'imediato';
    $escadas = $configuracoes['escadas_certidao'] ?? ['antes' => [], 'pos' => []];
    $certAntes = $n['alertas_certidao_antecedencia'] ?? '15,7,1';
    $certPos = $n['alertas_certidao_pos_vencimento'] ?? '1,7,15';

    // Ícones de traço (24x24), mesma família da tela de avisos processuais.
    $icones = [
        'sino' => 'M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0',
        'whatsapp' => 'M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z',
        'email' => 'M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zM22 6l-10 7L2 6',
        'alerta' => 'M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0zM12 9v4M12 17h.01',
        'olho' => 'M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8zM12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6z',
        'anexo' => 'M21.4 11.1l-9.2 9.2a6 6 0 0 1-8.5-8.5l9.2-9.2a4 4 0 0 1 5.7 5.7l-9.2 9.2a2 2 0 0 1-2.8-2.8l8.5-8.5',
        'filtro' => 'M22 3H2l8 9.5V19l4 2v-8.5z',
        'processo' => 'M12 3v18M5 21h14M5 7h14M5 7l-3 7a3 3 0 0 0 6 0zM19 7l-3 7a3 3 0 0 0 6 0z',
        'relogio' => 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zM12 6v6l4 2',
        'calendario' => 'M3 6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM16 2v4M8 2v4M3 10h18',
        'repetir' => 'M17 1l4 4-4 4M3 11V9a4 4 0 0 1 4-4h14M7 23l-4-4 4-4M21 13v2a4 4 0 0 1-4 4H3',
        'resumo' => 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h5',
        'central' => 'M22 12h-6l-2 3h-4l-2-3H2M5.5 5h13l3.5 7v6a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-6z',
        'cadeado' => 'M5 11h14v10H5zM8 11V7a4 4 0 0 1 8 0v4',
        'check' => 'M20 6L9 17l-5-5',
        'seta' => 'M5 12h14M12 5l7 7-7 7',
    ];
    $icone = fn (string $nome) => '<svg class="cf-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.($icones[$nome] ?? '').'"/></svg>';
    $telefoneFmt = filled($user->telefone) ? \App\Support\TelefoneBr::formatar($user->telefone) : null;
    $celularOk = \App\Support\TelefoneBr::ehCelular(\App\Support\TelefoneBr::canonico($user->telefone));
@endphp

<div class="cf">
    {{-- Largura TOTAL, igual às outras abas de Minha conta: com `max-w` centrado no wrapper de
         fora, a faixa de abas PULAVA na horizontal ao sair de Perfil. --}}
    <div class="cf-wrap">

        <x-abas-pagina familia="conta" atual="notificacoes"
            descricao="Escolha o que chega, por onde e com que frequência." />

        <div id="msg-config" class="cf-toast hidden" role="status" aria-live="polite"></div>

        @if (\Illuminate\Support\Facades\Schema::hasTable('processo_aviso_preferencias'))
            <a href="{{ route('app.processos.avisos') }}" data-link data-no-active class="cf-destaque">
                <span class="cf-selo cf-selo--action">{!! $icone('sino') !!}</span>
                <span class="cf-destaque__txt"><b>Avisos dos processos, do seu jeito</b>
                    <span>Escolha o que importa (prazos, decisões, audiências, penhoras) e receba por e-mail ou WhatsApp, por processo, cliente ou pasta.</span></span>
                <span class="cf-destaque__ir">Personalizar {!! $icone('seta') !!}</span>
            </a>
        @endif

        {{-- Duas colunas: as decisões (o que chega, quando chega) na principal; a estreita
             responde "por onde chega" e "o que eu não consigo desligar". --}}
        <div class="cf-cols">

            {{-- ══ Coluna principal: as decisões ═══════════════════════════════════ --}}
            <div class="cf-pilha">

                <section class="cf-card">
                    <header class="cf-card__cab"><span class="cf-selo cf-selo--action">{!! $icone('email') !!}</span>
                        <div><h2>Alertas por e-mail</h2><p>Desligado aqui, o alerta continua na central</p></div></header>

                    {{-- O <input> é real (sr-only): dá acesso por teclado (Tab + Espaço), estado
                         anunciável por leitor de tela, e faz o <label> inteiro ficar clicável. --}}
                    <label class="cf-linha cf-linha--toque">
                        <span class="cf-selo cf-selo--amber">{!! $icone('alerta') !!}</span>
                        <span class="cf-linha__txt"><b>Alertas operacionais</b>
                            <span>Certidão positiva, fornecedor irregular, gap de importação, divergências.</span></span>
                        <input type="checkbox" class="config-toggle-input sr-only" data-campo="alertas_operacionais" @checked($n['alertas_operacionais'] ?? false)>
                        <span class="config-toggle" aria-hidden="true"></span>
                    </label>

                    <label class="cf-linha cf-linha--toque">
                        <span class="cf-selo cf-selo--purple">{!! $icone('olho') !!}</span>
                        <span class="cf-linha__txt"><b>Alertas de monitoramento</b>
                            <span>Mudança de situação cadastral de um CNPJ que você monitora.</span></span>
                        <input type="checkbox" class="config-toggle-input sr-only" data-campo="alertas_monitoramento" @checked($n['alertas_monitoramento'] ?? false)>
                        <span class="config-toggle" aria-hidden="true"></span>
                    </label>

                    {{-- Entrega da consulta por e-mail. Não é alerta de risco — é o kit de documentos
                         do lote. 🔴 OPT-IN: nasce desligado; a consulta síncrona acaba com o cliente
                         olhando a tela, e e-mail dizendo isso é flood. O rótulo vende o ANEXO. --}}
                    <label class="cf-linha cf-linha--toque">
                        <span class="cf-selo cf-selo--neutro">{!! $icone('anexo') !!}</span>
                        <span class="cf-linha__txt"><b>Kit de documentos por e-mail</b>
                            <span>Receba os documentos do lote em anexo (ZIP) quando a consulta termina. Útil para arquivar sem voltar ao sistema; o resultado já aparece na tela e no Meus Arquivos.</span></span>
                        <input type="checkbox" class="config-toggle-input sr-only" data-campo="email_consulta_concluida" @checked($n['email_consulta_concluida'] ?? false)>
                        <span class="config-toggle" aria-hidden="true"></span>
                    </label>

                    <div class="cf-linha">
                        <span class="cf-selo cf-selo--neutro">{!! $icone('filtro') !!}</span>
                        <span class="cf-linha__txt"><b>E-mail imediato a partir de</b>
                            <span>Alertas abaixo do nível escolhido só aparecem na central e no resumo.</span></span>
                        <select class="config-select cf-sel" data-campo="alertas_severidade_minima" aria-label="E-mail imediato a partir de">
                            <option value="media" @selected($sevMin === 'media')>Severidade média e alta</option>
                            <option value="alta" @selected($sevMin === 'alta')>Só severidade alta</option>
                        </select>
                    </div>
                </section>

                {{-- WhatsApp em card próprio: antes era uma linha dentro de "Alertas por e-mail". --}}
                <section class="cf-card">
                    <header class="cf-card__cab"><span class="cf-selo cf-selo--green">{!! $icone('whatsapp') !!}</span>
                        <div><h2>WhatsApp</h2><p>{{ $telefoneFmt ?: 'Sem celular cadastrado' }}</p></div></header>

                    {{-- OPT-OUT: nasce ligado, porque só leva o que chega HORAS depois (certidão de
                         duas etapas), quando o cliente já saiu da tela. O e-mail segue obrigatório. --}}
                    <label class="cf-linha cf-linha--toque">
                        <span class="cf-selo cf-selo--green">{!! $icone('sino') !!}</span>
                        <span class="cf-linha__txt"><b>Avisos no WhatsApp</b>
                            <span>Quando uma certidão que demora fica pronta, avisamos também no WhatsApp, com o PDF. O aviso por e-mail continua sempre.</span></span>
                        <input type="checkbox" class="config-toggle-input sr-only" data-campo="whatsapp_avisos" @checked($n['whatsapp_avisos'] ?? true)>
                        <span class="config-toggle" aria-hidden="true"></span>
                    </label>
                    @unless ($celularOk)
                        <p class="cf-nota cf-nota--amber">{!! $icone('alerta') !!} <span>Cadastre um celular válido no <a href="/app/perfil" data-link>Perfil</a> para receber pelo WhatsApp.</span></p>
                    @endunless
                </section>

                {{-- Cadência do monitoramento PROCESSUAL: não "o que é importante", mas "quando
                     quero saber". Ver docs/verticais/advocacia/feats/digest-e-alertas.md (F4). --}}
                <section class="cf-card">
                    <header class="cf-card__cab"><span class="cf-selo cf-selo--purple">{!! $icone('processo') !!}</span>
                        <div><h2>Processos</h2><p>Ritmo geral das movimentações por e-mail</p></div></header>
                    <div class="cf-linha">
                        <span class="cf-selo cf-selo--neutro">{!! $icone('relogio') !!}</span>
                        <span class="cf-linha__txt"><b>Quando receber as movimentações dos processos</b>
                            <span>Aviso de véspera de prazo chega no dia, seja qual for a escolha: a data já está marcada e não volta.</span></span>
                        <select class="config-select cf-sel" data-campo="alertas_monitoramento_cadencia" aria-label="Quando receber as movimentações dos processos">
                            <option value="imediato" @selected($cadencia === 'imediato')>Prazo e decisão na hora, o resto no resumo do dia</option>
                            <option value="diario" @selected($cadencia === 'diario')>Tudo uma vez por dia, às 18h</option>
                            <option value="semanal" @selected($cadencia === 'semanal')>Tudo uma vez por semana, na segunda</option>
                        </select>
                    </div>
                </section>

                {{-- Vencimento de certidão: a única preferência que responde "com quanta
                     antecedência"; governa os dois detectores diários (judicial/imóvel e fiscal). --}}
                <section class="cf-card">
                    <header class="cf-card__cab"><span class="cf-selo cf-selo--amber">{!! $icone('calendario') !!}</span>
                        <div><h2>Vencimento de certidão</h2><p>Um e-mail por faixa, não por dia</p></div></header>
                    <div class="cf-linha">
                        <span class="cf-selo cf-selo--neutro">{!! $icone('relogio') !!}</span>
                        <span class="cf-linha__txt"><b>Avisar com antecedência de</b>
                            <span>Cada faixa gera um aviso, e o anterior se resolve sozinho. Vale para as certidões do seu acervo e para as de regularidade dos CNPJs consultados.</span></span>
                        <select class="config-select cf-sel" data-campo="alertas_certidao_antecedencia" aria-label="Avisar com antecedência de">
                            @foreach($escadas['antes'] as $__valor => $__rotulo)
                                <option value="{{ $__valor }}" @selected($certAntes === (string) $__valor)>{{ $__rotulo }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="cf-linha">
                        <span class="cf-selo cf-selo--neutro">{!! $icone('repetir') !!}</span>
                        <span class="cf-linha__txt"><b>Continuar lembrando depois de vencida</b>
                            <span>Certidão vencida só atrapalha quando alguém pede (licitação, contrato, financiamento), e isso é sempre depois. Passado o prazo escolhido, o assunto silencia.</span></span>
                        <select class="config-select cf-sel" data-campo="alertas_certidao_pos_vencimento" aria-label="Continuar lembrando depois de vencida">
                            @foreach($escadas['pos'] as $__valor => $__rotulo)
                                <option value="{{ $__valor }}" @selected($certPos === (string) $__valor)>{{ $__rotulo }}</option>
                            @endforeach
                        </select>
                    </div>
                </section>

                <section class="cf-card">
                    <header class="cf-card__cab"><span class="cf-selo cf-selo--action">{!! $icone('resumo') !!}</span>
                        <div><h2>Resumo periódico</h2><p>Um panorama em vez de vários e-mails</p></div></header>
                    <label class="cf-linha cf-linha--toque">
                        <span class="cf-selo cf-selo--neutro">{!! $icone('email') !!}</span>
                        <span class="cf-linha__txt"><b>Receber resumo</b>
                            <span>Um panorama com os alertas e a atividade do período. Período vazio não gera e-mail.</span></span>
                        <input type="checkbox" class="config-toggle-input sr-only" data-campo="resumo_periodico" @checked($n['resumo_periodico'] ?? false)>
                        <span class="config-toggle" aria-hidden="true"></span>
                    </label>
                    <div class="cf-linha">
                        <span class="cf-selo cf-selo--neutro">{!! $icone('repetir') !!}</span>
                        <span class="cf-linha__txt"><b>Frequência do resumo</b>
                            <span>Semanal (toda segunda) ou mensal. Nada se perde: o resumo cobre todo o período desde o anterior.</span></span>
                        <select class="config-select cf-sel" data-campo="resumo_frequencia" aria-label="Frequência do resumo">
                            <option value="semanal" @selected($resumoFreq === 'semanal')>Semanal</option>
                            <option value="mensal" @selected($resumoFreq === 'mensal')>Mensal</option>
                        </select>
                    </div>
                </section>
            </div>

            {{-- ══ Coluna lateral: por onde chega, e o que não se desliga ═══════════ --}}
            <div class="cf-pilha">

                <section class="cf-card">
                    <header class="cf-card__cab"><div><h2>Seus canais</h2></div></header>
                    <div class="cf-canal">
                        <span class="cf-selo cf-selo--{{ $emailAtivo ? 'green' : 'amber' }}">{!! $icone('email') !!}</span>
                        <span class="cf-linha__txt"><b>E-mail</b><span class="cf-quebra">{{ $user->email }}</span></span>
                        <span class="cf-etq cf-etq--{{ $emailAtivo ? 'green' : 'amber' }}">{{ $emailAtivo ? 'Ativo' : 'Sem e-mail' }}</span>
                    </div>
                    <div class="cf-canal">
                        <span class="cf-selo cf-selo--{{ $celularOk ? 'green' : 'neutro' }}">{!! $icone('whatsapp') !!}</span>
                        <span class="cf-linha__txt"><b>WhatsApp</b><span>{{ $telefoneFmt ?: 'Sem celular' }}</span></span>
                        <span class="cf-etq cf-etq--{{ $celularOk ? 'green' : 'neutro' }}">{{ $celularOk ? 'Ativo' : 'Indisponível' }}</span>
                    </div>
                    <p class="cf-fino">Trocar e-mail ou celular é na aba <a href="/app/perfil" data-link>Perfil</a>. O e-mail novo só vale depois da confirmação.</p>
                </section>

                {{-- A central é o outro destino de tudo o que se decide aqui: sem esse ponteiro,
                     desligar um alerta parece apagá-lo. --}}
                <section class="cf-card">
                    <header class="cf-card__cab"><span class="cf-selo cf-selo--action">{!! $icone('central') !!}</span>
                        <div><h2>Onde os alertas ficam</h2></div></header>
                    <p class="cf-fino">O que você desliga deixa de chegar por e-mail, mas continua registrado na Central de Alertas e no resumo do período. Nada é perdido, só deixa de interromper.</p>
                    <a href="/app/alertas" data-link data-no-active class="cf-link">Abrir a Central de Alertas {!! $icone('seta') !!}</a>
                </section>

                {{-- Responde a uma pergunta real: "por que ainda recebo e-mail com tudo desligado?" --}}
                <section class="cf-card">
                    <header class="cf-card__cab"><span class="cf-selo cf-selo--neutro">{!! $icone('cadeado') !!}</span>
                        <div><h2>Sempre enviados</h2></div></header>
                    <ul class="cf-lista">
                        @foreach(['Confirmação e troca de e-mail', 'Pagamento, recarga e cobrança', 'Convite e mudança de acesso da equipe'] as $__sempre)
                            <li>{!! $icone('check') !!} <span>{{ $__sempre }}</span></li>
                        @endforeach
                    </ul>
                    <p class="cf-fino">Avisos de conta e cobrança fazem parte do serviço e não são desligáveis.</p>
                </section>
            </div>
        </div>
    </div>
</div>

<style>
    .cf { background: var(--ui-canvas); color: var(--ui-text); min-height: 100vh; }
    .cf-wrap { width: 100%; padding: 16px 16px 48px; display: grid; grid-template-columns: minmax(0, 1fr); gap: 20px; }
    @media (min-width: 640px) { .cf-wrap { padding: 32px 24px 56px; } }
    @media (min-width: 1024px) { .cf-wrap { padding: 32px 32px 56px; } }
    .cf a { color: var(--ui-action); }
    .cf-ico { width: 20px; height: 20px; flex: 0 0 auto; display: block; }
    .cf-selo { width: 42px; height: 42px; border-radius: 12px; display: grid; place-items: center; flex: 0 0 auto; border: 1px solid; }
    .cf-selo .cf-ico { width: 22px; height: 22px; }
    .cf-selo--green { background: var(--ui-tint-green-bg); border-color: var(--ui-tint-green-border); color: var(--ui-tint-green-text); }
    .cf-selo--amber { background: var(--ui-tint-amber-bg); border-color: var(--ui-tint-amber-border); color: var(--ui-tint-amber-text); }
    .cf-selo--purple { background: var(--ui-tint-purple-bg); border-color: var(--ui-tint-purple-border); color: var(--ui-tint-purple-text); }
    .cf-selo--action { background: var(--ui-tint-action-bg); border-color: var(--ui-tint-action-border); color: var(--ui-tint-action-text); }
    .cf-selo--neutro { background: var(--ui-surface-muted); border-color: var(--ui-border); color: var(--ui-text-muted); }

    .cf-destaque { display: flex; align-items: center; gap: 14px; padding: 16px 18px; border-radius: 16px; text-decoration: none;
        background: var(--ui-tint-action-bg); border: 1px solid var(--ui-tint-action-border); color: var(--ui-text) !important; }
    .cf-destaque__txt { min-width: 0; flex: 1; } .cf-destaque__txt b { display: block; font-size: 17px; }
    .cf-destaque__txt span { display: block; font-size: 15px; color: var(--ui-text-muted); margin-top: 2px; }
    .cf-destaque__ir { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; padding: 0 16px; border-radius: 12px; background: var(--ui-action-solido); color: #fff; font-size: 15px; font-weight: 700; flex: 0 0 auto; }

    .cf-cols { display: grid; gap: 20px; grid-template-columns: minmax(0, 1fr); align-items: start; }
    @media (min-width: 1024px) { .cf-cols { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); } }
    .cf-pilha { display: grid; gap: 20px; min-width: 0; }
    .cf-card { background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 16px; padding: 6px 18px 10px; min-width: 0; }
    .cf-card__cab { display: flex; align-items: center; gap: 12px; padding: 14px 0 12px; }
    .cf-card__cab h2 { font-size: 18px; font-weight: 700; } .cf-card__cab p { font-size: 14px; color: var(--ui-text-muted); }
    .cf-linha, .cf-canal { display: flex; align-items: center; gap: 14px; padding: 14px 0; border-top: 1px solid var(--ui-border-soft); }
    .cf-linha--toque { cursor: pointer; }
    .cf-linha__txt { min-width: 0; flex: 1; } .cf-linha__txt b { display: block; font-size: 16px; font-weight: 600; }
    .cf-linha__txt span { display: block; font-size: 14px; color: var(--ui-text-muted); margin-top: 2px; line-height: 1.45; }
    .cf-quebra { overflow-wrap: anywhere; }
    .cf-sel { min-height: 44px; width: 300px; max-width: 100%; flex: 0 0 auto; border-radius: 10px; border: 1px solid var(--ui-border-strong); background: var(--ui-surface); color: var(--ui-text); padding: 0 12px; font-size: 15px; font-weight: 600; font-family: inherit; }
    .cf-sel option { background: var(--ui-surface); color: var(--ui-text); }
    .cf-sel:focus-visible, .cf a:focus-visible { outline: 3px solid var(--ui-focus); outline-offset: 2px; }
    .cf-etq { flex: 0 0 auto; font-size: 13px; font-weight: 700; padding: 4px 10px; border-radius: 999px; border: 1px solid; }
    .cf-etq--green { background: var(--ui-tint-green-bg); border-color: var(--ui-tint-green-border); color: var(--ui-tint-green-text); }
    .cf-etq--amber { background: var(--ui-tint-amber-bg); border-color: var(--ui-tint-amber-border); color: var(--ui-tint-amber-text); }
    .cf-etq--neutro { background: var(--ui-surface-muted); border-color: var(--ui-border); color: var(--ui-text-muted); }
    .cf-fino { font-size: 14px; color: var(--ui-text-muted); line-height: 1.5; padding: 12px 0; border-top: 1px solid var(--ui-border-soft); }
    .cf-nota { display: flex; align-items: center; gap: 10px; font-size: 14px; font-weight: 600; padding: 12px 14px; border-radius: 12px; margin: 4px 0 10px; border: 1px solid; }
    .cf-nota--amber { background: var(--ui-tint-amber-bg); border-color: var(--ui-tint-amber-border); color: var(--ui-tint-amber-text); }
    .cf-link { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; font-size: 15px; font-weight: 700; text-decoration: none; }
    .cf-lista { list-style: none; padding: 4px 0 8px; margin: 0; display: grid; gap: 10px; border-top: 1px solid var(--ui-border-soft); padding-top: 14px; }
    .cf-lista li { display: flex; align-items: center; gap: 10px; font-size: 15px; } .cf-lista .cf-ico { color: var(--ui-tint-green-text); width: 18px; height: 18px; }

    .cf-toast { position: fixed; right: 20px; bottom: 20px; z-index: 60; display: flex; align-items: center; gap: 10px; padding: 14px 18px; border-radius: 14px; font-size: 15px; font-weight: 700;
        border: 1px solid var(--ui-border); box-shadow: 0 12px 32px var(--ui-shadow, rgba(0,0,0,.25)); max-width: calc(100vw - 40px); }
    .cf-toast.hidden { display: none; }

    @media (max-width: 720px) {
        .cf-linha { flex-wrap: wrap; } .cf-linha .cf-sel { width: calc(100% - 56px); margin-left: 56px; }
        .cf-destaque { flex-wrap: wrap; } .cf-destaque__ir { width: 100%; justify-content: center; }
        .cf-toast { left: 16px; right: 16px; bottom: 16px; }
    }

    /* O trilho é decorativo (aria-hidden); o estado real mora no <input> irmão. */
    .config-toggle { position: relative; display: inline-block; width: 52px; height: 30px; border-radius: 999px; background-color: var(--ui-border-strong); flex-shrink: 0; transition: background-color .15s; }
    .config-toggle::after { content: ''; position: absolute; top: 3px; left: 3px; width: 24px; height: 24px; border-radius: 50%; background-color: #fff; transition: left .15s; box-shadow: 0 1px 3px rgba(0,0,0,.35); }
    .config-toggle-input:checked + .config-toggle { background-color: var(--ui-action-solido); }
    .config-toggle-input:checked + .config-toggle::after { left: 25px; }
    .config-toggle-input:disabled + .config-toggle { opacity: .5; }
    /* Foco por teclado precisa ser visível — o input é sr-only. */
    .config-toggle-input:focus-visible + .config-toggle { outline: 3px solid var(--ui-focus); outline-offset: 2px; }
</style>

<script>
(function () {
    var meta = document.querySelector('meta[name="csrf-token"]');
    var token = meta ? meta.getAttribute('content') : '';
    var msg = document.getElementById('msg-config');

    function showMsg(ok, text) {
        if (!msg) return;
        msg.classList.remove('hidden');
        msg.style.backgroundColor = ok ? 'var(--ui-tint-green-bg)' : 'var(--ui-tint-red-bg)';
        msg.style.borderColor = ok ? 'var(--ui-tint-green-border)' : 'var(--ui-tint-red-border)';
        msg.style.color = ok ? 'var(--ui-tint-green-text)' : 'var(--ui-tint-red-text)';
        msg.textContent = (ok ? '\u2713  ' : '\u26A0  ') + text;
        clearTimeout(showMsg._t);
        // Sucesso some sozinho; erro fica até a próxima ação, para dar tempo de ler.
        if (ok) showMsg._t = setTimeout(function () { msg.classList.add('hidden'); }, 2600);
    }

    function salvar(campo, valor, onOk, onFail) {
        fetch('/app/configuracoes/notificacoes', {
            method: 'PATCH',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': token,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify({ campo: campo, valor: valor })
        }).then(function (r) {
            return r.json().then(function (data) { return { ok: r.ok, data: data }; });
        }).then(function (res) {
            if (res.ok && res.data.success) {
                showMsg(true, 'Preferência salva.');
                if (onOk) onOk();
            } else {
                showMsg(false, (res.data.message) || 'Não foi possível salvar.');
                if (onFail) onFail();
            }
        }).catch(function () {
            showMsg(false, 'Falha de conexão.');
            if (onFail) onFail();
        });
    }

    // Toggles (checkbox real — clique no label e teclado disparam 'change' nativo).
    Array.prototype.forEach.call(document.querySelectorAll('.config-toggle-input'), function (el) {
        el.addEventListener('change', function () {
            var campo = el.getAttribute('data-campo');
            var novo = el.checked;
            el.disabled = true;
            salvar(campo, novo,
                function () { el.disabled = false; },
                function () { el.checked = !novo; el.disabled = false; } // rollback visual
            );
        });
    });

    // Selects (enum de frequência)
    Array.prototype.forEach.call(document.querySelectorAll('.config-select'), function (el) {
        var anterior = el.value;
        el.addEventListener('change', function () {
            var campo = el.getAttribute('data-campo');
            el.disabled = true;
            salvar(campo, el.value,
                function () { anterior = el.value; el.disabled = false; },
                function () { el.value = anterior; el.disabled = false; }
            );
        });
    });
})();
</script>
