{{-- Cliente - Detalhes --}}
@php
    $clienteNome = $cliente->razao_social ?? $cliente->nome ?? 'Cliente';
    $tipoPessoaBadge = $cliente->tipo_pessoa === 'PJ'
        ? ['label' => 'PJ', 'hex' => '#374151']
        : ['label' => 'PF', 'hex' => '#6b7280'];
    $statusBadge = $cliente->ativo
        ? ['label' => 'ATIVO', 'hex' => '#047857']
        : ['label' => 'INATIVO', 'hex' => '#dc2626'];
    $empresaBadge = ['label' => 'EMPRESA PRÓPRIA', 'hex' => '#0f766e'];
@endphp

<x-perfil.layout
    container-id="cliente-show-container"
    data-spa-init="initClientePerfil"
    :executivo="$executivo"
    :perfil="$perfilCnpj"
    :entidade="$cliente"
>
    <x-slot:badges>
        <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: {{ $tipoPessoaBadge['hex'] }}">{{ $tipoPessoaBadge['label'] }}</span>
        <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: {{ $statusBadge['hex'] }}">{{ $statusBadge['label'] }}</span>
        @if($cliente->is_empresa_propria)
            <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: {{ $empresaBadge['hex'] }}">{{ $empresaBadge['label'] }}</span>
        @endif
    </x-slot:badges>

    <x-aviso-nome-oficial :ficha="$cliente" :pf="$cliente->tipo_pessoa === 'PF'" />

    @include('autenticado.perfis._executivo')

    <div id="perfil-acoes" class="pe-actions">
    <x-perfil.origem :origem="$executivo['origem']" />
    <x-colaboracao-acoes tipo="cliente" :id="$cliente->id" class="mb-4" />

    {{-- Manutenção do cadastro fica no RODAPÉ: quem abre o perfil quer saber se há
         pendência, não editar o cadastro. Antes deste bloco descer, a primeira coisa da
         página era uma fileira de botões de cadastro. --}}
    <x-proximos-passos
        titulo="Ações do cliente"
        descricao="Atualize, compartilhe ou retorne à sua carteira de clientes."
        data-perfil-acoes-superiores
    >
        <x-perfil.editar :url="route('app.cliente.edit', $cliente->id)" />
        {{-- Matriz e filiais pelo radical (25/11/2026). docs/produtos/consulta-cnpj/filiais.md --}}
        @if(\App\Support\ConsultaPorAlvo::liberada() && strlen((string) $cliente->documento) === 14)
            <a href="{{ route('app.consulta.nova', ['filiais' => $cliente->documento]) }}" data-link
               class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded border border-gray-300 font-medium text-gray-700 hover:bg-gray-50 xl:w-auto">
                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V8l7-4 7 4v13M9 21v-5h6v5M9 10h.01M15 10h.01"/></svg>
                <span>Consultar filiais</span>
            </a>
        @endif

        @if($cliente->participantes_count > 0)
            <a href="{{ route('app.participantes', ['cliente' => $cliente->id]) }}" data-link
               class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded border border-gray-300 font-medium text-gray-700 xl:w-auto">
                Participantes ({{ number_format($cliente->participantes_count, 0, ',', '.') }})
            </a>
        @else
            <button type="button" disabled aria-disabled="true" title="Nenhum participante vinculado a este cliente"
                    class="auth-control pe-participantes-desabilitado inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded border font-medium xl:w-auto">
                Participantes (0)
            </button>
        @endif

        <a href="/app/clientes" data-link
           class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded border border-gray-300 bg-white font-medium text-gray-700 transition-colors hover:bg-gray-50 xl:w-auto">
            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6" />
            </svg>
            <span>Voltar</span>
        </a>

        @if(!$cliente->is_empresa_propria)
            <x-slot:perigo>
                <button type="button" id="btn-excluir-cliente" data-id="{{ $cliente->id }}" data-nome="{{ $clienteNome }}"
                        class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded border border-red-300 bg-white font-medium text-red-600 transition-colors hover:bg-red-50 sm:w-auto">
                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 6h18M8 6V4h8v2m-9 0 1 14h8l1-14M10 10v6m4-6v6" />
                    </svg>
                    <span>Excluir cliente</span>
                </button>
            </x-slot:perigo>
        @endif
    </x-proximos-passos>

        @if(!$cliente->is_empresa_propria)
            <x-modal-painel id="modal-excluir-show" titulo="Excluir cliente?" tamanho="pequena"
                            fechar-id="btn-cancelar-excluir-show">
                <p class="text-sm text-gray-700 leading-relaxed">
                    Confirmar exclusão de <strong>{{ $clienteNome }}</strong>? Esta ação remove o cadastro da carteira.
                </p>
                <x-slot:rodape>
                    <div class="flex items-center gap-2">
                        <x-botao-modal variante="perigo-saida" id="btn-confirmar-excluir-show" data-id="{{ $cliente->id }}">Excluir</x-botao-modal>
                        <x-botao-modal id="btn-cancelar-excluir-show-rodape">Manter cliente</x-botao-modal>
                    </div>
                </x-slot:rodape>
            </x-modal-painel>

            <script>
            window.initClientePerfil = function() {
                var container = document.getElementById('cliente-show-container');
                if (!container || container._clientePerfilInitialized) return;
                container._clientePerfilInitialized = true;
                var btnExcluir = document.getElementById('btn-excluir-cliente');
                var modal = document.getElementById('modal-excluir-show');
                var btnConfirmar = document.getElementById('btn-confirmar-excluir-show');

                if (btnExcluir) {
                    btnExcluir.addEventListener('click', function() {
                        window.modalPainel('modal-excluir-show', true);
                    });
                }

                function fecharModal() {
                    window.modalPainel('modal-excluir-show', false);
                }

                // O X da faixa e o botão do rodapé fecham; o fundo não (exclusão sem desfazer).
                ['btn-cancelar-excluir-show', 'btn-cancelar-excluir-show-rodape'].forEach(function (id) {
                    var b = document.getElementById(id);
                    if (b) b.addEventListener('click', fecharModal);
                });

                if (btnConfirmar) {
                    btnConfirmar.addEventListener('click', function() {
                        var id = this.dataset.id;
                        var csrfToken = document.querySelector('meta[name="csrf-token"]')?.content
                            || document.querySelector('input[name="_token"]')?.value
                            || '';

                        fetch('/app/cliente/' + id, {
                            method: 'DELETE',
                            headers: {
                                'X-CSRF-TOKEN': csrfToken,
                                'X-Requested-With': 'XMLHttpRequest',
                                'Accept': 'application/json',
                            },
                        })
                        .then(function(res) { return res.json(); })
                        .then(function(data) {
                            if (!container.isConnected) return;
                            if (data.success) {
                                if (window.navigateTo) {
                                    window.navigateTo('/app/clientes');
                                } else {
                                    window.location.href = '/app/clientes';
                                }
                            } else {
                                fecharModal();
                                alert(data.message || 'Erro ao excluir cliente.');
                            }
                        })
                        .catch(function() {
                            if (!container.isConnected) return;
                            fecharModal();
                            alert('Erro ao excluir cliente.');
                        });
                    });
                }
            };
            window.initClientePerfil();
            </script>
        @endif
    </div>
</x-perfil.layout>
