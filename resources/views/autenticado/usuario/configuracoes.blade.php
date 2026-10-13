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
@endphp

<div class="min-h-screen bg-gray-100">
    {{-- Largura TOTAL, igual às outras abas de Minha conta. Com `max-w-3xl mx-auto` no wrapper
         de fora, a faixa de abas nascia centrada e PULAVA na horizontal ao sair de Perfil; com
         `max-w-3xl` sem `mx-auto`, o conteúdo ficava preso à esquerda com meia tela vazia. --}}
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8 space-y-6">

        <x-abas-pagina familia="conta" atual="notificacoes"
            descricao="Escolha o que chega por e-mail e com que frequência." />

        <div id="msg-config" class="hidden text-sm rounded px-3 py-2"></div>

        {{-- Duas colunas na largura toda: as decisões (o que chega, quando chega) ficam na
             principal, e a coluna estreita responde "por onde chega" e "o que eu não consigo
             desligar". Com uma coluna só de 768px, metade da tela era margem morta. --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">

            {{-- ══ Coluna principal: as decisões ═══════════════════════════════════ --}}
            <div class="lg:col-span-8 space-y-5">

                {{-- Alertas --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3 flex-wrap">
                        <span class="text-base font-semibold text-gray-900">Alertas por e-mail</span>
                        <span class="text-sm text-gray-500">Desligado aqui, o alerta continua na central</span>
                    </div>
                    <div class="divide-y divide-gray-100">

                        {{-- Toggle: operacionais. O <input> é real (sr-only): dá acesso por teclado
                             (Tab + Espaço), estado anunciável por leitor de tela, e faz o <label>
                             inteiro ficar clicável — um <span> com onclick não dá nada disso. --}}
                        <label class="px-4 py-4 flex items-center justify-between gap-6 cursor-pointer">
                            <span class="min-w-0">
                                <span class="block text-sm text-gray-900 font-medium">Alertas operacionais</span>
                                <span class="block text-sm text-gray-500 mt-0.5">Certidão positiva, fornecedor irregular, gap de importação, divergências.</span>
                            </span>
                            <input type="checkbox" class="config-toggle-input sr-only" data-campo="alertas_operacionais" @checked($n['alertas_operacionais'] ?? false)>
                            <span class="config-toggle" aria-hidden="true"></span>
                        </label>

                        {{-- Toggle: monitoramento --}}
                        <label class="px-4 py-4 flex items-center justify-between gap-6 cursor-pointer">
                            <span class="min-w-0">
                                <span class="block text-sm text-gray-900 font-medium">Alertas de monitoramento</span>
                                <span class="block text-sm text-gray-500 mt-0.5">Mudança de situação cadastral de um CNPJ que você monitora.</span>
                            </span>
                            <input type="checkbox" class="config-toggle-input sr-only" data-campo="alertas_monitoramento" @checked($n['alertas_monitoramento'] ?? false)>
                            <span class="config-toggle" aria-hidden="true"></span>
                        </label>

                        {{-- Toggle: entrega da consulta por e-mail. Não é alerta de risco — é o
                             kit de documentos do lote chegando na caixa de entrada.
                             🔴 OPT-IN: nasce desligado. A consulta síncrona acaba com o cliente
                             olhando a tela; e-mail dizendo isso é flood. O rótulo vende o ANEXO,
                             que é a única coisa que a tela não dá. --}}
                        <label class="px-4 py-4 flex items-center justify-between gap-6 cursor-pointer">
                            <span class="min-w-0">
                                <span class="block text-sm text-gray-900 font-medium">Kit de documentos por e-mail</span>
                                <span class="block text-sm text-gray-500 mt-0.5">Desligado. Ligue para receber os documentos do lote em anexo (ZIP) quando a consulta termina — útil para arquivar sem voltar ao sistema. O resultado já aparece na tela e no Meus Arquivos.</span>
                            </span>
                            <input type="checkbox" class="config-toggle-input sr-only" data-campo="email_consulta_concluida" @checked($n['email_consulta_concluida'] ?? false)>
                            <span class="config-toggle" aria-hidden="true"></span>
                        </label>

                        {{-- Toggle: aviso de entrega também no WhatsApp. OPT-OUT: nasce ligado,
                             porque só leva o que chega HORAS depois (certidão de duas etapas),
                             quando o cliente já saiu da tela. O e-mail segue obrigatório. --}}
                        <label class="px-4 py-4 flex items-center justify-between gap-6 cursor-pointer">
                            <span class="min-w-0">
                                <span class="block text-sm text-gray-900 font-medium">Avisos no WhatsApp</span>
                                <span class="block text-sm text-gray-500 mt-0.5">Quando uma certidão que demora fica pronta, avisamos também no WhatsApp{{ filled(auth()->user()->telefone) ? ' ('.\App\Support\TelefoneBr::formatar(auth()->user()->telefone).')' : '' }}, com o PDF. O aviso por e-mail continua sempre.</span>
                            </span>
                            <input type="checkbox" class="config-toggle-input sr-only" data-campo="whatsapp_avisos" @checked($n['whatsapp_avisos'] ?? true)>
                            <span class="config-toggle" aria-hidden="true"></span>
                        </label>

                        {{-- Select: severidade mínima --}}
                        <div class="px-4 py-4 flex items-center justify-between gap-6 flex-wrap">
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm text-gray-900 font-medium">E-mail imediato a partir de</span>
                                <span class="block text-sm text-gray-500 mt-0.5">Alertas abaixo do nível escolhido só aparecem na central e no resumo.</span>
                            </span>
                            <select class="config-select text-sm py-2 px-3 border border-gray-300 rounded bg-white w-full sm:w-auto sm:min-w-[260px]" data-campo="alertas_severidade_minima">
                                <option value="media" @selected($sevMin === 'media')>Severidade média e alta</option>
                                <option value="alta" @selected($sevMin === 'alta')>Só severidade alta</option>
                            </select>
                        </div>

                        {{-- Cadência do monitoramento PROCESSUAL. Separada da severidade porque responde
                             outra pergunta: não "o que é importante", mas "quando quero saber".
                             Ver docs/verticais/advocacia/feats/digest-e-alertas.md (F4). --}}
                        <div class="px-4 py-4 flex items-center justify-between gap-6 flex-wrap">
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm text-gray-900 font-medium">Quando receber as movimentações dos processos</span>
                                <span class="block text-sm text-gray-500 mt-0.5">Aviso de véspera de prazo chega no dia, seja qual for a escolha — a data já está marcada e não volta.</span>
                            </span>
                            <select class="config-select text-sm py-2 px-3 border border-gray-300 rounded bg-white w-full sm:w-auto sm:min-w-[260px]" data-campo="alertas_monitoramento_cadencia">
                                <option value="imediato" @selected($cadencia === 'imediato')>Prazo e decisão na hora, o resto no resumo do dia</option>
                                <option value="diario" @selected($cadencia === 'diario')>Tudo uma vez por dia, às 18h</option>
                                <option value="semanal" @selected($cadencia === 'semanal')>Tudo uma vez por semana, na segunda</option>
                            </select>
                        </div>
                    </div>
                </div>

                {{-- Vencimento de certidão. Card próprio, e não mais duas linhas dentro de "Alertas":
                     é a única preferência aqui que responde "com quanta antecedência", e ela governa
                     os dois detectores diários (certidão judicial/imóvel e certidão fiscal). --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex items-center justify-between gap-3 flex-wrap">
                        <span class="text-base font-semibold text-gray-900">Vencimento de certidão</span>
                        <span class="text-sm text-gray-500">Um e-mail por faixa, não por dia</span>
                    </div>
                    <div class="divide-y divide-gray-100">

                        <div class="px-4 py-4 flex items-center justify-between gap-6 flex-wrap">
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm text-gray-900 font-medium">Avisar com antecedência de</span>
                                <span class="block text-sm text-gray-500 mt-0.5">Cada faixa gera um aviso, e o anterior se resolve sozinho. Vale para as certidões do seu acervo e para as de regularidade dos CNPJs consultados.</span>
                            </span>
                            <select class="config-select text-sm py-2 px-3 border border-gray-300 rounded bg-white w-full sm:w-auto sm:min-w-[260px]" data-campo="alertas_certidao_antecedencia">
                                @foreach($escadas['antes'] as $__valor => $__rotulo)
                                    <option value="{{ $__valor }}" @selected($certAntes === (string) $__valor)>{{ $__rotulo }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="px-4 py-4 flex items-center justify-between gap-6 flex-wrap">
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm text-gray-900 font-medium">Continuar lembrando depois de vencida</span>
                                <span class="block text-sm text-gray-500 mt-0.5">Certidão vencida só atrapalha quando alguém pede — licitação, contrato, financiamento —, e isso é sempre depois. Passado o prazo escolhido, o assunto silencia.</span>
                            </span>
                            <select class="config-select text-sm py-2 px-3 border border-gray-300 rounded bg-white w-full sm:w-auto sm:min-w-[260px]" data-campo="alertas_certidao_pos_vencimento">
                                @foreach($escadas['pos'] as $__valor => $__rotulo)
                                    <option value="{{ $__valor }}" @selected($certPos === (string) $__valor)>{{ $__rotulo }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>

                {{-- Resumo --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <span class="text-base font-semibold text-gray-900">Resumo periódico</span>
                    </div>
                    <div class="divide-y divide-gray-100">

                        <label class="px-4 py-4 flex items-center justify-between gap-6 cursor-pointer">
                            <span class="min-w-0">
                                <span class="block text-sm text-gray-900 font-medium">Receber resumo</span>
                                <span class="block text-sm text-gray-500 mt-0.5">Um panorama com os alertas e a atividade do período. Período vazio não gera e-mail.</span>
                            </span>
                            <input type="checkbox" class="config-toggle-input sr-only" data-campo="resumo_periodico" @checked($n['resumo_periodico'] ?? false)>
                            <span class="config-toggle" aria-hidden="true"></span>
                        </label>

                        <div class="px-4 py-4 flex items-center justify-between gap-6 flex-wrap">
                            <span class="min-w-0 flex-1">
                                <span class="block text-sm text-gray-900 font-medium">Frequência do resumo</span>
                                <span class="block text-sm text-gray-500 mt-0.5">Semanal (toda segunda) ou mensal (uma vez por mês). Nada se perde: o resumo cobre todo o período desde o anterior.</span>
                            </span>
                            <select class="config-select text-sm py-2 px-3 border border-gray-300 rounded bg-white w-full sm:w-auto sm:min-w-[260px]" data-campo="resumo_frequencia">
                                <option value="semanal" @selected($resumoFreq === 'semanal')>Semanal</option>
                                <option value="mensal" @selected($resumoFreq === 'mensal')>Mensal</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>

            {{-- ══ Coluna lateral: por onde chega, e o que não se desliga ═══════════ --}}
            <div class="lg:col-span-4 space-y-5">

                {{-- Canal --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <span class="text-base font-semibold text-gray-900">Canal de envio</span>
                    </div>
                    <div class="px-4 py-4">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="text-sm text-gray-900 font-medium">E-mail</p>
                                <p class="text-sm text-gray-500 break-all">{{ $user->email }}</p>
                            </div>
                            @if($emailAtivo)
                                <span class="shrink-0 text-sm font-semibold px-2 py-0.5 rounded text-white" style="background-color: #047857">Ativo</span>
                            @else
                                <span class="shrink-0 text-sm font-semibold px-2 py-0.5 rounded text-white" style="background-color: #b45309">Sem e-mail</span>
                            @endif
                        </div>
                        <p class="text-sm text-gray-500 mt-3 leading-relaxed">
                            Todo aviso desta tela sai por e-mail. Trocar o endereço é na aba
                            <a href="/app/perfil" data-link class="font-semibold text-gray-700 underline">Perfil</a> — a mudança só vale depois da confirmação no endereço novo.
                        </p>
                    </div>
                </div>

                {{-- A central é o outro destino de tudo o que se decide acima: sem esse ponteiro,
                     desligar um alerta parece apagá-lo. --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <span class="text-base font-semibold text-gray-900">Onde os alertas ficam</span>
                    </div>
                    <div class="px-4 py-4">
                        <p class="text-sm text-gray-500 leading-relaxed">
                            O que você desliga aqui deixa de chegar por e-mail, mas continua registrado na
                            Central de Alertas e no resumo do período. Nada é perdido — só deixa de interromper.
                        </p>
                        <a href="/app/alertas" data-link
                            class="mt-3 inline-flex items-center gap-1.5 text-sm font-semibold text-gray-700 underline">
                            Abrir a Central de Alertas
                        </a>
                    </div>
                </div>

                {{-- Nota que antes era rodapé centrado da página: virou card porque responde a uma
                     pergunta real ("por que ainda recebo e-mail com tudo desligado?"). --}}
                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                        <span class="text-base font-semibold text-gray-900">Sempre enviados</span>
                    </div>
                    <div class="px-4 py-4">
                        <ul class="space-y-2 text-sm text-gray-600">
                            @foreach([
                                'Confirmação e troca de e-mail',
                                'Pagamento, recarga e cobrança',
                                'Convite e mudança de acesso da equipe',
                            ] as $__sempre)
                                <li class="flex items-start gap-2">
                                    <span class="w-1.5 h-1.5 rounded-full shrink-0 mt-1.5" style="background-color: #6b7280"></span>
                                    <span>{{ $__sempre }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <p class="text-sm text-gray-500 mt-3 leading-relaxed">
                            Avisos de conta e cobrança fazem parte do serviço e não são desligáveis.
                        </p>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<style>
    /* O trilho é decorativo (aria-hidden); o estado real mora no <input> irmão. */
    .config-toggle { position: relative; display: inline-block; width: 42px; height: 24px; border-radius: 12px; background-color: var(--ui-surface-strong); flex-shrink: 0; transition: background-color .15s; }
    .config-toggle::after { content: ''; position: absolute; top: 2px; left: 2px; width: 20px; height: 20px; border-radius: 50%; background-color: var(--ui-surface); transition: left .15s; box-shadow: 0 1px 2px rgba(0,0,0,.2); }
    .config-toggle-input:checked + .config-toggle { background-color: var(--ui-action); }
    .config-toggle-input:checked + .config-toggle::after { left: 20px; }
    .config-toggle-input:disabled + .config-toggle { opacity: .5; }
    /* Foco por teclado precisa ser visível — o input é sr-only. */
    .config-toggle-input:focus-visible + .config-toggle { outline: 2px solid var(--ui-action); outline-offset: 2px; }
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
        msg.style.color = ok ? 'var(--ui-tint-green-text)' : 'var(--ui-tint-red-text)';
        msg.textContent = text;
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
