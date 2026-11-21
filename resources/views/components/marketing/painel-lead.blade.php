{{-- Ficha do lead — UMA peça, três molduras: painel direito do split de /app/marketing, corpo da
     página /app/marketing/ficha/{id} e coluna ao lado da thread em /app/whatsapp.

     🔴 Nunca consulta banco por conta própria. Recebe a linha já projetada por
     `MarketingClientesService` — a projeção fechada de COLUNAS é a fronteira de dados do
     marketing, e uma view que consultasse `User::find()` a atravessaria de lado.

     Ver docs/plataforma/perfil-marketing.md --}}
@props([
    'cliente',
    'perfilDeclarado' => [],
    'historico' => null,
    'modelos' => [],
    'origem' => 'marketing',
    'conversaId' => null,
    // Filtros da fila, repassados ao formulário como campos ocultos: registrar do split tem de
    // devolver a MESMA lista, senão anotar um contato zera o recorte em que se estava trabalhando.
    'filtros' => [],
    // A fila principal usa uma superfície única e detalhes recolhidos.
    'simples' => false,
])
@php
    use App\Support\HoraBr;

    // Ator de verdade (impersonação diverge do dono da conta) — mesmo fallback de
    // `WhatsappController::ator()`, porque este componente é incluído por 3 controllers
    // diferentes e nenhum garante `AccountContext` ligado.
    $ator = app()->bound(\App\Support\AccountContext::class)
        ? app(\App\Support\AccountContext::class)->actor()
        : auth()->user();

    $nome = \App\Support\TextoOficial::nomePessoa($cliente->name.' '.$cliente->sobrenome) ?: 'Sem nome';
    $telefoneFmt = $cliente->telefone ? \App\Support\TelefoneBr::formatar($cliente->telefone) : null;
    $temTelefone = in_array(strlen(\App\Support\TelefoneBr::canonico($cliente->telefone)), [10, 11], true);

    $corResultado = [
        'pendente' => '#b45309',
        'respondeu' => '#1d4ed8',
        'sem_resposta' => '#6b7280',
        'agendado' => '#7c3aed',
        'convertido' => '#15803d',
        'descartado' => '#b91c1c',
    ];

    // Mesma condição do card antes da deduplicação (`git show 95b6554^:...cliente.blade.php`):
    // trial só conta enquanto `trial_used` estiver marcado E o prazo ainda não tiver vencido.
    $trialAtivo = $cliente->trial_used && $cliente->trial_expires_at && \Carbon\Carbon::parse($cliente->trial_expires_at)->isFuture();

    $ultimo = (string) ($cliente->ultimo_contato_resultado ?? '');
    $encerrado = in_array($ultimo, \App\Models\ContatoMarketing::RESULTADOS_ENCERRADOS, true);
    $retorno = $cliente->proximo_retorno_em && ! $encerrado ? \Carbon\Carbon::parse($cliente->proximo_retorno_em) : null;
    $atrasado = $retorno && $retorno->isPast();
    $primeiroModelo = $modelos[0] ?? null;
@endphp
<div class="{{ $origem === 'ficha' ? 'mkt-record-grid' : '' }} {{ $simples ? 'mkt-contact-card bg-white rounded-lg border border-gray-300 overflow-hidden' : 'space-y-4' }}">
    {{-- Identidade --}}
    <div class="mkt-record-contact {{ $simples ? 'mkt-contact-header p-5 border-b border-gray-200' : 'bg-white rounded border border-gray-300 p-4' }}">
        @if($origem === 'ficha')<h2 class="mkt-record-section-title">Informações de contato</h2>@endif
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0 {{ $simples ? 'mkt-contact-identity' : '' }}">
                @if($simples)<span class="mkt-avatar mkt-contact-avatar" aria-hidden="true">{{ collect(explode(' ', $nome))->filter()->take(2)->map(fn ($parte) => mb_substr($parte, 0, 1))->implode('') }}</span><div class="min-w-0">@endif
                {{-- Na FICHA o nome não aparece aqui: o `<h1>` da página já o diz, e repetir os
                     dois um embaixo do outro era o que sobrava da deduplicação. Nas outras duas
                     molduras (split e thread) não existe `<h1>` daquele lead, então o card carrega
                     o nome — e ele é o permalink da ficha, único caminho para ela depois que o
                     clique da fila virou `?lead=`. --}}
                @if($origem !== 'ficha')
                    <h2 class="text-base font-semibold text-gray-900">
                        <a href="{{ route('app.marketing.clientes.show', $cliente->id) }}" data-link
                           class="hover:text-blue-700 hover:underline">{{ $nome }}</a>
                        @if(! $simples)<span class="text-sm font-mono text-gray-500">#{{ $cliente->id }}</span>@endif
                    </h2>
                @endif
                <p class="text-sm text-gray-500 break-all">@if($origem === 'ficha')<span class="mkt-record-label">E-mail</span><a href="mailto:{{ $cliente->email }}">{{ $cliente->email }}</a>@else{{ $cliente->email }}@endif</p>
                @if($telefoneFmt)
                    <p class="text-sm text-gray-500">@if($origem === 'ficha')<span class="mkt-record-label">Telefone</span><a href="tel:{{ $cliente->telefone }}">{{ $telefoneFmt }}</a>@else{{ $telefoneFmt }}@endif</p>
                @endif
                @if($simples)</div>@endif
            </div>
            <span class="mkt-contact-status shrink-0 whitespace-nowrap rounded px-2 py-0.5 text-sm font-semibold text-white"
                  style="background-color:{{ $ultimo ? ($corResultado[$ultimo] ?? '#6b7280') : '#b45309' }}">
                {{ $ultimo ? (\App\Models\ContatoMarketing::RESULTADOS[$ultimo] ?? $ultimo) : 'nunca contatado' }}
            </span>
        </div>

        <div class="{{ $simples ? 'mkt-contact-facts' : '' }} mt-3 flex flex-wrap gap-2">
            @if($cliente->empresa)
                <span class="text-sm text-gray-600 break-words">{{ $cliente->empresa }}</span>
            @endif
            @if($cliente->marketing_opt_in)
                <span class="text-sm text-gray-600">Aceitou contato</span>
            @else
                <span class="whitespace-nowrap rounded px-2 py-0.5 text-sm font-semibold text-white" style="background-color:#b45309">Não aceitou marketing</span>
            @endif
            @if(! $cliente->email_verified_at)
                <span class="whitespace-nowrap rounded px-2 py-0.5 text-sm font-semibold text-white" style="background-color:#b45309">E-mail não confirmado</span>
            @endif
            @if($trialAtivo)
                <span class="whitespace-nowrap rounded px-2 py-0.5 text-sm font-semibold text-white" style="background-color:#7c3aed">Em teste até {{ HoraBr::de($cliente->trial_expires_at, 'd/m/Y') }}</span>
            @endif
        </div>

        @if($retorno)
            <p class="mt-2 text-sm font-semibold" style="color:{{ $simples ? ($atrasado ? 'var(--mkt-error, #b91c1c)' : 'var(--mkt-return, #7c3aed)') : ($atrasado ? '#b91c1c' : '#7c3aed') }}">
                {{ $atrasado ? 'Retorno atrasado' : 'Retorno combinado' }}: {{ HoraBr::de($retorno, 'd/m/Y H:i') }}
            </p>
        @endif
    </div>

    {{-- Ações. 🔴 O WhatsApp é o painel interno, nunca `wa.me`: o que sai por fora não volta com
         bolha, ack nem histórico. Ver docs/plataforma/whatsapp.md --}}
    @if($origem !== 'whatsapp')
        <div class="mkt-record-actions {{ $simples ? 'mkt-contact-actions p-5 border-b border-gray-200 space-y-3' : 'bg-white rounded border border-gray-300 p-4 space-y-2' }}">
            @if($origem === 'ficha')<h2 class="mkt-record-section-title">Conversar com {{ \Illuminate\Support\Str::before($nome, ' ') }}</h2><p class="mkt-record-help">Abra a conversa ou registre abaixo o que ficou combinado.</p>@endif
            @if($temTelefone && $ator?->podeAcessarWhatsapp())
                {{-- Enviar SEM sair da fila. O botão "Abrir WhatsApp" continua logo abaixo para
                     quem quer conversar de verdade; o que se elimina aqui é o pedágio de trocar
                     de aba, mandar a mesma boas-vindas e voltar, lead a lead.

                     🔴 Só aparece para quem ainda NÃO foi abordado: depois disso a operação certa
                     é a thread, não um novo primeiro contato — a mesma regra que o servidor aplica
                     em `IniciarConversaService::conversaJaExiste()`. --}}
                @if($primeiroModelo && ! $cliente->ultimo_contato_em)
                    {{-- 🔴 O rótulo diz o NOME. "Enviar boas-vindas" era também o rótulo do botão do
                         mutirão, no mesmo verde: em 2026-10-13 duas leads marcadas, clique neste,
                         e só a da ficha recebeu. Este envia para UMA pessoa, e precisa dizer qual. --}}
                    @php
                        $rotuloEnvio = $nome !== 'Sem nome'
                            ? 'Enviar só para '.\Illuminate\Support\Str::before($nome, ' ')
                            : 'Enviar só para esta pessoa';
                    @endphp
                    <div data-mkt-envio-rapido data-lead="{{ $cliente->id }}">
                        <label for="mkt-mensagem-{{ $cliente->id }}" class="block text-base font-semibold text-gray-900 mb-2">Mensagem de boas-vindas</label>
                        @if($simples)<p class="mkt-message-help">Revise a mensagem antes de iniciar a conversa.</p>@endif
                        <textarea id="mkt-mensagem-{{ $cliente->id }}" data-mkt-envio-texto rows="5" maxlength="4096"
                                  class="w-full text-sm py-2 px-3 border border-gray-300 rounded focus:border-gray-800 focus:ring-0 focus:outline-none">{{ $primeiroModelo['texto'] }}</textarea>
                        <button type="button" data-mkt-envio-botao data-rotulo="{{ $rotuloEnvio }}"
                                class="admin-action w-full mt-2 inline-flex items-center justify-center gap-1.5 px-3 py-2.5 rounded-md text-sm font-semibold text-white hover:opacity-90"
                                style="background-color:#15803d">{{ $rotuloEnvio }}</button>
                        <p data-mkt-envio-aviso class="hidden text-sm mt-1"></p>
                    </div>
                @endif
                @if($simples)<div class="flex flex-wrap gap-2">@endif
                <a href="/app/whatsapp?lead={{ $cliente->id }}{{ $primeiroModelo ? '&modelo='.$primeiroModelo['slug'] : '' }}" data-link
                   class="admin-action {{ $simples ? 'flex-1' : 'w-full' }} inline-flex items-center justify-center gap-1.5 px-3 py-2.5 rounded-md text-sm font-semibold hover:opacity-90 {{ ($primeiroModelo && ! $cliente->ultimo_contato_em) ? 'border border-gray-300 text-gray-700 bg-white hover:bg-gray-50' : 'text-white' }}"
                   @if(! ($primeiroModelo && ! $cliente->ultimo_contato_em)) style="background-color:#15803d" @endif>Abrir WhatsApp</a>
            @else
                @if($simples)<div class="flex flex-wrap gap-2">@endif
                <span class="w-full inline-flex items-center justify-center px-3 py-2.5 rounded-md text-sm font-semibold text-gray-500 border border-gray-200">{{ $temTelefone ? 'Acesso ao WhatsApp indisponível' : 'Sem telefone cadastrado' }}</span>
            @endif
            <a href="{{ $primeiroModelo['mailto'] ?? 'mailto:'.$cliente->email }}"
               class="admin-action {{ $simples ? 'flex-1' : 'w-full' }} inline-flex items-center justify-center gap-1.5 px-3 py-2.5 rounded-md border border-gray-300 text-sm font-semibold text-gray-700 bg-white hover:bg-gray-50">Escrever e-mail</a>
            @if($simples)</div>@endif
        </div>
    @endif

    {{-- Registro do desfecho --}}
    @if($simples)
        <details class="p-5 border-b border-gray-200" @if($errors->any()) open @endif>
            <summary class="cursor-pointer text-base font-semibold text-gray-900">Atualizar a situação</summary>
            <div class="mt-4">
    @else
        <div class="mkt-record-followup bg-white rounded border border-gray-300 p-4">
            <h3 class="text-base font-semibold text-gray-900 mb-3">Atualizar a situação</h3>
    @endif
        <x-marketing.registro-contato :cliente="$cliente" :origem="$origem" :conversa-id="$conversaId" :filtros="$filtros" />
    @if($simples)</div></details>@else</div>@endif

    {{-- O que a pessoa respondeu no cadastro --}}
    @if($perfilDeclarado !== [])
        @if($simples)
            <details class="p-5 border-b border-gray-200">
                <summary class="cursor-pointer text-base font-semibold text-gray-900">Dados do cadastro</summary>
        @else
            <div class="mkt-record-registration bg-white rounded border border-gray-300 p-4">
                <h3 class="text-base font-semibold text-gray-900 mb-3">O que respondeu no cadastro</h3>
        @endif
            <dl class="space-y-2 {{ $simples ? 'mt-4' : '' }}">
                @foreach($perfilDeclarado as $rotulo => $valor)
                    <div class="flex flex-wrap gap-x-2 text-sm">
                        <dt class="text-gray-500 shrink-0">{{ $rotulo }}:</dt>
                        <dd class="text-gray-800 font-semibold">{{ $valor }}</dd>
                    </div>
                @endforeach
            </dl>
        @if($simples)</details>@else</div>@endif
    @endif

    {{-- Histórico --}}
    @if($simples)
        <details class="p-5">
            <summary class="cursor-pointer text-base font-semibold text-gray-900">Histórico de contatos <span class="text-sm font-normal text-gray-500">({{ ($historico ?? collect())->count() }})</span></summary>
            <div class="mt-3">
    @else
        <div class="mkt-record-history bg-white rounded border border-gray-300 p-4">
            <h3 class="text-base font-semibold text-gray-900 mb-3">Histórico de contatos</h3>
    @endif
        @forelse($historico ?? collect() as $contato)
            <div class="py-2 border-b border-gray-100 last:border-0">
                <p class="text-sm">
                    <span class="font-semibold text-gray-800">{{ HoraBr::de($contato->contatado_em, 'd/m/Y H:i') }}</span>
                    <span class="text-gray-500">· {{ $contato->canalLabel() }} ·</span>
                    <span class="font-semibold" style="color:{{ ($simples || $origem === 'ficha') ? 'var(--mkt-result-'.$contato->resultado.', #6b7280)' : ($corResultado[$contato->resultado] ?? '#6b7280') }}">{{ $contato->resultadoLabel() }}</span>
                </p>
                @if($contato->anotacao)
                    <p class="text-sm text-gray-600 mt-0.5 whitespace-pre-line">{{ $contato->anotacao }}</p>
                @endif
                <div class="flex items-center justify-between gap-2 mt-0.5">
                    @if($contato->autor)
                        <p class="text-sm text-gray-500">{{ \App\Support\TextoOficial::nomePessoa($contato->autor->name.' '.$contato->autor->sobrenome) }}</p>
                    @else
                        <span></span>
                    @endif
                    {{-- Mesmo gate do `destroy()`: só o autor apaga o próprio registro, admin apaga
                         qualquer um. Sem este controle a rota fica sem produtor nenhum, e o
                         auto-registro de `WhatsappController::iniciarComLead()` (sem humano no
                         meio) não teria como ser desfeito num clique errado. --}}
                    @if($ator?->is_admin || (int) $contato->autor_id === (int) $ator?->id)
                        <form method="POST" action="{{ route('app.marketing.clientes.contatos.destroy', [$cliente->id, $contato->id]) }}"
                              onsubmit="return confirm('Remover este registro de contato?');">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="origem" value="{{ $origem }}">
                            @if($conversaId)
                                <input type="hidden" name="conversa_id" value="{{ $conversaId }}">
                            @endif
                            @foreach($filtros as $campo => $valor)
                                <input type="hidden" name="{{ $campo }}" value="{{ $valor }}">
                            @endforeach
                            <button type="submit" class="text-sm font-semibold" style="color:{{ ($simples || $origem === 'ficha') ? 'var(--mkt-error, #b91c1c)' : '#b91c1c' }}">Remover</button>
                        </form>
                    @endif
                </div>
            </div>
        @empty
            <p class="text-sm text-gray-500">Ninguém falou com esta pessoa ainda.</p>
        @endforelse
    @if($simples)</div></details>@else</div>@endif
</div>
