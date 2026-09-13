{{-- Card do BCB com valores: o caminho até o valor, o banco e o tipo.

     O BCB só diz que existem valores; o resto fica no SVR logado, que só o TITULAR abre. Este
     bloco faz as três coisas que o usuário precisa: entender por que o valor não está aqui,
     mandar ao titular uma mensagem pronta e anexar a tela que ele devolver.
     Fonte única: App\Services\Consultas\ValoresReceber\TelaSvr.

     Espera: $svr (TelaSvr::secao) e $bloco. --}}
@php
    $svrId = 'svr-'.substr(md5($svr['upload_url']), 0, 8);
@endphp
<div data-svr class="rounded border px-2.5 py-2" style="border-color:var(--ui-tint-action-border);background-color:var(--ui-tint-action-bg)">
    <p class="text-sm font-semibold" style="color:var(--ui-tint-action-text)">Quanto é e em qual banco</p>
    <p class="mt-1 text-sm leading-relaxed text-gray-700">
        O Banco Central informa aqui só que existem valores. O valor, o banco e o tipo aparecem
        apenas para o titular, no Sistema de Valores a Receber (SVR), com a conta gov.br dele.
    </p>
    <ol class="mt-1 list-decimal list-inside text-sm leading-relaxed text-gray-700">
        <li>Envie ao titular a mensagem abaixo.</li>
        <li>Ele entra no SVR e salva a tela.</li>
        <li>Anexe aqui a tela que ele mandar.</li>
    </ol>

    <label for="{{ $svrId }}-mensagem" class="sr-only">Mensagem para o titular</label>
    <textarea id="{{ $svrId }}-mensagem" readonly rows="9"
              class="mt-2 w-full rounded border border-gray-200 bg-white px-2 py-1.5 text-sm text-gray-700">{{ $svr['mensagem_cliente'] }}</textarea>

    <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
        <button type="button"
                data-svr-mensagem="{{ $svrId }}-mensagem"
                onclick="window.copiarMensagemSvr && window.copiarMensagemSvr(this)"
                class="inline-flex min-h-10 items-center gap-1 rounded px-3 py-2 text-sm font-semibold text-white"
                style="background-color:var(--ui-action)">
            Copiar mensagem
        </button>

        @if($svr['pode_enviar'])
            {{-- O input fica `sr-only`, não `hidden`: o `<label>` abre o seletor sem JS, e o
                 `hidden` do Tailwind v4 perde para classe de display em alguns componentes. --}}
            <input type="file" id="{{ $svrId }}-arquivo" class="sr-only"
                   accept="{{ $svr['aceita'] }}"
                   data-svr-url="{{ $svr['upload_url'] }}"
                   data-svr-status="{{ $svrId }}-status"
                   onchange="window.enviarTelaSvr && window.enviarTelaSvr(this)">
            <label for="{{ $svrId }}-arquivo"
                   class="inline-flex min-h-10 cursor-pointer items-center gap-1 rounded border border-gray-300 bg-white px-3 py-2 text-sm font-semibold text-gray-700 hover:bg-gray-50">
                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M12 4v12m0-12l-4 4m4-4l4 4"/>
                </svg>
                Anexar tela do SVR
            </label>
        @endif
    </div>
    <p id="{{ $svrId }}-status" class="mt-1 text-sm text-gray-600" role="status" aria-live="polite">
        @if($svr['pode_enviar'])
            PDF, PNG, JPG ou WEBP, até {{ $svr['max_mb'] }} MB. Não gera cobrança; o arquivo fica em Meus Arquivos.
        @else
            Esta consulta já tem {{ $svr['max_telas'] }} telas anexadas.
        @endif
    </p>

    @if(!empty($svr['telas']))
        <div class="mt-2 border-t border-gray-200 pt-2">
            <p class="text-sm font-semibold text-gray-700">Telas do SVR enviadas pelo titular</p>
            <ul class="mt-1 flex flex-col gap-1.5">
                @foreach($svr['telas'] as $tela)
                    <li class="flex flex-wrap items-center gap-1.5 text-sm text-gray-700">
                        @if($tela['disponivel'])
                            {{-- Sem `data-link`: o SPA não pode injetar arquivo dentro do `#app`. --}}
                            <a href="{{ $tela['url'] }}?preview=1" target="_blank" rel="noopener"
                               data-preview-url="{{ $tela['url'] }}?preview=1"
                               data-download-url="{{ $tela['url'] }}"
                               data-preview-nome="{{ $tela['nome'] }}"
                               onclick="return window.abrirPreviewArquivo ? window.abrirPreviewArquivo(event, this) : true"
                               class="font-semibold break-words underline" style="color:var(--ui-action)">{{ $tela['nome'] }}</a>
                        @else
                            <span class="break-words text-gray-500">{{ $tela['nome'] }} — removida em Meus Arquivos</span>
                        @endif
                        <span class="text-gray-500">
                            @if(!empty($tela['enviado_por_nome'])) anexada por {{ $tela['enviado_por_nome'] }} @endif
                            @if(!empty($tela['enviado_em'])) em {{ $tela['enviado_em'] }} @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>

@once
<script>
{{-- Copia a mensagem do titular. `navigator.clipboard` só existe em contexto seguro; fora dele
     (ou se o navegador recusar) seleciona o texto para o Ctrl+C, que é melhor que falhar calado. --}}
window.copiarMensagemSvr = window.copiarMensagemSvr || function (botao) {
    var campo = document.getElementById(botao.dataset.svrMensagem);
    if (!campo) { return; }

    var confirmar = function () {
        var rotulo = botao.textContent;
        botao.textContent = 'Mensagem copiada';
        setTimeout(function () { botao.textContent = rotulo; }, 2500);
    };
    var selecionar = function () {
        campo.focus();
        campo.select();
        try { if (document.execCommand('copy')) { confirmar(); return; } } catch (e) {}
        botao.textContent = 'Use Ctrl+C para copiar';
    };

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(campo.value).then(confirmar, selecionar);
    } else {
        selecionar();
    }
};

{{-- Envia a tela escolhida. Não cobra — o texto de apoio já diz isso, então não há confirmação. --}}
window.enviarTelaSvr = window.enviarTelaSvr || function (input) {
    var arquivo = input.files && input.files[0];
    var status = document.getElementById(input.dataset.svrStatus);
    if (!arquivo) { return; }

    var dizer = function (texto) { if (status) { status.textContent = texto; } };
    var token = document.querySelector('meta[name="csrf-token"]');
    var corpo = new FormData();
    corpo.append('arquivo', arquivo);

    input.disabled = true;
    dizer('Enviando ' + arquivo.name + '…');

    fetch(input.dataset.svrUrl, {
        method: 'POST',
        headers: {
            'X-CSRF-TOKEN': token ? token.getAttribute('content') : '',
            'Accept': 'application/json',
        },
        credentials: 'same-origin',
        body: corpo,
    }).then(function (r) {
        return r.json().catch(function () { return {}; }).then(function (json) { return { ok: r.ok, json: json }; });
    }).then(function (res) {
        if (!res.ok || !res.json.success) {
            var erros = res.json.errors && res.json.errors.arquivo;
            input.disabled = false;
            input.value = '';
            dizer((erros && erros[0]) || res.json.message || 'Não foi possível anexar a tela. Tente de novo.');
            return;
        }

        dizer('Tela anexada. Atualizando…');
        window.location.reload();
    }).catch(function () {
        input.disabled = false;
        input.value = '';
        dizer('Falha de rede ao anexar a tela. Tente de novo.');
    });
};
</script>
@endonce
