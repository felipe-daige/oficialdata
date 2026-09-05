{{-- Marketing — ficha do cliente novo.

     Três blocos: como falar (com os modelos de mensagem prontos), o que a pessoa respondeu no
     cadastro e o registro do que já foi conversado. A mensagem sai do WhatsApp ou do e-mail de
     quem clica — o sistema monta o texto e guarda o desfecho.
     Ver docs/plataforma/perfil-marketing.md --}}
@php
    use App\Support\HoraBr;

    $nome = trim($cliente->name.' '.$cliente->sobrenome);
    $telefoneFmt = $cliente->telefone ? \App\Support\TelefoneBr::formatar($cliente->telefone) : null;
    $corResultado = [
        'pendente' => '#b45309',
        'respondeu' => '#1d4ed8',
        'sem_resposta' => '#6b7280',
        'agendado' => '#7c3aed',
        'convertido' => '#15803d',
        'descartado' => '#b91c1c',
    ];
    $trialAtivo = $cliente->trial_used && $cliente->trial_expires_at && \Carbon\Carbon::parse($cliente->trial_expires_at)->isFuture();
    $encerrado = in_array((string) $cliente->ultimo_contato_resultado, \App\Models\ContatoMarketing::RESULTADOS_ENCERRADOS, true);
    $retorno = $cliente->proximo_retorno_em && ! $encerrado ? \Carbon\Carbon::parse($cliente->proximo_retorno_em) : null;
    $atrasado = $retorno && $retorno->isPast();
    $primeiro = $modelos[0] ?? null;
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4">
            <a href="{{ route('app.marketing.index') }}" data-link class="text-[11px] font-semibold text-gray-500 hover:text-gray-800 uppercase tracking-wide">&larr; Clientes novos</a>
            <h1 class="text-lg sm:text-xl font-bold text-gray-900 mt-1">{{ $nome ?: 'Sem nome' }} <span class="text-[11px] font-mono text-gray-400">#{{ $cliente->id }}</span></h1>
            <div class="mt-1 flex flex-wrap gap-1">
                @if($cliente->ultimo_contato_resultado)
                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase text-white" style="background-color:{{ $corResultado[$cliente->ultimo_contato_resultado] ?? '#6b7280' }}">{{ $resultados[$cliente->ultimo_contato_resultado] ?? $cliente->ultimo_contato_resultado }}</span>
                @else
                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase text-white" style="background-color:#b45309">nunca contatado</span>
                @endif
                @if($cliente->marketing_opt_in)
                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase text-white" style="background-color:#15803d">aceitou contato de marketing</span>
                @else
                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase text-white" style="background-color:#b45309">não aceitou marketing</span>
                @endif
                @if(! $cliente->email_verified_at)
                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase text-white" style="background-color:#b45309">e-mail não confirmado</span>
                @endif
                @if($trialAtivo)
                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase text-white" style="background-color:#7c3aed">em teste até {{ HoraBr::de($cliente->trial_expires_at, 'd/m/Y') }}</span>
                @endif
            </div>
        </div>

        @include('autenticado.marketing.partials.nav', ['tab' => 'clientes'])

        @if($retorno)
            <div class="mb-4 rounded border p-3 text-[12px]"
                 style="border-color:{{ $atrasado ? 'var(--ui-tint-red-border)' : 'var(--ui-tint-amber-border)' }}; background-color:{{ $atrasado ? 'var(--ui-tint-red-bg)' : 'var(--ui-tint-amber-bg)' }}; color:{{ $atrasado ? 'var(--ui-tint-red-text)' : 'var(--ui-tint-amber-text)' }}">
                <strong>{{ $atrasado ? 'Retorno atrasado' : 'Retorno combinado' }}:</strong>
                {{ HoraBr::de($retorno, 'd/m/Y H:i') }}. Registrar um contato novo substitui esta data.
            </div>
        @endif

        @if(session('status'))
            <div class="mb-4 rounded border p-3 text-[12px]" style="border-color:var(--ui-tint-green-border); background-color:var(--ui-tint-green-bg); color:var(--ui-tint-green-text)" role="status">
                {{ session('status') }}
            </div>
        @endif

        @if($errors->any())
            <div class="mb-4 rounded border p-3 text-[12px]" style="border-color:var(--ui-tint-red-border); background-color:var(--ui-tint-red-bg); color:var(--ui-tint-red-text)" role="alert">
                <p class="font-bold">O contato não foi registrado.</p>
                <ul class="mt-1 list-disc pl-5 space-y-0.5">
                    @foreach($errors->all() as $erro)
                        <li>{{ $erro }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            {{-- Coluna 1: como falar e o que a pessoa disse no cadastro --}}
            <div class="space-y-4">
                <div class="bg-white rounded border border-gray-300 p-4" id="mkt-falar" data-modelos='@json($modelos)'>
                    <h2 class="text-[11px] font-bold text-gray-500 uppercase tracking-wide mb-3">Falar agora</h2>

                    @if($primeiro)
                        {{-- Modelo escolhido na tela e não texto fixo no código: quem escreve a
                             abordagem é marketing, e trocar a frase mora em config/marketing.php. --}}
                        <label for="mkt-modelo" class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Modelo de mensagem</label>
                        <select id="mkt-modelo" class="w-full text-[13px] py-2.5 px-3 border border-gray-300 rounded bg-white focus:border-gray-800 focus:ring-0 focus:outline-none mb-1">
                            @foreach($modelos as $i => $modelo)
                                <option value="{{ $i }}">{{ $modelo['titulo'] }}</option>
                            @endforeach
                        </select>
                        <p class="text-[10px] text-gray-400 mb-2" data-modelo-quando>{{ $primeiro['quando'] }}</p>
                        <textarea id="mkt-texto" rows="5" class="w-full text-[12px] py-2.5 px-3 border border-gray-300 rounded focus:border-gray-800 focus:ring-0 focus:outline-none mb-2">{{ $primeiro['texto'] }}</textarea>
                        <p class="text-[10px] text-gray-400 mb-2">
                            Pode editar antes de enviar: o botão abre o aplicativo já com este texto.
                        </p>
                    @endif

                    <div class="flex flex-col gap-2">
                        @if($primeiro && $primeiro['whatsapp'])
                            <a href="{{ $primeiro['whatsapp'] }}" target="_blank" rel="noopener" data-acao-whatsapp
                               class="admin-action inline-flex items-center justify-center gap-1.5 px-3 py-2.5 rounded-md text-[12px] font-bold uppercase tracking-wide text-white hover:opacity-90" style="background-color:#15803d">Abrir WhatsApp</a>
                        @else
                            <span class="inline-flex items-center justify-center px-3 py-2.5 rounded-md text-[12px] font-bold uppercase tracking-wide text-gray-400 border border-gray-200">Sem telefone cadastrado</span>
                        @endif
                        <a href="{{ $primeiro['mailto'] ?? 'mailto:'.$cliente->email }}" data-acao-email
                           class="admin-action inline-flex items-center justify-center gap-1.5 px-3 py-2.5 rounded-md border border-gray-300 text-[12px] font-bold uppercase tracking-wide text-gray-700 bg-white hover:bg-gray-50">Escrever e-mail</a>
                        @if($primeiro)
                            <button type="button" data-copiar-texto
                                    class="admin-action inline-flex items-center justify-center gap-1.5 px-3 py-2.5 rounded-md border border-gray-300 text-[12px] font-bold uppercase tracking-wide text-gray-700 bg-white hover:bg-gray-50">Copiar texto</button>
                        @endif
                    </div>

                    <dl class="mt-4 space-y-2 text-[12px]">
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">E-mail</dt><dd class="text-gray-900 text-right break-all">{{ $cliente->email }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Telefone</dt><dd class="text-gray-900 text-right">{{ $telefoneFmt ?: '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Empresa</dt><dd class="text-gray-900 text-right">{{ $cliente->empresa ?: '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Cargo</dt><dd class="text-gray-900 text-right">{{ $cliente->cargo ?: '—' }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Cadastrou em</dt><dd class="text-gray-900 text-right">{{ HoraBr::de($cliente->created_at, 'd/m/Y H:i') }}</dd></div>
                        <div class="flex justify-between gap-3"><dt class="text-gray-500">Origem</dt><dd class="text-gray-900 text-right">{{ $origem }}</dd></div>
                    </dl>

                    @unless($cliente->marketing_opt_in)
                        <p class="mt-3 text-[11px] rounded border p-2" style="border-color:var(--ui-tint-amber-border); background-color:var(--ui-tint-amber-bg); color:var(--ui-tint-amber-text)">
                            Esta pessoa não marcou o aceite de comunicações de marketing. Contato de suporte à conta que ela criou continua valendo; oferta e campanha, não.
                        </p>
                    @endunless
                </div>

                <div class="bg-white rounded border border-gray-300 p-4">
                    <h2 class="text-[11px] font-bold text-gray-500 uppercase tracking-wide mb-3">O que respondeu no cadastro</h2>
                    @if($perfilDeclarado === [])
                        <p class="text-[12px] text-gray-400">Conta criada fora do formulário público — não respondeu o questionário.</p>
                    @else
                        <dl class="space-y-2 text-[12px]">
                            @foreach($perfilDeclarado as $rotulo => $valor)
                                <div class="flex justify-between gap-3"><dt class="text-gray-500">{{ $rotulo }}</dt><dd class="text-gray-900 text-right">{{ $valor }}</dd></div>
                            @endforeach
                        </dl>
                    @endif
                </div>
            </div>

            {{-- Coluna 2-3: registrar contato + histórico --}}
            <div class="lg:col-span-2 space-y-4">
                <div class="bg-white rounded border border-gray-300 p-4">
                    <h2 class="text-[11px] font-bold text-gray-500 uppercase tracking-wide mb-1">Registrar contato</h2>
                    <p class="text-[11px] text-gray-400 mb-3">A mensagem sai do seu WhatsApp ou do seu e-mail. Aqui fica o registro para a equipe não abordar a mesma pessoa duas vezes.</p>
                    <form method="POST" action="{{ route('app.marketing.clientes.contatos.store', $cliente->id) }}" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        @csrf
                        <div>
                            <label for="canal" class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Canal</label>
                            <select id="canal" name="canal" required class="w-full text-[13px] py-2.5 px-3 border border-gray-300 rounded bg-white focus:border-gray-800 focus:ring-0 focus:outline-none">
                                @foreach($canais as $val => $lbl)
                                    <option value="{{ $val }}" @selected(old('canal', 'whatsapp') === $val)>{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="resultado" class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Resultado</label>
                            <select id="resultado" name="resultado" required class="w-full text-[13px] py-2.5 px-3 border border-gray-300 rounded bg-white focus:border-gray-800 focus:ring-0 focus:outline-none">
                                @foreach($resultados as $val => $lbl)
                                    <option value="{{ $val }}" @selected(old('resultado', 'pendente') === $val)>{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="sm:col-span-2">
                            <label for="anotacao" class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Anotação (opcional)</label>
                            <textarea id="anotacao" name="anotacao" rows="3" maxlength="2000" placeholder="O que a pessoa disse, o que ficou combinado, quando voltar a falar." class="w-full text-[13px] py-2.5 px-3 border border-gray-300 rounded focus:border-gray-800 focus:ring-0 focus:outline-none">{{ old('anotacao') }}</textarea>
                        </div>
                        <div>
                            <label for="retorno_dias" class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Voltar a falar</label>
                            <select id="retorno_dias" name="retorno_dias" class="w-full text-[13px] py-2.5 px-3 border border-gray-300 rounded bg-white focus:border-gray-800 focus:ring-0 focus:outline-none">
                                @foreach([0 => 'Sem retorno marcado', 1 => 'Amanhã', 2 => 'Em 2 dias', 3 => 'Em 3 dias', 7 => 'Em 1 semana', 15 => 'Em 15 dias', 30 => 'Em 30 dias'] as $val => $lbl)
                                    <option value="{{ $val }}" @selected((int) old('retorno_dias', 0) === $val)>{{ $lbl }}</option>
                                @endforeach
                            </select>
                            <p class="text-[10px] text-gray-400 mt-1">Cai às 9h e entra na fila de retornos. Quem virou cliente ou foi descartado não recebe retorno.</p>
                        </div>
                        <div>
                            <label for="contatado_em" class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Quando (opcional)</label>
                            <input id="contatado_em" type="datetime-local" name="contatado_em" value="{{ old('contatado_em') }}" class="w-full text-[13px] py-2.5 px-3 border border-gray-300 rounded focus:border-gray-800 focus:ring-0 focus:outline-none">
                            <p class="text-[10px] text-gray-400 mt-1">Em branco = agora. Horário de Brasília.</p>
                        </div>
                        <div class="sm:col-span-2 flex items-end">
                            <button type="submit" class="w-full sm:w-auto text-[12px] font-bold uppercase tracking-wide py-2.5 px-5 rounded text-white hover:opacity-90" style="background-color:#1d4ed8">Registrar</button>
                        </div>
                    </form>
                </div>

                <div class="bg-white rounded border border-gray-300 overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-200">
                        <h2 class="text-[11px] font-bold text-gray-500 uppercase tracking-wide">Histórico de contatos</h2>
                    </div>
                    <table class="w-full text-sm tabela-cards">
                        <thead class="bg-gray-50 text-[10px] uppercase tracking-wide text-gray-400">
                            <tr>
                                <th class="text-left px-3 py-2.5">Quando</th>
                                <th class="text-left px-3 py-2.5">Canal</th>
                                <th class="text-left px-3 py-2.5">Resultado</th>
                                <th class="text-left px-3 py-2.5">Anotação</th>
                                <th class="text-right px-3 py-2.5 w-28">Autor</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                        @forelse($historico as $contato)
                            <tr>
                                <td class="px-3 py-2.5 text-[12px] text-gray-600 whitespace-nowrap" data-label="Quando">
                                    {{ HoraBr::de($contato->contatado_em, 'd/m/Y H:i') }}
                                    @if($contato->proximo_contato_em)
                                        <span class="block text-[10px]" style="color:{{ $contato->retornoAtrasado() ? '#b91c1c' : '#7c3aed' }}">retorno {{ HoraBr::de($contato->proximo_contato_em, 'd/m/Y') }}</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 text-[12px] text-gray-700" data-label="Canal">{{ $contato->canalLabel() }}</td>
                                <td class="px-3 py-2.5" data-label="Resultado">
                                    <span class="inline-block px-2 py-0.5 rounded text-[10px] font-bold uppercase text-white" style="background-color:{{ $corResultado[$contato->resultado] ?? '#6b7280' }}">{{ $contato->resultadoLabel() }}</span>
                                </td>
                                <td class="px-3 py-2.5 text-[12px] text-gray-700" data-label="Anotação">{{ $contato->anotacao ?: '—' }}</td>
                                <td class="px-3 py-2.5 text-right text-[11px] text-gray-500" data-label="Autor">
                                    <span class="block">{{ trim(($contato->autor->name ?? '').' '.($contato->autor->sobrenome ?? '')) ?: 'removido' }}</span>
                                    @if(auth()->user()->is_admin || (int) $contato->autor_id === auth()->id())
                                        <form method="POST" action="{{ route('app.marketing.clientes.contatos.destroy', [$cliente->id, $contato->id]) }}" onsubmit="return confirm('Remover este registro de contato?');" class="mt-1">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-[10px] font-semibold uppercase tracking-wide" style="color:#b91c1c">Remover</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-3 py-10 text-center text-gray-400 text-sm">Ninguém falou com esta pessoa ainda.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // Trocar o modelo troca o texto E os dois links. Os links são montados aqui, e não só no
    // servidor, porque o texto é editável: quem ajustou a frase espera que o WhatsApp abra com o
    // que está na tela, não com o que veio pronto.
    (function () {
        const caixa = document.getElementById('mkt-falar');
        if (!caixa || caixa.dataset.ligado === '1') return;
        caixa.dataset.ligado = '1';

        const modelos = JSON.parse(caixa.dataset.modelos || '[]');
        const seletor = caixa.querySelector('#mkt-modelo');
        const texto = caixa.querySelector('#mkt-texto');
        const zap = caixa.querySelector('[data-acao-whatsapp]');
        const email = caixa.querySelector('[data-acao-email]');
        const quando = caixa.querySelector('[data-modelo-quando]');
        const copiar = caixa.querySelector('[data-copiar-texto]');
        if (!seletor || !texto) return;

        const atual = () => modelos[Number(seletor.value)] || null;

        const sincronizar = () => {
            const modelo = atual();
            if (!modelo) return;
            const corpo = texto.value;

            if (zap && modelo.whatsapp) {
                // O `wa.me` guarda o telefone canônico montado no servidor; só o texto muda.
                zap.href = modelo.whatsapp.split('?')[0] + '?text=' + encodeURIComponent(corpo);
            }
            if (email) {
                email.href = 'mailto:' + modelo.mailto.split('?')[0].replace('mailto:', '')
                    + '?subject=' + encodeURIComponent(modelo.assunto)
                    + '&body=' + encodeURIComponent(corpo + '\n\n');
            }
        };

        seletor.addEventListener('change', () => {
            const modelo = atual();
            if (!modelo) return;
            texto.value = modelo.texto;
            if (quando) quando.textContent = modelo.quando;
            sincronizar();
        });

        texto.addEventListener('input', sincronizar);

        if (copiar) {
            copiar.addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(texto.value);
                    copiar.textContent = 'Copiado';
                } catch (erro) {
                    // Clipboard bloqueado (contexto inseguro, permissão negada): selecionar o
                    // texto deixa o Ctrl+C funcionando em vez de não acontecer nada.
                    texto.select();
                    copiar.textContent = 'Use Ctrl+C';
                }
                setTimeout(() => { copiar.textContent = 'Copiar texto'; }, 2000);
            });
        }
    })();
</script>
