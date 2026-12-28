{{-- Card do BCB com valores: por que o valor não está aqui, e onde anotá-lo quando o titular passar.

     🔴 ENXUTO por decisão do dono do produto (2026-09-13). A primeira versão tinha título, três
     parágrafos, passo a passo, uma caixa com a mensagem de nove linhas e exigia anexar o PDF do SVR
     antes de digitar — "a mensagem tá gigante e precisa exportar um PDF". Ficou: uma frase, um botão
     que copia uma mensagem de duas linhas e um formulário recolhido, com o print opcional.

     O valor não vem da consulta porque não existe nela: o BCB devolve só `temValorAReceber`, e valor,
     banco e tipo ficam no SVR logado, que só o titular abre. Ver App\Services\Consultas\ValoresReceber\TelaSvr.

     Espera: $svr (TelaSvr::secao). --}}
@php
    $svrId = 'svr-'.substr(md5($svr['upload_url']), 0, 8);
    $temValores = !empty($svr['valores']);
@endphp
<div data-svr class="rounded border px-2.5 py-2" style="border-color:var(--ui-tint-action-border);background-color:var(--ui-tint-action-bg)">
    <p class="text-sm leading-relaxed text-gray-700">
        <strong>Quanto é e em qual banco?</strong> Só o titular vê, entrando com o gov.br dele.
        O Banco Central não mostra esse dado a mais ninguém.
    </p>

    <div class="mt-1.5 flex flex-col gap-1 sm:flex-row sm:flex-wrap sm:items-center sm:gap-2">
        <button type="button"
                data-svr-texto="{{ $svr['mensagem_cliente'] }}"
                data-svr-status="{{ $svrId }}-copia"
                title="{{ $svr['mensagem_cliente'] }}"
                onclick="window.copiarMensagemSvr && window.copiarMensagemSvr(this)"
                class="inline-flex min-h-10 w-full cursor-pointer items-center justify-center gap-1 rounded px-3 py-2 text-sm font-semibold text-white sm:w-auto"
                style="background-color:var(--ui-action)">
            Copiar mensagem
        </button>
        <span id="{{ $svrId }}-copia" class="text-sm text-gray-600" role="status" aria-live="polite"></span>
    </div>

    @if($temValores)
        {{-- Celular: lista de duas linhas por valor. A tabela de cinco colunas em 400px cortava o
             contato e quebrava "Conta corrente ou poupança…" em cinco linhas. --}}
        <ul class="mt-2 flex flex-col gap-1.5 sm:hidden">
            @foreach($svr['valores'] as $valor)
                <li class="border-b border-gray-200 pb-1.5 text-sm text-gray-700">
                    <div class="flex items-start justify-between gap-2">
                        <span class="font-semibold break-words">{{ $valor['instituicao'] }}</span>
                        <span class="font-semibold tabular-nums whitespace-nowrap">{{ $valor['valor_formatado'] }}</span>
                    </div>
                    <div class="flex items-start justify-between gap-2 text-gray-500">
                        <span class="break-words">{{ $valor['tipo_rotulo'] }}{{ !empty($valor['contato']) ? ' · '.$valor['contato'] : '' }}</span>
                        <button type="button"
                                data-svr-remover="{{ $valor['remover_url'] }}"
                                data-svr-rotulo="{{ $valor['instituicao'] }}: {{ $valor['valor_formatado'] }}"
                                onclick="window.removerValorSvr && window.removerValorSvr(this)"
                                class="cursor-pointer text-sm underline text-gray-500">
                            Remover
                        </button>
                    </div>
                </li>
            @endforeach
            <li class="flex items-start justify-between gap-2 text-sm text-gray-700">
                <span class="font-semibold">Total</span>
                <span class="font-bold tabular-nums whitespace-nowrap">{{ $svr['total_formatado'] }}</span>
            </li>
        </ul>
        <div class="mt-2 hidden overflow-x-auto sm:block">
            <table class="min-w-full text-sm text-gray-700">
                <thead>
                    <tr class="border-b border-gray-200 text-left text-gray-500">
                        <th class="py-1 pr-3 font-medium">Banco</th>
                        <th class="py-1 pr-3 font-medium text-right">Valor</th>
                        <th class="py-1 pr-3 font-medium">Tipo</th>
                        <th class="py-1 pr-3 font-medium">Contato</th>
                        <th class="py-1 font-medium"><span class="sr-only">Ações</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($svr['valores'] as $valor)
                        <tr class="border-b border-gray-200">
                            <td class="py-1 pr-3 break-words">{{ $valor['instituicao'] }}</td>
                            <td class="py-1 pr-3 text-right font-semibold tabular-nums whitespace-nowrap">{{ $valor['valor_formatado'] }}</td>
                            <td class="py-1 pr-3">{{ $valor['tipo_rotulo'] }}</td>
                            <td class="py-1 pr-3 break-words">{{ $valor['contato'] ?? '-' }}</td>
                            <td class="py-1 text-right whitespace-nowrap">
                                <button type="button"
                                        data-svr-remover="{{ $valor['remover_url'] }}"
                                        data-svr-rotulo="{{ $valor['instituicao'] }}: {{ $valor['valor_formatado'] }}"
                                        onclick="window.removerValorSvr && window.removerValorSvr(this)"
                                        class="cursor-pointer text-sm underline text-gray-500">
                                    Remover
                                </button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td class="py-1 pr-3 font-semibold">Total</td>
                        <td class="py-1 pr-3 text-right font-bold tabular-nums whitespace-nowrap">{{ $svr['total_formatado'] }}</td>
                        <td colspan="3"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
        {{-- Quem digitou fica à vista: o número não é da origem, é de quem anotou o que o titular passou. --}}
        @php $autores = collect($svr['valores'])->pluck('informado_por_nome')->filter()->unique()->implode(', '); @endphp
        <p class="mt-1 text-sm text-gray-500">
            Anotado por {{ $autores !== '' ? $autores : 'um usuário da conta' }}.
        </p>
    @endif

    @if(!empty($svr['telas']))
        <p class="mt-1 flex flex-wrap items-center gap-1.5 text-sm text-gray-600">
            <span>{{ count($svr['telas']) === 1 ? 'Print anexado:' : 'Prints anexados:' }}</span>
            @foreach($svr['telas'] as $tela)
                @if($tela['disponivel'])
                    {{-- Sem `data-link`: o SPA não pode injetar arquivo dentro do `#app`. --}}
                    <a href="{{ $tela['url'] }}?preview=1" target="_blank" rel="noopener"
                       data-preview-url="{{ $tela['url'] }}?preview=1"
                       data-download-url="{{ $tela['url'] }}"
                       data-preview-nome="{{ $tela['nome'] }}"
                       onclick="return window.abrirPreviewArquivo ? window.abrirPreviewArquivo(event, this) : true"
                       class="font-semibold break-words underline" style="color:var(--ui-action)">{{ $tela['nome'] }}</a>
                @else
                    <span class="break-words text-gray-500">{{ $tela['nome'] }} (removido em Meus Arquivos)</span>
                @endif
            @endforeach
        </p>
    @endif

    @if($svr['pode_informar'])
        <details class="mt-2">
            <summary class="cursor-pointer text-sm font-semibold" style="color:var(--ui-action)">
                {{ $temValores ? 'Anotar outro valor' : 'Anotar valor' }}
            </summary>
            <form class="mt-1.5 grid gap-x-3 gap-y-1.5 sm:grid-cols-2"
                  data-svr-valor-url="{{ $svr['valor_url'] }}"
                  data-svr-status="{{ $svrId }}-valor-status"
                  onsubmit="return window.registrarValorSvr ? window.registrarValorSvr(event, this) : false">
                <label class="block text-sm text-gray-700">
                    <span class="block mb-0.5">Banco</span>
                    <input type="text" name="instituicao" required maxlength="150"
                           class="w-full rounded border border-gray-300 bg-white px-2 py-1.5 text-sm">
                </label>
                <label class="block text-sm text-gray-700">
                    <span class="block mb-0.5">Valor</span>
                    <input type="text" name="valor" required maxlength="30" inputmode="decimal" placeholder="1.234,56"
                           class="w-full rounded border border-gray-300 bg-white px-2 py-1.5 text-sm">
                </label>
                <label class="block text-sm text-gray-700">
                    <span class="block mb-0.5">Tipo</span>
                    <select name="tipo" required class="w-full rounded border border-gray-300 bg-white px-2 py-1.5 text-sm">
                        <option value="">Escolha</option>
                        @foreach($svr['tipos'] as $chaveTipo => $rotuloTipo)
                            <option value="{{ $chaveTipo }}">{{ $rotuloTipo }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-sm text-gray-700">
                    <span class="block mb-0.5">Contato do banco (opcional)</span>
                    <input type="text" name="contato" maxlength="150"
                           class="w-full rounded border border-gray-300 bg-white px-2 py-1.5 text-sm">
                </label>
                <div class="flex flex-col gap-1 sm:col-span-2 sm:flex-row sm:flex-wrap sm:items-center sm:gap-2">
                    <button type="submit"
                            class="inline-flex min-h-10 w-full cursor-pointer items-center justify-center gap-1 rounded px-3 py-2 text-sm font-semibold text-white sm:w-auto"
                            style="background-color:var(--ui-action)">
                        Salvar valor
                    </button>
                    @if($svr['pode_enviar'])
                        {{-- Opcional: guarda o print que o titular mandou, como prova do número. O input
                             fica `sr-only`, não `hidden`, para o `<label>` abrir o seletor sem JS. --}}
                        <input type="file" id="{{ $svrId }}-arquivo" class="sr-only"
                               accept="{{ $svr['aceita'] }}"
                               data-svr-url="{{ $svr['upload_url'] }}"
                               data-svr-status="{{ $svrId }}-valor-status"
                               onchange="window.enviarTelaSvr && window.enviarTelaSvr(this)">
                        <label for="{{ $svrId }}-arquivo"
                               class="inline-flex min-h-10 w-full cursor-pointer items-center justify-center gap-1 rounded border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50 sm:w-auto">
                            Anexar print (opcional)
                        </label>
                    @endif
                    <span id="{{ $svrId }}-valor-status" class="text-sm text-gray-600" role="status" aria-live="polite"></span>
                </div>
            </form>
        </details>
    @endif
</div>

@once
<script>
{{-- Copia a mensagem do titular. `navigator.clipboard` só existe em contexto seguro; fora dele usa
     um campo temporário com `execCommand`, e se nem isso der, abre a mensagem para copiar à mão. --}}
window.copiarMensagemSvr = window.copiarMensagemSvr || function (botao) {
    var texto = botao.dataset.svrTexto || '';
    var status = document.getElementById(botao.dataset.svrStatus);
    var dizer = function (msg) { if (status) { status.textContent = msg; } };
    var ok = function () { dizer('Mensagem copiada. Mande para o titular pelo WhatsApp.'); };
    var fallback = function () {
        var campo = document.createElement('textarea');
        campo.value = texto;
        campo.setAttribute('readonly', '');
        campo.style.position = 'fixed';
        campo.style.opacity = '0';
        document.body.appendChild(campo);
        campo.select();
        var copiou = false;
        try { copiou = document.execCommand('copy'); } catch (e) {}
        document.body.removeChild(campo);
        if (copiou) { ok(); } else { window.prompt('Copie a mensagem:', texto); }
    };

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(texto).then(ok, fallback);
    } else {
        fallback();
    }
};

{{-- Resposta JSON com o 422 do Laravel legível: primeira mensagem de erro, ou a genérica. --}}
window.svrPrimeiroErro = window.svrPrimeiroErro || function (json, generica) {
    var erros = json && json.errors;
    if (erros) {
        for (var campo in erros) {
            if (erros[campo] && erros[campo][0]) { return erros[campo][0]; }
        }
    }
    return (json && json.message) || generica;
};

window.svrEnviarJson = window.svrEnviarJson || function (url, metodo, corpo) {
    var token = document.querySelector('meta[name="csrf-token"]');
    return fetch(url, {
        method: metodo,
        headers: {
            'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
            'Accept': 'application/json',
        },
        credentials: 'same-origin',
        body: corpo,
    }).then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (json) { return { ok: r.ok, json: json }; });
    });
};

{{-- Anexa o print (opcional). Não cobra. --}}
window.enviarTelaSvr = window.enviarTelaSvr || function (input) {
    var arquivo = input.files && input.files[0];
    var status = document.getElementById(input.dataset.svrStatus);
    if (!arquivo) { return; }

    var dizer = function (texto) { if (status) { status.textContent = texto; } };
    var corpo = new FormData();
    corpo.append('arquivo', arquivo);

    input.disabled = true;
    dizer('Enviando ' + arquivo.name + '…');

    window.svrEnviarJson(input.dataset.svrUrl, 'POST', corpo).then(function (res) {
        if (!res.ok || !res.json.success) {
            input.disabled = false;
            input.value = '';
            dizer(window.svrPrimeiroErro(res.json, 'Não foi possível anexar o print. Tente de novo.'));
            return;
        }
        dizer('Print anexado. Atualizando…');
        window.location.reload();
    }).catch(function () {
        input.disabled = false;
        input.value = '';
        dizer('Falha de rede ao anexar o print. Tente de novo.');
    });
};

window.registrarValorSvr = window.registrarValorSvr || function (evento, form) {
    evento.preventDefault();
    var status = document.getElementById(form.dataset.svrStatus);
    var botao = form.querySelector('button[type="submit"]');
    var dizer = function (texto) { if (status) { status.textContent = texto; } };

    botao.disabled = true;
    dizer('Salvando…');

    window.svrEnviarJson(form.dataset.svrValorUrl, 'POST', new FormData(form)).then(function (res) {
        if (!res.ok || !res.json.success) {
            botao.disabled = false;
            dizer(window.svrPrimeiroErro(res.json, 'Não foi possível salvar o valor. Tente de novo.'));
            return;
        }
        dizer('Valor salvo. Atualizando…');
        window.location.reload();
    }).catch(function () {
        botao.disabled = false;
        dizer('Falha de rede ao salvar o valor. Tente de novo.');
    });

    return false;
};

window.removerValorSvr = window.removerValorSvr || async function (botao) {
    if (!await window.confirmarAcao('Remover o valor ' + (botao.dataset.svrRotulo || '') + '?', 'Remover Valor')) {
        return;
    }
    botao.disabled = true;

    window.svrEnviarJson(botao.dataset.svrRemover, 'DELETE', null).then(function (res) {
        if (!res.ok) {
            botao.disabled = false;
            alert(window.svrPrimeiroErro(res.json, 'Não foi possível remover o valor.'));
            return;
        }
        window.location.reload();
    }).catch(function () {
        botao.disabled = false;
        alert('Falha de rede ao remover o valor.');
    });
};
</script>
@endonce
