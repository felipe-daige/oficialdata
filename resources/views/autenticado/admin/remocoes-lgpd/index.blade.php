<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">
        <div class="mb-4 sm:mb-6" data-admin-intro>
            <h1 class="sr-only" data-admin-title>Admin: Remoções LGPD</h1>
<x-admin.ajuda>
Pedidos de quem aparece como sócio pessoa física na página pública de um CNPJ. Desde 11/12/2026 o
                formulário <strong>oculta na hora</strong>: o nome sai da página e dos exports daquele CNPJ e das
                filiais. Só as páginas públicas mudam; a área logada e a API seguem com o dado. Pedido que chega por
                e-mail entra pelo bloco <strong>Ocultar em vários CNPJs</strong>.
</x-admin.ajuda>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'remocoes-lgpd'])

        @foreach(['sucesso' => '#047857', 'erro' => '#b91c1c'] as $chave => $cor)
            @if(session($chave))
                <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700"
                     style="border-left-color:{{ $cor }}">{{ session($chave) }}</div>
            @endif
        @endforeach

        <div class="bg-white border border-gray-300 rounded overflow-hidden mb-6">
            <div class="px-4 py-2.5 border-b border-gray-200 bg-gray-50">
                <h2 class="text-sm font-bold text-gray-700">Ocultar em vários CNPJs (pedido por e-mail)</h2>
            </div>
            <form method="POST" action="{{ route('app.admin.remocoes-lgpd.lote') }}" class="p-4 grid gap-3 sm:grid-cols-2">
                @csrf
                <label class="text-sm text-gray-700">Nome do sócio, como na Receita
                    <input type="text" name="nome_socio" required maxlength="200" value="{{ old('nome_socio') }}"
                           class="mt-1 w-full border border-gray-300 rounded px-3 py-2 text-sm">
                </label>
                <label class="text-sm text-gray-700">Quem pediu
                    <input type="text" name="solicitante_nome" required maxlength="200" value="{{ old('solicitante_nome') }}"
                           class="mt-1 w-full border border-gray-300 rounded px-3 py-2 text-sm">
                </label>
                <label class="text-sm text-gray-700">E-mail de quem pediu
                    <input type="email" name="solicitante_email" required maxlength="200" value="{{ old('solicitante_email') }}"
                           class="mt-1 w-full border border-gray-300 rounded px-3 py-2 text-sm">
                </label>
                <label class="text-sm text-gray-700">Relação
                    <select name="relacao" class="mt-1 w-full border border-gray-300 rounded px-3 py-2 text-sm">
                        <option value="titular">O próprio titular</option>
                        <option value="representante" @selected(old('relacao') === 'representante')>Representante</option>
                    </select>
                </label>
                <label class="text-sm text-gray-700 sm:col-span-2">CNPJs (cole a lista; o texto em volta é ignorado; a matriz basta)
                    <textarea name="cnpjs" required rows="5" class="mt-1 w-full border border-gray-300 rounded px-3 py-2 text-sm">{{ old('cnpjs') }}</textarea>
                </label>
                <label class="text-sm text-gray-700 sm:col-span-2">Nota (opcional)
                    <input type="text" name="resposta" maxlength="2000" value="{{ old('resposta') }}"
                           class="mt-1 w-full border border-gray-300 rounded px-3 py-2 text-sm">
                </label>
                <div class="sm:col-span-2">
                    <button data-admin-button="primary" type="submit" class="text-sm">Ocultar nesses CNPJs</button>
                </div>
            </form>
        </div>

        <div class="bg-white border border-gray-300 rounded overflow-hidden mb-6">
            <div class="px-4 py-2.5 border-b border-gray-200 bg-gray-50">
                <h2 class="text-sm font-bold text-gray-700">Pendentes de antes de 11/12/2026 ({{ $pendentes->count() }})</h2>
            </div>

            @if($pendentes->isEmpty())
                <p class="px-4 py-5 text-sm text-gray-500">Nenhum pedido esperando decisão.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-gray-50 text-sm text-gray-500">
                            <tr>
                                <th class="px-4 py-2 text-left font-semibold">Sócio e CNPJ</th>
                                <th class="px-4 py-2 text-left font-semibold">Quem pediu</th>
                                <th class="px-4 py-2 text-left font-semibold">Recebido</th>
                                <th class="px-4 py-2 text-right font-semibold">Decisão</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach($pendentes as $p)
                                @php $prazo = $p->created_at->copy()->addDays(15); @endphp
                                <tr class="align-top">
                                    <td class="px-4 py-3">
                                        <p class="font-semibold text-gray-900">{{ $p->nome_socio }}</p>
                                        <a href="/consulta/{{ $p->cnpj }}" target="_blank" rel="noopener"
                                           class="text-sm text-gray-500 hover:underline">{{ \App\Support\Cnpj::formatar($p->cnpj) }}</a>
                                    </td>
                                    <td class="px-4 py-3">
                                        <p class="text-gray-900">{{ $p->solicitante_nome }}</p>
                                        <p class="text-sm text-gray-500">{{ $p->solicitante_email }} · {{ $p->relacao === 'titular' ? 'o próprio titular' : 'representante' }}</p>
                                        @if($p->mensagem)
                                            <p class="text-sm text-gray-700 mt-1 whitespace-pre-line">{{ $p->mensagem }}</p>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 whitespace-nowrap">
                                        <p class="text-gray-700">{{ \App\Support\HoraBr::de($p->created_at) }}</p>
                                        <p class="text-sm {{ $prazo->isPast() ? 'font-semibold' : 'text-gray-500' }}"
                                           @if($prazo->isPast()) style="color:#b91c1c" @endif>
                                            responder até {{ $prazo->format('d/m/Y') }}
                                        </p>
                                    </td>
                                    <td class="px-4 py-3">
                                        <form method="POST" class="flex flex-col gap-2 items-end">
                                            @csrf
                                            <input type="text" name="resposta" maxlength="2000" placeholder="Nota da decisão (opcional)"
                                                   class="w-56 border border-gray-300 rounded px-2 py-1 text-sm">
                                            <div class="flex gap-2">
                                                <button data-admin-button="primary" formaction="/app/admin/remocoes-lgpd/{{ $p->id }}/aceitar"
                                                        class="text-sm" >Ocultar</button>
                                                <button data-admin-button="danger" formaction="/app/admin/remocoes-lgpd/{{ $p->id }}/recusar"
                                                        class="text-sm" >Recusar</button>
                                            </div>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        @if($decididos->isNotEmpty())
            <div class="bg-white border border-gray-300 rounded overflow-hidden">
                <div class="px-4 py-2.5 border-b border-gray-200 bg-gray-50">
                    <h2 class="text-sm font-bold text-gray-700">Decididos ({{ $decididos->count() }} mais recentes)</h2>
                </div>
                <table class="w-full text-sm">
                    <tbody class="divide-y divide-gray-100">
                        @foreach($decididos as $d)
                            <tr>
                                <td class="px-4 py-2">{{ $d->nome_socio }} · {{ \App\Support\Cnpj::formatar($d->cnpj) }}
                                    <span class="block text-gray-500">{{ $d->solicitante_email }}</span></td>
                                <td class="px-4 py-2">
                                    <span class="px-2 py-0.5 rounded text-sm font-semibold text-white"
                                          style="background-color: {{ $d->status === 'aceita' ? '#047857' : '#6b7280' }}">
                                        {{ $d->status === 'aceita' ? 'Oculto' : 'Visível' }}
                                    </span>
                                </td>
                                <td class="px-4 py-2 text-gray-500">{{ $d->decisor?->name ?? 'Automático' }} · {{ $d->decidido_em ? \App\Support\HoraBr::de($d->decidido_em) : '' }}</td>
                                <td class="px-4 py-2 text-gray-500">{{ $d->resposta }}</td>
                                <td class="px-4 py-2 text-right">
                                    <form method="POST" action="/app/admin/remocoes-lgpd/{{ $d->id }}/{{ $d->status === 'aceita' ? 'recusar' : 'aceitar' }}">
                                        @csrf
                                        <button data-admin-button="{{ $d->status === 'aceita' ? 'secondary' : 'primary' }}" type="submit" class="text-sm">
                                            {{ $d->status === 'aceita' ? 'Desfazer' : 'Ocultar' }}
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
