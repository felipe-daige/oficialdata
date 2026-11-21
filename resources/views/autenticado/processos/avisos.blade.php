@php
    // Ícones de traço (24x24). Um mapa só, para a tela inteira falar a mesma língua visual.
    $icones = [
        'voltar' => 'M19 12H5M12 19l-7-7 7-7',
        'sino' => 'M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0',
        'whatsapp' => 'M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z',
        'email' => 'M4 4h16a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2zM22 6l-10 7L2 6',
        'sistema' => 'M22 12h-6l-2 3h-4l-2-3H2M5.5 5h13l3.5 7v6a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-6z',
        'relogio' => 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zM12 6v6l4 2',
        'lua' => 'M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z',
        'check' => 'M20 6L9 17l-5-5',
        'alerta' => 'M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0zM12 9v4M12 17h.01',
        'padrao' => 'M12 2l10 5-10 5L2 7zM2 17l10 5 10-5M2 12l10 5 10-5',
        'processo' => 'M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8zM14 2v6h6M8 13h8M8 17h5',
        'cliente' => 'M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 3a4 4 0 1 0 0 8 4 4 0 0 0 0-8z',
        'pasta' => 'M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z',
        'intimacoes_prazos' => 'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20zM12 6v6l4 2',
        'decisoes_sentencas' => 'M12 3v18M5 21h14M5 7h14M5 7l-3 7a3 3 0 0 0 6 0zM19 7l-3 7a3 3 0 0 0 6 0z',
        'audiencias_pericias' => 'M3 6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2zM16 2v4M8 2v4M3 10h18',
        'constricoes_pagamentos' => 'M5 11h14v10H5zM8 11V7a4 4 0 0 1 8 0v4',
        'encerramentos' => 'M3 4h18v4H3zM5 8v12h14V8M10 12h4',
        'demais_novidades' => 'M12 3v3M12 18v3M3 12h3M18 12h3M5.6 5.6l2.1 2.1M16.3 16.3l2.1 2.1M5.6 18.4l2.1-2.1M16.3 7.7l2.1-2.1',
    ];
    $icone = fn (string $nome) => '<svg class="av-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="'.($icones[$nome] ?? '').'"/></svg>';

    // O que cada categoria cobre, na língua do advogado (espelha `CategoriaAvisoProcessual`).
    $categoriasInfo = [
        'intimacoes_prazos' => ['Intimações, citações e decurso de prazo', 'red'],
        'decisoes_sentencas' => ['Decisões, sentenças e julgamentos', 'purple'],
        'audiencias_pericias' => ['Audiências designadas e perícias', 'action'],
        'constricoes_pagamentos' => ['Penhoras, bloqueios, depósitos e alvarás', 'amber'],
        'encerramentos' => ['Extinção, arquivamento e trânsito em julgado', 'green'],
        'demais_novidades' => ['Todo o resto, inclusive atos ainda não classificados', 'neutro'],
    ];
    $escopos = ['padrao' => 'Meu padrão', 'processo' => 'Um processo', 'cliente' => 'Um cliente', 'pasta' => 'Uma pasta'];
    $frequenciaNome = ['imediato' => 'Na hora', 'diario' => 'Resumo diário', 'semanal' => 'Resumo semanal', 'desligado' => 'Desligado'];
    $ator = app(\App\Support\AccountContext::class)->actor();
    // O que "Automático" faz naquela célula: lido do próprio resolvedor, para o rótulo não divergir do envio.
    $resolvedorAvisos = app(\App\Services\Monitoramento\ResolverRegraAvisoProcessual::class);
    $automatico = fn (string $categoria, string $canal) => mb_strtolower(
        $frequenciaNome[$resolvedorAvisos->automatico($ator, $categoria, $canal)] ?? 'desligado');
    $regrasPadrao = $escopo === 'padrao' ? collect() : \App\Models\ProcessoAvisoRegra::where('user_id', $ator->id)
        ->where('escopo', 'padrao')->get()->keyBy(fn ($r) => $r->categoria.':'.$r->canal);
    // Rótulo da opção de herança, já dizendo entre parênteses o que ela faz naquela célula.
    $herdarRotulo = function (string $categoria, string $canal) use ($escopo, $automatico, $regrasPadrao, $frequenciaNome) {
        if ($escopo === 'padrao') {
            return 'Automático ('.$automatico($categoria, $canal).')';
        }
        $f = $regrasPadrao->get($categoria.':'.$canal)?->frequencia;

        return 'Meu padrão ('.($f ? mb_strtolower($frequenciaNome[$f] ?? $f) : $automatico($categoria, $canal)).')';
    };

    $celularOk = \App\Support\TelefoneBr::ehCelular(\App\Support\TelefoneBr::canonico($ator->telefone));
    $whatsMotivo = match (true) {
        ! $preferencia->ativo => 'Ative os avisos primeiro',
        ! $preferencia->whatsapp_optin => 'Falta autorizar abaixo',
        ! $ator->whatsapp_avisos => 'Desligado nas preferências gerais',
        ! $celularOk => 'Cadastre um celular válido',
        ! config('services.evolution.avisos_ativo') => 'Canal indisponível no momento',
        default => null,
    };
    $emailMotivo = match (true) {
        ! $preferencia->ativo => 'Ative os avisos primeiro',
        ! $ator->alertas_monitoramento => 'Desligado nas preferências gerais',
        default => null,
    };
    $estadoNome = ['pendente' => 'aguardando', 'enfileirado' => 'na fila', 'processando' => 'enviando', 'aceito' => 'enviado',
        'suprimido' => 'não enviado (canal desligado)', 'indisponivel' => 'sem contato válido', 'indeterminado' => 'sem confirmação'];
@endphp

<style>
    .av { background: var(--ui-canvas); color: var(--ui-text); min-height: 100vh; padding: 24px 16px 48px; }
    .av-wrap { max-width: 1040px; margin: 0 auto; display: grid; gap: 20px; }
    .av-ico { width: 20px; height: 20px; flex: 0 0 auto; display: block; }
    .av-selo .av-ico { width: 22px; height: 22px; }
    .av a { color: var(--ui-action); }
    .av-topo { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 12px; }
    .av-voltar { display: inline-flex; align-items: center; gap: 6px; font-size: 14px; font-weight: 600; text-decoration: none; min-height: 44px; }
    .av h1 { font-size: 28px; font-weight: 700; letter-spacing: -.02em; display: flex; align-items: center; gap: 12px; }
    .av h1 .av-selo { width: 44px; height: 44px; }
    .av-sub { font-size: 16px; color: var(--ui-text-muted); margin-top: 6px; max-width: 60ch; }

    .av-flash { display: flex; align-items: center; gap: 10px; padding: 14px 16px; border-radius: 12px; font-size: 15px; font-weight: 600; border: 1px solid; }
    .av-flash--ok { background: var(--ui-tint-green-bg); border-color: var(--ui-tint-green-border); color: var(--ui-tint-green-text); }
    .av-flash--erro { background: var(--ui-tint-red-bg); border-color: var(--ui-tint-red-border); color: var(--ui-tint-red-text); }

    .av-status { display: grid; gap: 12px; grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .av-stat { display: flex; align-items: center; gap: 12px; padding: 14px 16px; border-radius: 14px; background: var(--ui-surface); border: 1px solid var(--ui-border); }
    .av-stat b { display: block; font-size: 16px; }
    .av-stat div span { display: block; font-size: 14px; color: var(--ui-text-muted); }
    .av-selo { width: 42px; height: 42px; border-radius: 12px; display: grid !important; place-items: center; flex: 0 0 auto; border: 1px solid; }
    .av-selo--green { background: var(--ui-tint-green-bg); border-color: var(--ui-tint-green-border); color: var(--ui-tint-green-text); }
    .av-selo--red { background: var(--ui-tint-red-bg); border-color: var(--ui-tint-red-border); color: var(--ui-tint-red-text); }
    .av-selo--amber { background: var(--ui-tint-amber-bg); border-color: var(--ui-tint-amber-border); color: var(--ui-tint-amber-text); }
    .av-selo--purple { background: var(--ui-tint-purple-bg); border-color: var(--ui-tint-purple-border); color: var(--ui-tint-purple-text); }
    .av-selo--action { background: var(--ui-tint-action-bg); border-color: var(--ui-tint-action-border); color: var(--ui-tint-action-text); }
    .av-selo--neutro { background: var(--ui-surface-muted); border-color: var(--ui-border); color: var(--ui-text-muted); }

    .av-card { background: var(--ui-surface); border: 1px solid var(--ui-border); border-radius: 16px; padding: 20px; display: grid; gap: 16px; }
    .av-card h2 { font-size: 20px; font-weight: 700; display: flex; align-items: center; gap: 10px; }
    .av-card h2 small { margin-left: auto; font-size: 14px; font-weight: 600; color: var(--ui-text-muted); }
    .av-dica { font-size: 15px; color: var(--ui-text-muted); }
    .av-passo { width: 28px; height: 28px; border-radius: 50%; background: var(--ui-action-solido); color: #fff; font-size: 15px; display: grid; place-items: center; flex: 0 0 auto; }

    .av-liga { display: grid; gap: 12px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .av-chave { display: flex; align-items: center; gap: 14px; padding: 14px 16px; border-radius: 14px; border: 1px solid var(--ui-border); background: var(--ui-surface-muted); cursor: pointer; min-height: 72px; }
    .av-chave:has(input:checked) { border-color: var(--ui-tint-action-border); background: var(--ui-tint-action-bg); }
    .av-chave b { display: block; font-size: 16px; } .av-chave div span { display: block; font-size: 14px; color: var(--ui-text-muted); }
    .av-chave input[type=checkbox] { appearance: none; -webkit-appearance: none; margin-left: auto; flex: 0 0 auto; width: 52px; height: 30px; border-radius: 999px;
        background: var(--ui-border-strong); position: relative; cursor: pointer; transition: background .15s; }
    .av-chave input[type=checkbox]::after { content: ''; position: absolute; top: 3px; left: 3px; width: 24px; height: 24px; border-radius: 50%; background: #fff; transition: transform .15s; box-shadow: 0 1px 3px rgba(0,0,0,.35); }
    .av-chave input[type=checkbox]:checked { background: var(--ui-action-solido); }
    .av-chave input[type=checkbox]:checked::after { transform: translateX(22px); }
    .av input:focus-visible, .av select:focus-visible, .av button:focus-visible, .av a:focus-visible { outline: 3px solid var(--ui-focus); outline-offset: 2px; }

    .av-horas { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; }
    .av-campo { display: grid; gap: 6px; font-size: 14px; font-weight: 600; color: var(--ui-text-muted); }
    .av-campo span { display: inline-flex; align-items: center; gap: 6px; }
    .av-campo .av-ico { width: 16px; height: 16px; }
    .av-campo input, .av-campo select, .av-sel { min-height: 44px; border-radius: 10px; border: 1px solid var(--ui-border-strong); background: var(--ui-surface); color: var(--ui-text); padding: 0 12px; font-size: 16px; font-family: inherit; }
    .av-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; min-height: 46px; padding: 0 20px; border-radius: 12px; border: 0; background: var(--ui-action-solido); color: #fff; font-size: 16px; font-weight: 700; cursor: pointer; }
    .av-btn:hover { background: var(--ui-action-hover); }
    .av-btn--leve { background: transparent; color: var(--ui-action); border: 1px solid var(--ui-border-strong); }
    .av-btn--leve:hover { background: var(--ui-surface-muted); }
    .av-horas .av-btn { margin-left: auto; }

    .av-abas { display: flex; flex-wrap: wrap; gap: 8px; }
    .av-aba { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; padding: 0 16px; border-radius: 999px; border: 1px solid var(--ui-border); background: var(--ui-surface-muted); color: var(--ui-text) !important; font-size: 15px; font-weight: 600; text-decoration: none; }
    .av-aba[aria-current=true] { background: var(--ui-action-solido); border-color: var(--ui-action-solido); color: #fff !important; }
    .av-alvo { display: flex; flex-wrap: wrap; gap: 12px; align-items: flex-end; padding: 14px; border-radius: 14px; background: var(--ui-surface-muted); border: 1px dashed var(--ui-border-strong); }
    .av-alvo .av-campo { flex: 1 1 200px; }

    .av-grade { display: grid; gap: 10px; }
    .av-cab, .av-cat { display: grid; grid-template-columns: minmax(0, 1fr) 250px 250px; gap: 12px; align-items: center; }
    .av-cab { padding: 0 16px; font-size: 14px; font-weight: 700; color: var(--ui-text-muted); }
    .av-cab span { display: inline-flex; align-items: center; gap: 6px; }
    .av-cat { padding: 12px 16px; border-radius: 14px; border: 1px solid var(--ui-border); background: var(--ui-surface-muted); }
    .av-cat__nome { display: flex; align-items: center; gap: 12px; min-width: 0; }
    .av-cat__nome b { display: block; font-size: 16px; } .av-cat__nome div span { display: block; font-size: 14px; color: var(--ui-text-muted); }
    .av-canal { display: grid; gap: 4px; font-size: 14px; font-weight: 600; color: var(--ui-text-muted); }
    .av-canal > span { display: none; align-items: center; gap: 6px; }
    .av-sel { width: 100%; font-weight: 600; }
    .av-sel:has(option[value=imediato]:checked) { border-color: var(--ui-tint-green-border); background: var(--ui-tint-green-bg); color: var(--ui-tint-green-text); }
    .av-sel:has(option[value=diario]:checked), .av-sel:has(option[value=semanal]:checked) { border-color: var(--ui-tint-action-border); background: var(--ui-tint-action-bg); color: var(--ui-tint-action-text); }
    .av-sel:has(option[value=desligado]:checked) { color: var(--ui-text-faint); }
    .av-sel option { background: var(--ui-surface); color: var(--ui-text); }
    .av-rodape { display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between; }

    .av details { border-top: 1px solid var(--ui-border-soft); padding-top: 12px; font-size: 14px; color: var(--ui-text-muted); }
    .av details summary { cursor: pointer; font-weight: 600; min-height: 32px; }
    .av details p { margin-top: 8px; max-width: 80ch; }

    .av-lista { display: grid; gap: 10px; }
    .av-item { display: flex; gap: 12px; padding: 12px 14px; border-radius: 14px; border: 1px solid var(--ui-border); background: var(--ui-surface-muted); }
    .av-item__corpo { min-width: 0; display: grid; gap: 6px; font-size: 15px; }
    .av-item__corpo b { font-size: 15px; } .av-item__corpo time { color: var(--ui-text-muted); font-weight: 500; }
    .av-item__texto { color: var(--ui-text-soft); overflow-wrap: anywhere; }
    .av-pilulas { display: flex; flex-wrap: wrap; gap: 6px; }
    .av-pilula { display: inline-flex; align-items: center; gap: 6px; min-height: 30px; padding: 0 10px; border-radius: 999px; font-size: 13px; font-weight: 600; border: 1px solid var(--ui-border); background: var(--ui-surface); color: var(--ui-text-muted); }
    .av-pilula .av-ico { width: 14px; height: 14px; }
    .av-pilula--on { border-color: var(--ui-tint-green-border); background: var(--ui-tint-green-bg); color: var(--ui-tint-green-text); }
    .av-pilula--info { border-color: var(--ui-tint-action-border); background: var(--ui-tint-action-bg); color: var(--ui-tint-action-text); }
    .av-links { display: flex; flex-wrap: wrap; gap: 14px; font-size: 14px; font-weight: 600; }
    .av-conf { display: grid; gap: 10px; grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .av-conf div { padding: 12px 14px; border-radius: 12px; border: 1px solid var(--ui-border); background: var(--ui-surface-muted); font-size: 14px; color: var(--ui-text-muted); }
    .av-conf b { display: block; font-size: 16px; color: var(--ui-text); }
    .av-atencao { display: flex; gap: 10px; align-items: center; padding: 12px 14px; border-radius: 12px; font-size: 15px; font-weight: 600; background: var(--ui-tint-amber-bg); border: 1px solid var(--ui-tint-amber-border); color: var(--ui-tint-amber-text); }

    @media (max-width: 760px) {
        .av h1 { font-size: 24px; }
        .av-status, .av-liga, .av-conf { grid-template-columns: 1fr; }
        .av-cab { display: none; }
        .av-cat { grid-template-columns: 1fr; }
        .av-canal > span { display: inline-flex; }
        .av-horas .av-btn, .av-rodape .av-btn { width: 100%; margin-left: 0; }
        .av-card { padding: 16px; }
    }
</style>

<div class="av">
    <div class="av-wrap">
        <div class="av-topo">
            <div>
                <a href="{{ route('app.processos.index') }}" data-link class="av-voltar">{!! $icone('voltar') !!} Processos</a>
                <h1><span class="av-selo av-selo--action">{!! $icone('sino') !!}</span>Avisos do acompanhamento</h1>
                <p class="av-sub">Escolha o que importa para você e por onde quer ser avisado quando um processo andar.</p>
            </div>
            <a href="{{ route('app.configuracoes') }}" data-link class="av-voltar">Preferências gerais</a>
        </div>

        @if (session('success')) <p role="status" class="av-flash av-flash--ok">{!! $icone('check') !!} {{ session('success') }}</p> @endif
        @if ($errors->any()) <div role="alert" class="av-flash av-flash--erro">{!! $icone('alerta') !!} {{ $errors->first() }}</div> @endif

        <div class="av-status" aria-label="Situação dos canais">
            <div class="av-stat"><span class="av-selo av-selo--{{ $preferencia->ativo ? 'green' : 'neutro' }}">{!! $icone('sino') !!}</span>
                <div><b>Avisos {{ $preferencia->ativo ? 'ligados' : 'desligados' }}</b><span>{{ $preferencia->ativo ? 'Você recebe conforme as regras abaixo' : 'Nada é enviado até você ativar' }}</span></div></div>
            <div class="av-stat"><span class="av-selo av-selo--{{ $whatsMotivo ? 'neutro' : 'green' }}">{!! $icone('whatsapp') !!}</span>
                <div><b>WhatsApp {{ $whatsMotivo ? 'indisponível' : 'pronto' }}</b><span>{{ $whatsMotivo ?: 'Mensagens no seu celular' }}</span></div></div>
            <div class="av-stat"><span class="av-selo av-selo--{{ $emailMotivo ? 'neutro' : 'green' }}">{!! $icone('email') !!}</span>
                <div><b>E-mail {{ $emailMotivo ? 'indisponível' : 'pronto' }}</b><span>{{ $emailMotivo ?: 'Segue seu ritmo geral de alertas' }}</span></div></div>
        </div>

        <section class="av-card" aria-labelledby="aviso-ativacao">
            <h2 id="aviso-ativacao"><span class="av-passo">1</span>Ligar os avisos</h2>
            <form method="POST" action="{{ route('app.processos.avisos.preferencias') }}" style="display:grid; gap:16px">
                @csrf
                <div class="av-liga">
                    <label class="av-chave"><span class="av-selo av-selo--action">{!! $icone('sino') !!}</span>
                        <div><b>Ativar avisos personalizados</b><span>Vale só para você, não para a equipe</span></div>
                        <input type="hidden" name="ativo" value="0"><input type="checkbox" name="ativo" value="1" @checked($preferencia->ativo)></label>
                    <label class="av-chave"><span class="av-selo av-selo--green">{!! $icone('whatsapp') !!}</span>
                        <div><b>Autorizar WhatsApp processual</b><span>Exige celular válido no seu cadastro</span></div>
                        <input type="hidden" name="whatsapp_optin" value="0"><input type="checkbox" name="whatsapp_optin" value="1" @checked($preferencia->whatsapp_optin)></label>
                </div>
                <div class="av-horas">
                    <label class="av-campo"><span>{!! $icone('relogio') !!} Horário do resumo (São Paulo)</span>
                        <input type="time" name="diario_hora" value="{{ $preferencia->diario_hora ?: '18:00' }}"></label>
                    <label class="av-campo"><span>{!! $icone('lua') !!} Não incomodar de</span>
                        <input type="time" name="silencio_inicio" value="{{ $preferencia->silencio_inicio }}"></label>
                    <label class="av-campo"><span>até</span>
                        <input type="time" name="silencio_fim" value="{{ $preferencia->silencio_fim }}"></label>
                    <button type="submit" class="av-btn">{!! $icone('check') !!} Salvar ativação</button>
                </div>
            </form>
        </section>

        <section class="av-card" aria-labelledby="aviso-regras">
            <h2 id="aviso-regras"><span class="av-passo">2</span>O que importa para você</h2>
            <p class="av-dica">Para cada tipo de novidade, escolha como quer ser avisado em cada canal. A Central do sistema registra tudo, sempre.</p>

            <nav class="av-abas" aria-label="Para quais processos vale a regra">
                @foreach ($escopos as $valor => $rotulo)
                    <a href="{{ route('app.processos.avisos', $valor === 'padrao' ? [] : ['escopo' => $valor]) }}" data-link data-no-active data-escopo="{{ $valor }}"
                        class="av-aba" aria-current="{{ $escopo === $valor ? 'true' : 'false' }}">{!! $icone($valor) !!} {{ $rotulo }}</a>
                @endforeach
            </nav>

            @if ($escopo !== 'padrao')
                <form method="GET" action="{{ route('app.processos.avisos') }}" class="av-alvo">
                    <input type="hidden" name="escopo" value="{{ $escopo }}">
                    <label class="av-campo"><span>Buscar</span><input name="busca_alvo" value="{{ $busca }}" placeholder="Número ou nome"></label>
                    <label class="av-campo"><span>{{ ['processo' => 'Processo', 'cliente' => 'Cliente', 'pasta' => 'Pasta'][$escopo] }}</span>
                        <select name="escopo_id">
                            @if ($escopo === 'processo') @foreach ($processos as $p)<option value="{{ $p->id }}" @selected($escopoId === $p->id)>{{ $p->numero_formatado ?: $p->numero_cnj }}</option>@endforeach @endif
                            @if ($escopo === 'cliente') @foreach ($clientes as $c)<option value="{{ $c->id }}" @selected($escopoId === $c->id)>{{ $c->nome ?: $c->razao_social ?: '#'.$c->id }}</option>@endforeach @endif
                            @if ($escopo === 'pasta') @foreach ($pastas as $p)<option value="{{ $p->id }}" @selected($escopoId === $p->id)>{{ $p->nome }}</option>@endforeach @endif
                        </select></label>
                    <button class="av-btn av-btn--leve">Abrir regras</button>
                </form>
            @endif

            @if ($escopo === 'padrao' || $escopoId)
            <form method="POST" action="{{ route('app.processos.avisos.regra') }}" class="av-grade">
                @csrf<input type="hidden" name="escopo" value="{{ $escopo }}"><input type="hidden" name="escopo_id" value="{{ $escopoId }}">
                <div class="av-cab" aria-hidden="true"><span>Tipo de novidade</span><span>{!! $icone('email') !!} E-mail</span><span>{!! $icone('whatsapp') !!} WhatsApp</span></div>
                @foreach (\App\Services\Monitoramento\CategoriaAvisoProcessual::ROTULOS as $categoria => $rotulo)
                    <fieldset class="av-cat">
                        <legend class="sr-only">{{ $rotulo }}</legend>
                        <div class="av-cat__nome"><span class="av-selo av-selo--{{ $categoriasInfo[$categoria][1] }}">{!! $icone($categoria) !!}</span>
                            <div><b>{{ $rotulo }}</b><span>{{ $categoriasInfo[$categoria][0] }}</span></div></div>
                        @foreach (['email' => 'E-mail', 'whatsapp' => 'WhatsApp'] as $canal => $canalNome)
                            @php $atual = $regras->get($categoria.':'.$canal)?->frequencia ?? 'herdar'; @endphp
                            <label class="av-canal"><span>{!! $icone($canal) !!} {{ $canalNome }}</span>
                                <select name="regras[{{ $categoria }}][{{ $canal }}]" class="av-sel" aria-label="{{ $rotulo }} por {{ $canalNome }}">
                                    <option value="herdar" @selected($atual === 'herdar')>{{ $herdarRotulo($categoria, $canal) }}</option>
                                    @foreach ($frequenciaNome as $valor => $nome)
                                        <option value="{{ $valor }}" @selected($atual === $valor)>{{ $nome }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endforeach
                    </fieldset>
                @endforeach
                <div class="av-rodape">
                    <span class="av-dica">{{ $escopo === 'padrao' ? '“Automático”: prazos, decisões, audiências e constrições na hora; o resto no resumo.' : 'Regra de processo vence a de cliente, que vence a de pasta, que vence seu padrão.' }}</span>
                    <button type="submit" class="av-btn">{!! $icone('check') !!} Salvar regras deste escopo</button>
                </div>
            </form>
            @else <p class="av-dica">Nenhum alvo encontrado. Busque por nome ou número.</p> @endif

            <details>
                <summary>Como funciona, em detalhe</summary>
                <p>“Na hora” é logo após a próxima leitura do tribunal, não uma consulta contínua. Resumos diários e semanais agrupam as novidades da janela. A Central mantém o alerta e a trilha mesmo com o canal externo desligado.</p>
                <p>“Demais novidades” inclui atos ainda desconhecidos; desligar essa linha pode ocultá-los dos canais externos. Duas pastas com escolhas diferentes usam seu padrão.</p>
                <p>Avisos de véspera e publicações de OAB seguem as preferências gerais; esta tela configura novidades dos processos acompanhados.</p>
            </details>
        </section>

        @if ($escopo === 'processo' && $confianca)
            <section class="av-card" aria-labelledby="aviso-confianca">
                <h2 id="aviso-confianca">{!! $icone('relogio') !!} Confiança da leitura</h2>
                <div class="av-conf">
                    <div>Última resposta útil<b>{{ $confianca['ultimo_sucesso'] ? \Carbon\Carbon::parse($confianca['ultimo_sucesso'])->timezone('America/Sao_Paulo')->format('d/m/Y H:i') : 'ainda não registrada' }}</b></div>
                    <div>Última tentativa<b>{{ $confianca['ultima_tentativa'] ? \Carbon\Carbon::parse($confianca['ultima_tentativa'])->timezone('America/Sao_Paulo')->format('d/m/Y H:i') : 'não registrada' }}</b>{{ $confianca['ultimo_desfecho'] ?: 'sem desfecho' }}</div>
                    <div>Próxima leitura prevista<b>{{ $confianca['proxima_prevista']?->timezone('America/Sao_Paulo')->format('d/m/Y H:i') ?: 'não informada' }}</b></div>
                </div>
                @if ($confianca['atrasado']) <p class="av-atencao">{!! $icone('alerta') !!} Leitura atrasada.</p> @endif
                @if ($confianca['pausa']) <p class="av-atencao">{!! $icone('alerta') !!} Monitoramento pausado: {{ $confianca['pausa'] }}.</p> @endif
                @if ($confianca['lacuna'] || $confianca['cobertura_parcial']) <p class="av-atencao">{!! $icone('alerta') !!} Há lacuna ou cobertura parcial declarada pela origem. Confira a ficha.</p> @endif
                <p class="av-dica">Falhas posteriores não apagam a última resposta válida. Estes dados não comprovam cobertura integral do tribunal.</p>
            </section>
        @endif

        @if ($escopo === 'padrao' || $escopoId)
            <section class="av-card" aria-labelledby="aviso-previa">
                <h2 id="aviso-previa"><span class="av-passo">3</span>Veja como ficaria<small>últimos {{ $previa->count() }} atos</small></h2>
                <p class="av-dica">Simulação com os atos recentes dos seus processos. Nada é consultado nem enviado.</p>
                @if ($conflitos) <p class="av-atencao">{!! $icone('alerta') !!} Há conflito entre pastas; seu padrão foi usado nas escolhas conflitantes.</p> @endif
                <ul class="av-lista">@forelse ($previa as $item)
                    @php $info = $categoriasInfo[$item['categoria']] ?? ['', 'neutro']; @endphp
                    <li class="av-item"><span class="av-selo av-selo--{{ $info[1] }}">{!! $icone($item['categoria']) !!}</span>
                        <div class="av-item__corpo">
                            <div><b>{{ \App\Services\Monitoramento\CategoriaAvisoProcessual::ROTULOS[$item['categoria']] }}</b> <time>· {{ $item['data'] ?: 'data do ato não informada' }}</time></div>
                            <div class="av-item__texto">{{ \Illuminate\Support\Str::limit($item['texto'], 180) }}</div>
                            <div class="av-pilulas">
                                <span class="av-pilula av-pilula--on">{!! $icone('sistema') !!} Central</span>
                                @foreach (['email' => 'E-mail', 'whatsapp' => 'WhatsApp'] as $canal => $canalNome)
                                    @php $f = $item['canais'][$canal]; @endphp
                                    <span class="av-pilula {{ $f === 'imediato' ? 'av-pilula--on' : (isset($frequenciaNome[$f]) && $f !== 'desligado' ? 'av-pilula--info' : '') }}">{!! $icone($canal) !!} {{ $canalNome }}: {{ mb_strtolower($frequenciaNome[$f] ?? 'canal não ativado') }}</span>
                                @endforeach
                            </div>
                            <div class="av-links"><a href="{{ route('app.processos.show', $item['processo_id']) }}" data-link>Abrir processo</a>
                                @if ($podeCriarTarefa) <a href="{{ route('app.tarefas.create', ['tipo'=>'tarefa','origem_tipo'=>'processo','origem_id'=>$item['processo_id']]) }}" data-link>Criar tarefa e atribuir responsável</a> @endif</div>
                        </div>
                    </li>@empty <li class="av-dica">Sem atos locais nessa amostra.</li> @endforelse</ul>
                <details><summary>Limites da simulação</summary><p>Não recompõe lacunas da coleta. Mudanças de regra anteriores não podem ser recuperadas.</p></details>
            </section>
        @endif

        <section class="av-card" aria-labelledby="aviso-entregas">
            <h2 id="aviso-entregas">{!! $icone('sistema') !!} Histórico de envios</h2>
            <div class="av-pilulas">@forelse ($entregas as $e)<span class="av-pilula {{ $e->estado === 'aceito' ? 'av-pilula--on' : '' }}">{!! $icone($e->canal) !!} {{ ['sistema' => 'Central', 'email' => 'E-mail', 'whatsapp' => 'WhatsApp'][$e->canal] ?? ucfirst($e->canal) }} · {{ $estadoNome[$e->estado] ?? $e->estado }}: {{ $e->total }}</span>@empty<span class="av-dica">Nenhum envio registrado ainda.</span>@endforelse</div>
            <p class="av-dica">“Enviado” significa aceito pelo transportador; não prova leitura pelo destinatário.</p>
        </section>
    </div>
</div>
