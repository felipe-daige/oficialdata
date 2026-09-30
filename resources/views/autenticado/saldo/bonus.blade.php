{{-- Bônus de qualificação (docs/produtos/bonus-qualificacao.md). Formulário para o dono elegível;
     depois do envio a página vira acompanhamento do atendimento. --}}
<div class="min-h-screen bg-gray-100">
    <div class="w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8 space-y-6">

        <x-abas-pagina familia="financeiro" atual="bonus"
            descricao="Responda algumas perguntas e ganhe saldo para testar a plataforma nos seus casos reais." />

        @if(session('success'))
            <div class="bg-white rounded border border-gray-300 border-l-4 p-3 text-sm text-gray-700" style="border-left-color:var(--ui-tint-green-text)">{{ session('success') }}</div>
        @endif

        @if($qualificacao)
            @php
                $estado = match ($qualificacao->status) {
                    'respondido' => ['Em análise', '#1d4ed8', 'Recebemos suas respostas. A gente vai te chamar em breve.'],
                    'reuniao' => ['Conversa marcada', '#6d28d9', 'Vamos marcar uma conversa no horário que você indicou.'],
                    'whatsapp' => ['Atendimento pelo WhatsApp', '#047857', 'Vamos te chamar pelo WhatsApp.'],
                    'concluido' => ['Concluído', '#047857', 'Obrigado pela conversa.'],
                    default => ['Analisado', '#374151', 'Seu pedido foi analisado. Você segue com o saldo do formulário.'],
                };
            @endphp
            <div class="bg-white border border-gray-300 rounded p-4 sm:p-6 max-w-3xl">
                <span class="px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: {{ $estado[1] }}">{{ $estado[0] }}</span>
                <p class="mt-3 text-gray-800">{{ $estado[2] }}</p>
                <dl class="mt-4 grid grid-cols-2 gap-2 text-sm max-w-sm">
                    <dt class="text-gray-500">Formulário</dt>
                    <dd class="text-gray-900">@brl($qualificacao->valor_formulario)</dd>
                    @if($qualificacao->valor_atendimento !== null)
                        <dt class="text-gray-500">Atendimento</dt>
                        <dd class="text-gray-900">@brl($qualificacao->valor_atendimento)</dd>
                    @endif
                    @if($validoAte)
                        <dt class="text-gray-500">Válido até</dt>
                        <dd class="text-gray-900">{{ \App\Support\HoraBr::de($validoAte, 'd/m/Y') }}</dd>
                    @endif
                </dl>
                <a href="/app/dashboard" data-link class="btn-cta inline-block mt-5">Usar meu saldo</a>
            </div>
        @elseif(! $elegivel)
            <div class="bg-white border border-gray-300 rounded p-4 sm:p-6 text-gray-800 max-w-3xl">
                Esta conta já recebeu o saldo de boas-vindas. Para continuar consultando,
                <a href="/app/saldo" data-link class="underline">adicione saldo</a> ou
                <a href="/app/planos" data-link class="underline">veja os planos</a>.
            </div>
        @elseif(! $emailConfirmado)
            <div class="bg-white border border-gray-300 rounded p-4 sm:p-6 text-gray-800 max-w-3xl">
                Confirme seu e-mail para liberar o formulário. Você pode reenviar a confirmação em
                <a href="/app/perfil" data-link class="underline">Minha conta</a>.
            </div>
        @else
            <div class="bg-white border border-gray-300 rounded p-4 sm:p-6 max-w-3xl">
                <p class="text-gray-900 font-semibold">Ganhe até @brl($maximo) de saldo para testar</p>
                <p class="text-sm text-gray-600 mt-1">@brl($valorFormulario) na hora ao responder. O restante depois de uma conversa rápida com a gente.</p>

                <form data-bonus-formulario method="POST" action="/app/ganhe-saldo" class="mt-5 space-y-5">
                    @csrf
                    @foreach([
                        ['ferramenta_atual', 'O que você usa hoje para essas consultas?', 'radio'],
                        ['gasto_mensal', 'Quanto gasta por mês com isso?', 'radio'],
                        ['tamanho_operacao', 'Quantos clientes, CNPJs ou processos você acompanha?', 'radio'],
                        ['usuarios', 'Quantas pessoas usariam a plataforma?', 'radio'],
                        ['consultas_prioritarias', 'Quais consultas você mais precisa?', 'checkbox'],
                        ['decisor', 'Quem decide a contratação?', 'radio'],
                        ['prazo_decisao', 'Quando pretende decidir?', 'radio'],
                        ['como_conheceu', 'Como conheceu a OficialData?', 'radio'],
                    ] as [$campo, $pergunta, $tipo])
                        <fieldset>
                            <legend class="text-sm font-semibold text-gray-900 mb-2">{{ $pergunta }}</legend>
                            <div class="flex flex-wrap gap-2">
                                @foreach($opcoes[$campo] as $valor => $rotulo)
                                    <label class="inline-flex items-center gap-2 border border-gray-300 rounded px-3 py-1.5 text-sm cursor-pointer">
                                        <input type="{{ $tipo }}" name="{{ $campo }}{{ $tipo === 'checkbox' ? '[]' : '' }}" value="{{ $valor }}"
                                            @checked(in_array((string) $valor, array_map('strval', (array) old($campo, [])), true))>
                                        {{ $rotulo }}
                                    </label>
                                @endforeach
                            </div>
                            @error($campo)
                                <p class="text-sm mt-1" style="color:var(--ui-tint-red-text)">{{ $message }}</p>
                            @enderror
                        </fieldset>
                    @endforeach

                    <label class="block">
                        <span class="text-sm font-semibold text-gray-900">Site ou Instagram (opcional)</span>
                        <input type="text" name="site_ou_instagram" maxlength="200" value="{{ old('site_ou_instagram') }}" class="mt-1 w-full border border-gray-300 rounded px-3 py-2 text-sm">
                    </label>

                    <label class="block">
                        <span class="text-sm font-semibold text-gray-900">O que você quer resolver agora?</span>
                        <textarea name="resolver_agora" maxlength="1000" rows="3" class="mt-1 w-full border border-gray-300 rounded px-3 py-2 text-sm">{{ old('resolver_agora') }}</textarea>
                        @error('resolver_agora')
                            <p class="text-sm mt-1" style="color:var(--ui-tint-red-text)">{{ $message }}</p>
                        @enderror
                    </label>

                    <fieldset>
                        <legend class="text-sm font-semibold text-gray-900 mb-2">Quando você pode conversar com a gente?</legend>
                        <div class="overflow-x-auto">
                            <table class="text-sm">
                                <tr>
                                    <td></td>
                                    @foreach($opcoes['dias'] as $d => $rd)
                                        <th class="px-2 font-normal text-gray-600">{{ $rd }}</th>
                                    @endforeach
                                </tr>
                                @foreach($opcoes['turnos'] as $t => $rt)
                                    <tr>
                                        <td class="pr-2 text-gray-600">{{ $rt }}</td>
                                        @foreach($opcoes['dias'] as $d => $rd)
                                            <td class="px-2 py-1 text-center">
                                                <input type="checkbox" name="disponibilidade[]" value="{{ $d }}_{{ $t }}" aria-label="{{ $rd }} {{ $rt }}"
                                                    @checked(in_array($d.'_'.$t, (array) old('disponibilidade', []), true))>
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </table>
                        </div>
                        @error('disponibilidade')
                            <p class="text-sm mt-1" style="color:var(--ui-tint-red-text)">{{ $message }}</p>
                        @enderror
                    </fieldset>

                    @error('bonus')
                        <p class="text-sm" style="color:var(--ui-tint-red-text)">{{ $message }}</p>
                    @enderror
                    <button type="submit" class="btn-cta">Enviar e liberar @brl($valorFormulario)</button>
                </form>
            </div>
        @endif
    </div>
</div>
