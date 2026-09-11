@php
    use App\Models\SubscriptionPlan;
    use App\Support\Consultas\AcordoComercial;

    // Estado do acordo em UMA palavra, com a cor que ela merece. `vigente()` já decide por
    // status + janela [início, fim) — a tela não recalcula prazo, só o traduz.
    $estadoDe = function ($s) {
        if ($s->status !== 'ativa') {
            return ['Encerrado', '#6b7280'];
        }
        if ($s->iniciada_em && $s->iniciada_em->isFuture()) {
            return ['Agendado', '#b45309'];
        }

        return $s->vigente() ? ['Vigente', '#047857'] : ['Vencido', '#6b7280'];
    };

    $modos = ['normal' => 'Tabela normal', 'custo' => 'Preço de custo', 'cortesia' => 'Cortesia'];
@endphp
<div class="min-h-screen bg-gray-100">
    <div class="admin-page w-full px-4 sm:px-6 lg:px-8 py-4 sm:py-8">

        <div class="mb-4 sm:mb-6">
            <h1 class="text-xl sm:text-2xl font-bold text-gray-900">Admin — Acordos personalizados</h1>
            <p class="text-sm text-gray-500 mt-0.5">Toda conta com condição negociada: nome do acordo, cobrança, benefícios e prazo. Os membros da conta herdam o que estiver aqui.</p>
        </div>

        @include('autenticado.admin.partials.nav', ['tab' => 'acordos'])

        @if(session('status'))
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color: var(--ui-tint-green-text)">
                {{ session('status') }}
            </div>
        @endif

        @error('plano')
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color: #b91c1c">{{ $message }}</div>
        @enderror

        @if($planoPersonalizado === null)
            <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-700" style="border-left-color: #b91c1c">
                O plano <strong>Personalizado</strong> não existe no catálogo — sem ele nenhuma concessão pode ser gravada.
                Rode <code>php artisan db:seed --class=Database\\Seeders\\PlanoPersonalizadoSeeder</code>.
            </div>
        @endif

        <div class="bg-white rounded border border-gray-300 border-l-4 mb-4 p-3 text-sm text-gray-600" style="border-left-color: var(--ui-tint-amber-text)">
            <strong>Cortesia não cobre emolumento de cartório.</strong> Ela zera a tabela inteira — consultas, monitoramento, dossiê e clearance —, mas a fonte de repasse (matrícula, inteiro teor, pesquisa prévia de bens, certidão de óbito) sai ao <strong>custo com margem zero</strong>: o valor é do cartório, não nosso. Para zerar também isso, use a exceção por fonte na edição.
        </div>

        <div class="bg-white rounded border border-gray-300 overflow-hidden mb-4">
            <div>
                <table class="w-full text-sm tabela-cards">
                    <thead class="bg-gray-50 text-sm text-gray-500">
                        <tr>
                            <th class="text-left px-3 py-2">Acordo</th>
                            <th class="text-left px-3 py-2">Conta responsável</th>
                            <th class="text-center px-3 py-2">Assentos</th>
                            <th class="text-left px-3 py-2">Cobrança</th>
                            <th class="text-left px-3 py-2">Vigência</th>
                            <th class="text-right px-3 py-2">Mensalidade</th>
                            <th class="text-center px-3 py-2">Estado</th>
                            <th class="px-3 py-2"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($acordos as $s)
                            @php
                                $acordo = $s->acordo_personalizado ?? [];
                                [$estado, $corEstado] = $estadoDe($s);
                                $excecoes = count($acordo['fontes'] ?? []);
                                $mensalidade = $acordo['mensalidade_centavos'] ?? null;
                            @endphp
                            <tr class="hover:bg-gray-50">
                                <td class="px-3 py-2.5" data-label="Acordo">
                                    <span class="font-semibold text-gray-900">{{ AcordoComercial::rotulo($acordo) ?? 'Sem nome' }}</span>
                                    <span class="block text-sm text-gray-500">{{ $acordo['cenprot_liberado'] ?? false ? 'Cenprot liberado' : 'Cenprot indisponível' }}</span>
                                </td>
                                <td class="px-3 py-2.5" data-label="Conta responsável">
                                    <span class="text-gray-900">{{ $s->user?->empresa ?: trim(($s->user?->name ?? '').' '.($s->user?->sobrenome ?? '')) }}</span>
                                    <span class="block text-sm text-gray-500">{{ $s->user?->email }}</span>
                                </td>
                                <td class="px-3 py-2.5 text-center text-gray-700" data-label="Assentos">
                                    {{ $assentosPorDono[$s->user_id]['usados'] ?? 1 }}
                                    <span class="text-gray-400">/ {{ $assentosPorDono[$s->user_id]['inclusos'] ?? '—' }}</span>
                                </td>
                                <td class="px-3 py-2.5 text-gray-700" data-label="Cobrança">
                                    {{ $modos[$acordo['modo_consultas'] ?? 'normal'] ?? $acordo['modo_consultas'] }}
                                    @if($excecoes > 0)
                                        <span class="block text-sm text-gray-500">{{ $excecoes }} {{ $excecoes === 1 ? 'exceção por fonte' : 'exceções por fonte' }}</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 text-gray-700" data-label="Vigência">
                                    {{ $s->iniciada_em ? $s->iniciada_em->format('d/m/Y') : '—' }}
                                    →
                                    {{ ! empty($acordo['termina_em']) ? \Carbon\Carbon::parse($acordo['termina_em'])->format('d/m/Y H:i') : 'sem prazo' }}
                                </td>
                                <td class="px-3 py-2.5 text-right text-gray-700" data-label="Mensalidade">
                                    {{ $mensalidade === null ? 'Indeterminada' : \App\Support\Dinheiro::brl($mensalidade / 100) }}
                                </td>
                                <td class="px-3 py-2.5 text-center" data-label="Estado">
                                    <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-bold uppercase text-white" style="background-color: {{ $corEstado }}">{{ $estado }}</span>
                                </td>
                                <td class="px-3 py-2.5 text-right" data-label="Ações">
                                    <a href="{{ route('app.admin.acordos.edit', $s->user_id) }}" data-link
                                        class="admin-action w-full sm:w-auto inline-flex items-center justify-center px-3 py-1.5 rounded text-sm font-semibold text-white hover:opacity-90" style="background-color: #0b1f3a">Editar</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-3 py-6 text-center text-sm text-gray-500">Nenhuma conta tem acordo personalizado hoje.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded border border-gray-300 p-3 sm:p-4">
            <h2 class="text-base font-semibold text-gray-900">Conceder um acordo novo</h2>
            <p class="text-sm text-gray-500 mt-0.5 mb-3">Escolha a conta responsável. Os membros dela herdam as condições — não conceda por membro.</p>
            <form method="GET" action="{{ route('app.admin.acordos.index') }}" data-form-acordo-novo class="flex flex-col sm:flex-row gap-2">
                <label class="sr-only" for="acordo-novo-dono">Conta responsável</label>
                <select id="acordo-novo-dono" name="dono" class="w-full sm:max-w-lg text-sm py-2.5 px-3 border border-gray-300 rounded">
                    @forelse($contas as $c)
                        <option value="{{ $c->id }}">{{ $c->empresa ?: trim($c->name.' '.$c->sobrenome) }} — {{ $c->email }}</option>
                    @empty
                        <option value="">Todas as contas já têm acordo</option>
                    @endforelse
                </select>
                <button type="submit" @disabled($contas->isEmpty())
                    class="admin-action inline-flex items-center justify-center px-4 py-2.5 rounded text-sm font-semibold text-white hover:opacity-90 disabled:opacity-50 cursor-pointer" style="background-color: #0b1f3a">Abrir formulário</button>
            </form>
        </div>

    </div>
</div>

<script>
    // O destino depende do select, então a URL é montada no submit. `data-link` não serve aqui:
    // o alvo não existe até a escolha, e o interceptor do SPA navega por href fixo.
    (function () {
        const form = document.querySelector('[data-form-acordo-novo]');
        if (!form || form.dataset.ligado) return;
        form.dataset.ligado = '1';
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            const id = form.querySelector('[name="dono"]').value;
            if (!id) return;
            const url = '/app/admin/acordos/' + id + '/editar';
            if (window.navigateTo) { window.navigateTo(url); } else { window.location.href = url; }
        });
    })();
</script>
