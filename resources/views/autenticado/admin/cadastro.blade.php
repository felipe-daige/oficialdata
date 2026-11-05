{{-- Admin — funil do cadastro (/cadastro) e o vocabulário que a tela oferece.
     Ver docs/comercial/landing/cadastro-em-etapas.md --}}
@php
    $totalEtapa1 = $porEtapa[1] ?? 0;
    $formatar = fn (int $n) => number_format($n, 0, ',', '.');
    // Retenção sempre contra a etapa 1: comparar com a etapa anterior esconde uma queda em
    // cascata (90% de 90% de 90% parece saudável e é 73% de perda no fim).
    $proporcao = fn (int $n) => $totalEtapa1 > 0 ? round($n / $totalEtapa1 * 100) : 0;
@endphp

<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">

        <div class="mb-4 sm:mb-6" data-admin-intro>
            <h1 class="sr-only" data-admin-title>Admin — Cadastro</h1>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'cadastro'])

        @if(session('success'))
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color: var(--ui-tint-green-text)">
                {{ session('success') }}
            </div>
        @endif

        @if($errors->any())
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color: var(--ui-tint-red-text)">
                <ul class="list-disc pl-4 space-y-0.5">
                    @foreach($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach
                </ul>
            </div>
        @endif

        {{-- ───────────────────────────── Funil ───────────────────────────── --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden mb-6">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200 flex flex-wrap items-center justify-between gap-2">
                <span class="text-base font-semibold text-gray-900">
                    Funil — últimos {{ $dias }} dias (desde {{ $desde->format('d/m/Y') }})
                </span>
                <div class="flex items-center gap-1.5">
                    @foreach([7, 14, 30, 90] as $opcaoDias)
                        <a data-admin-button="primary" href="/app/admin/cadastro?dias={{ $opcaoDias }}" data-link
                           class="rounded px-2 py-1 text-sm font-semibold {{ $dias === $opcaoDias ? 'text-white' : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}" @if($dias === $opcaoDias)  @endif>{{ $opcaoDias }}d</a>
                    @endforeach
                </div>
            </div>

            <div class="p-4">
                @if($totalEtapa1 === 0)
                    <p class="text-sm text-gray-500">
                        Nenhuma visita registrada no período. A contagem começa na primeira vez que alguém abre
                        <code>/cadastro</code> depois do deploy — não há dado retroativo.
                    </p>
                @else
                    <div class="space-y-2.5">
                        @foreach($etapas as $numero => $rotulo)
                            @php $total = $porEtapa[$numero] ?? 0; @endphp
                            <div class="flex items-center gap-3">
                                <span class="w-28 shrink-0 text-sm text-gray-600">{{ $numero }}. {{ $rotulo }}</span>
                                <div class="grow h-5 rounded bg-gray-100 overflow-hidden">
                                    <div class="h-full rounded" style="width: {{ max($proporcao($total), 1) }}%; background-color: #0b1f3a"></div>
                                </div>
                                <span class="w-28 shrink-0 text-right text-sm tabular-nums text-gray-700">
                                    {{ $formatar($total) }} <span class="text-gray-500">({{ $proporcao($total) }}%)</span>
                                </span>
                            </div>
                        @endforeach

                        {{-- Conta criada não vem do contador de etapas: quem termina vira `users`. --}}
                        <div class="flex items-center gap-3 pt-2 border-t border-gray-200">
                            <span class="w-28 shrink-0 text-sm font-semibold text-gray-700">Conta criada</span>
                            <div class="grow h-5 rounded bg-gray-100 overflow-hidden">
                                <div class="h-full rounded" style="width: {{ max($proporcao($contasCriadas), 1) }}%; background-color: #047857"></div>
                            </div>
                            <span class="w-28 shrink-0 text-right text-sm tabular-nums font-semibold text-gray-900">
                                {{ $formatar($contasCriadas) }} <span class="text-gray-500">({{ $proporcao($contasCriadas) }}%)</span>
                            </span>
                        </div>
                    </div>

                    @if($porPersona)
                        <div class="mt-5 overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="bg-gray-50 text-sm text-gray-500">
                                    <tr>
                                        <th class="text-left px-3 py-2">Perfil</th>
                                        @foreach($etapas as $numero => $rotulo)
                                            <th class="text-right px-3 py-2">{{ $numero }}. {{ $rotulo }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200">
                                    @foreach($porPersona as $persona => $linha)
                                        <tr>
                                            <td class="px-3 py-2 text-gray-700">{{ $persona === 'nao_informado' ? 'Não informado' : $persona }}</td>
                                            @foreach($etapas as $numero => $rotulo)
                                                <td class="px-3 py-2 text-right tabular-nums text-gray-700">{{ $formatar($linha[$numero] ?? 0) }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            <p class="mt-2 text-sm text-gray-500">
                                O perfil é o que estava marcado quando a etapa foi alcançada — quem troca de perfil no meio conta nas duas linhas.
                            </p>
                        </div>
                    @endif
                @endif
            </div>
        </div>

        @if($personasSemObjetivo)
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color: var(--ui-tint-amber-text)">
                <strong>Perfis fora do ar:</strong> {{ implode(', ', $personasSemObjetivo) }}.
                Perfil sem nenhum objetivo ativo não aparece no cadastro — quem o escolhesse chegaria à
                última etapa sem nada para marcar e não conseguiria criar conta. Cadastre ao menos um
                objetivo para cada um.
            </div>
        @endif

        @if($faturamentoOrfaos)
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color: var(--ui-tint-amber-text)">
                <strong>Faturamento sem dono:</strong> {{ implode(', ', $faturamentoOrfaos) }}.
                Esses perfis estão em <code>config('cadastro.faturamento_personas')</code> (regra fiscal, fica no código)
                mas não existem mais na lista de perfis — ninguém está respondendo faturamento por eles.
                Renomeie o perfil de volta ou peça o ajuste da regra.
            </div>
        @endif

        {{-- ─────────────────────── Opções do formulário ─────────────────────── --}}
        <div class="bg-white rounded border border-gray-300 overflow-hidden">
            <div class="bg-gray-50 px-4 py-2 border-b border-gray-200">
                <span class="text-lg font-semibold text-gray-900">Opções do formulário</span>
            </div>

            @if($usandoPadrao)
                <div class="p-4 space-y-3">
                    <p class="text-sm text-gray-700">
                        A tela pública está usando o <strong>padrão do código</strong> (<code>config/cadastro.php</code>).
                        Importe para editar aqui: a partir daí, o que estiver nesta tela é o que a tela pública mostra.
                    </p>
                    <ul class="list-disc pl-5 text-sm text-gray-500 space-y-0.5">
                        <li>A precedência é por <strong>tipo</strong>: cadastrar uma persona faz a lista inteira de personas passar a sair daqui.</li>
                        <li>Slug é o que persiste em <code>users.persona</code> e <code>users.objetivo_inicial</code> — trocar o slug de uma opção viva reescreve o vocabulário do histórico.</li>
                    </ul>
                    <form method="POST" action="{{ route('app.admin.cadastro.importar') }}">
                        @csrf
                        <button data-admin-button="primary" class="text-sm hover:opacity-90" >Importar padrão para edição</button>
                    </form>
                </div>
            @else
                @foreach($tipos as $tipo)
                    <div class="border-b border-gray-200 last:border-b-0">
                        <div class="px-4 py-2 bg-gray-50/60">
                            <span class="text-sm font-semibold text-gray-700">{{ \App\Models\CadastroOpcao::rotuloTipo($tipo) }}</span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm">
                                <thead class="text-sm text-gray-500">
                                    <tr>
                                        <th class="text-left px-3 py-1.5">Slug</th>
                                        @if($tipo === \App\Models\CadastroOpcao::TIPO_OBJETIVO)<th class="text-left px-3 py-1.5">Perfil</th>@endif
                                        <th class="text-left px-3 py-1.5">Rótulo</th>
                                        @if($tipo === \App\Models\CadastroOpcao::TIPO_OBJETIVO)<th class="text-left px-3 py-1.5">Destino</th><th class="text-left px-3 py-1.5">Cartão</th>@endif
                                        <th class="text-right px-3 py-1.5">Ordem</th>
                                        <th class="text-right px-3 py-1.5">Ações</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @forelse($opcoes[$tipo] ?? [] as $opcao)
                                        <tr class="{{ $opcao->ativo ? '' : 'opacity-50' }}">
                                            <td class="px-3 py-2 font-mono text-sm text-gray-700">{{ $opcao->slug }}</td>
                                            @if($tipo === \App\Models\CadastroOpcao::TIPO_OBJETIVO)<td class="px-3 py-2 text-gray-600">{{ $opcao->persona }}</td>@endif
                                            <td class="px-3 py-2 text-gray-900">
                                                {{ $opcao->label }}
                                                @unless($opcao->ativo)<span class="ml-1 text-sm text-gray-500">inativa</span>@endunless
                                                @if($opcao->ajuda)<span class="block text-sm text-gray-500">{{ $opcao->ajuda }}</span>@endif
                                            </td>
                                            @if($tipo === \App\Models\CadastroOpcao::TIPO_OBJETIVO)<td class="px-3 py-2 font-mono text-sm text-gray-600">{{ $opcao->destino }}</td><td class="px-3 py-2 text-sm text-gray-600">{{ data_get(config('cadastro.intencoes'), $opcao->intencao.'.label', $opcao->intencao ? $opcao->intencao : '— fora dos cartões') }}</td>@endif
                                            <td class="px-3 py-2 text-right tabular-nums text-gray-600">{{ $opcao->ordem }}</td>
                                            <td class="px-3 py-2 text-right">
                                                <details class="inline-block text-left">
                                                    <summary class="cursor-pointer text-sm font-semibold text-gray-700 hover:underline">Editar</summary>
                                                    <form method="POST" action="{{ route('app.admin.cadastro.update', $opcao) }}" class="mt-2 space-y-2 rounded border border-gray-200 p-3 w-72">
                                                        @csrf @method('PUT')
                                                        <input type="hidden" name="tipo" value="{{ $opcao->tipo }}">
                                                        <input type="hidden" name="persona" value="{{ $opcao->persona }}">
                                                        <input type="hidden" name="slug" value="{{ $opcao->slug }}">
                                                        <label class="block text-sm text-gray-500">Rótulo</label>
                                                        <input name="label" value="{{ $opcao->label }}" class="w-full rounded border border-gray-300 px-2 py-1.5 text-sm">
                                                        <label class="block text-sm text-gray-500">Ajuda</label>
                                                        <input name="ajuda" value="{{ $opcao->ajuda }}" class="w-full rounded border border-gray-300 px-2 py-1.5 text-sm">
                                                        @if($tipo === \App\Models\CadastroOpcao::TIPO_OBJETIVO)
                                                            <label class="block text-sm text-gray-500">Destino (/app/…)</label>
                                                            <input name="destino" value="{{ $opcao->destino }}" class="w-full rounded border border-gray-300 px-2 py-1.5 text-sm font-mono">
                                                            <label class="block text-sm text-gray-500">Cartão da etapa 2</label>
                                                            <select name="intencao" class="w-full rounded border border-gray-300 px-2 py-1.5 text-sm">
                                                                <option value="">— fora dos cartões (saída de escape)</option>
                                                                @foreach(config('cadastro.intencoes', []) as $slugIntencao => $cartao)
                                                                    <option value="{{ $slugIntencao }}" @selected($opcao->intencao === $slugIntencao)>{{ $cartao['label'] }}</option>
                                                                @endforeach
                                                            </select>
                                                        @endif
                                                        <label class="block text-sm text-gray-500">Ordem</label>
                                                        <input name="ordem" type="number" min="0" max="999" value="{{ $opcao->ordem }}" class="w-full rounded border border-gray-300 px-2 py-1.5 text-sm">
                                                        {{-- hidden ANTES do checkbox: caixa desmarcada não é enviada, e sem
                                                             isto o formulário nunca conseguia desativar (e reativava sozinho
                                                             uma opção já desativada em qualquer edição de rótulo). --}}
                                                        <input type="hidden" name="ativo" value="0">
                                                        <label class="flex items-center gap-2 text-sm text-gray-600">
                                                            <input type="checkbox" name="ativo" value="1" @checked($opcao->ativo)> Ativa na tela pública
                                                        </label>
                                                        <button data-admin-button="primary" class="w-full text-sm hover:opacity-90" >Salvar</button>
                                                    </form>
                                                </details>
                                                @if($opcao->ativo)
                                                    <form method="POST" action="{{ route('app.admin.cadastro.destroy', $opcao) }}" class="inline"
                                                          onsubmit="return confirm('Desativar esta opção? Ela some da tela pública; quem já respondeu continua com o rótulo.');">
                                                        @csrf @method('DELETE')
                                                        <button data-admin-button="danger" class="ml-2 text-sm hover:underline">Desativar</button>
                                                    </form>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="6" class="px-3 py-3 text-gray-500">Nenhuma opção deste tipo — a tela pública fica sem esta lista.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach

                {{-- Nova opção --}}
                <div class="p-4 border-t border-gray-200 bg-gray-50/60">
                    <details>
                        <summary class="cursor-pointer text-sm font-semibold text-gray-800">Nova opção</summary>
                        <form method="POST" action="{{ route('app.admin.cadastro.store') }}" class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                            @csrf
                            <div>
                                <label class="block text-sm text-gray-500">Tipo</label>
                                <select name="tipo" class="w-full rounded border border-gray-300 px-2 py-1.5 text-sm">
                                    @foreach($tipos as $tipo)
                                        <option value="{{ $tipo }}">{{ \App\Models\CadastroOpcao::rotuloTipo($tipo) }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm text-gray-500">Perfil (só objetivo)</label>
                                <select name="persona" class="w-full rounded border border-gray-300 px-2 py-1.5 text-sm">
                                    <option value="">—</option>
                                    @foreach($personasDoServico as $p)
                                        <option value="{{ $p['slug'] }}">{{ $p['slug'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm text-gray-500">Slug</label>
                                <input name="slug" class="w-full rounded border border-gray-300 px-2 py-1.5 text-sm font-mono" placeholder="minusculas-com-hifen">
                            </div>
                            <div>
                                <label class="block text-sm text-gray-500">Rótulo</label>
                                <input name="label" class="w-full rounded border border-gray-300 px-2 py-1.5 text-sm">
                            </div>
                            <div>
                                <label class="block text-sm text-gray-500">Ajuda</label>
                                <input name="ajuda" class="w-full rounded border border-gray-300 px-2 py-1.5 text-sm">
                            </div>
                            <div>
                                <label class="block text-sm text-gray-500">Destino (só objetivo)</label>
                                <input name="destino" class="w-full rounded border border-gray-300 px-2 py-1.5 text-sm font-mono" placeholder="/app/consultas?kit=contencioso">
                            </div>
                            <div>
                                <label class="block text-sm text-gray-500">Cartão da etapa 2 (só objetivo)</label>
                                <select name="intencao" class="w-full rounded border border-gray-300 px-2 py-1.5 text-sm">
                                    <option value="">— fora dos cartões (saída de escape)</option>
                                    @foreach(config('cadastro.intencoes', []) as $slugIntencao => $cartao)
                                        <option value="{{ $slugIntencao }}">{{ $cartao['label'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm text-gray-500">Ordem</label>
                                <input name="ordem" type="number" min="0" max="999" value="0" class="w-full rounded border border-gray-300 px-2 py-1.5 text-sm">
                            </div>
                            <div class="sm:col-span-2 lg:col-span-3">
                                <button data-admin-button="primary" class="text-sm hover:opacity-90" >Criar opção</button>
                            </div>
                        </form>
                    </details>
                </div>
            @endif
        </div>
    </div>
</div>
