{{-- Monitoramento - Detalhe do Participante --}}
@inject('entitlements', 'App\Services\Entitlements\EntitlementService')
@php
    // Fase 5.2: frequência mínima permitida pelo tier (trial = 1 dia). Backend também valida.
    $freqMinDias = auth()->check() ? $entitlements->frequenciaMinimaMonitoramento(auth()->user()) : 30;
    $situacaoUpper = strtoupper((string) ($participante->situacao_cadastral ?? ''));
    $situacaoBadge = match($situacaoUpper) {
        'ATIVA', '02' => ['label' => 'ATIVA', 'hex' => '#047857'],
        'INAPTA', 'SUSPENSA' => ['label' => $situacaoUpper, 'hex' => '#dc2626'],
        // BAIXADA gera subscore 100 + piso crítico — vermelho crítico, não cinza apagado.
        'BAIXADA' => ['label' => 'BAIXADA', 'hex' => '#b91c1c'],
        default => ['label' => $situacaoUpper ?: 'NÃO CONSULTADA', 'hex' => '#6b7280'],
    };
    $regimeLabel = trim((string) ($participante->regime_tributario ?? ''));
    $regimeLabel = $regimeLabel !== '' && $regimeLabel !== '-' ? $regimeLabel : 'Não consultado';
    $regimeBadge = ['label' => mb_strtoupper($regimeLabel), 'hex' => \App\Support\Reports\ReportTheme::regimeHex($regimeLabel)];
    $returnToUrl = $returnToUrl ?? '/app/dashboard';
    // Proveniência de participante que trocou de dono sozinho (o cliente que o guardava foi
    // excluído e a empresa própria o acolheu) — sem isso ele aparece aqui sem explicação.
    $reatribuicao = data_get($participante->origem_ref, 'reatribuicao');
    // Sem guard, `Carbon::parse(null)` vira agora e a tela afirma uma data que não aconteceu:
    // registro antigo/truncado prefere omitir a data a inventar uma.
    $reatribuidoEm = rescue(
        fn () => ($reatribuicao['em'] ?? null) ? \Carbon\Carbon::parse($reatribuicao['em'])->format('d/m/Y') : null,
        null,
        false,
    );
    $resumoParticipante = [
        [
            'label' => 'Última Consulta',
            'valor' => $participante->ultima_consulta_em ? $participante->ultima_consulta_em->format('d/m/Y') : 'Nunca',
            'sub' => $participante->ultima_consulta_em ? $participante->ultima_consulta_em->format('H:i') : 'Sem consulta realizada',
        ],
        [
            'label' => 'Consultas',
            'valor' => number_format($estatisticas['total_consultas'] ?? 0, 0, ',', '.'),
            'sub' => number_format($estatisticas['consultas_sucesso'] ?? 0, 0, ',', '.').' com sucesso · '.number_format($estatisticas['consultas_erro'] ?? 0, 0, ',', '.').' com erro',
        ],
        [
            'label' => 'Valor utilizado',
            'valor' => \App\Support\Dinheiro::brl($estatisticas['valor_utilizado_reais'] ?? 0),
            'sub' => 'Neste participante',
        ],
        [
            'label' => 'Notas Fiscais',
            'valor' => number_format($totalNotasFiscais ?? 0, 0, ',', '.'),
            'sub' => 'Documentos vinculados',
        ],
    ];
@endphp
<x-perfil.layout
    container-id="monitoramento-participante-container"
    :executivo="$executivo"
    :perfil="$perfilCnpj"
    :entidade="$participante"
    export-id="modal-exportar-participante"
    data-spa-init="initMonitoramentoParticipante"
    data-participante-id="{{ $participante->id }}"
    data-assinatura-ativa="{{ $assinaturaAtiva ? 'true' : 'false' }}"
>
    <x-slot:badges>
        <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: {{ $situacaoBadge['hex'] }}">
            {{ $situacaoBadge['label'] }}
        </span>
        <span class="whitespace-nowrap px-2 py-0.5 rounded text-sm font-semibold text-white" style="background-color: {{ $regimeBadge['hex'] }}">
            {{ $regimeBadge['label'] }}
        </span>
    </x-slot:badges>

    <x-slot:resumo>
        <x-cockpit.indicadores :itens="$resumoParticipante" />
        @if($reatribuicao)
            <p class="px-4 py-2 sm:px-5 border-t border-gray-200 text-sm text-gray-500">
                @if(($reatribuicao['motivo'] ?? null) === 'cliente_da_importacao_definido')
                    Veio do cliente <strong>{{ $reatribuicao['de_cliente_nome'] ?? 'sem nome' }}</strong>, ao definir o cliente da importação{{ $reatribuidoEm ? ' em '.$reatribuidoEm : '' }}.
                @else
                    Veio do cliente <strong>{{ $reatribuicao['de_cliente_nome'] ?? 'sem nome' }}</strong>, excluído{{ $reatribuidoEm ? ' em '.$reatribuidoEm : '' }}.
                @endif
            </p>
        @endif
    </x-slot:resumo>


    <x-download-overlay id="download-overlay-participante-show" texto="Gerando arquivo…" />

    <x-aviso-nome-oficial :ficha="$participante" :pf="$participante->tipo_documento === 'PF'" />

    @include('autenticado.perfis._executivo')

    <div id="perfil-acoes" class="pe-actions">
    <x-perfil.origem :origem="$origemParticipante + ['link_label' => $origemParticipante['label'] === 'Investigação' ? 'Ver investigação de origem' : 'Ver resultado da importação']" />

    {{-- Manutenção do cadastro fica no RODAPÉ: quem abre o perfil quer saber se há
         pendência, não editar o cadastro. Antes deste bloco descer, a primeira coisa da
         página era uma fileira de botões de cadastro. --}}
    <x-proximos-passos
        titulo="Ações do participante"
        descricao="Consulte, atualize ou compartilhe os dados deste cadastro."
        data-perfil-acoes-superiores
    >
        <x-perfil.editar :url="route('app.participante.editar', $participante->id)" />
        {{-- Matriz e filiais pelo radical (25/11/2026). docs/produtos/consulta-cnpj/filiais.md --}}
        @if(\App\Support\ConsultaPorAlvo::liberada() && strlen((string) $participante->documento) === 14)
            <a href="{{ route('app.consulta.alvos', ['filiais' => $participante->documento]) }}" data-link
               class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded border border-gray-300 font-medium text-gray-700 hover:bg-gray-50 xl:w-auto">
                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 21h18M5 21V8l7-4 7 4v13M9 21v-5h6v5M9 10h.01M15 10h.01"/></svg>
                <span>Consultar filiais</span>
            </a>
        @endif
        @unless($participante->is_cpf)
            <a href="/app/consultas?participantes={{ $participante->id }}" data-link
               class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded border border-gray-300 font-medium text-gray-700 hover:bg-gray-50 xl:w-auto">
                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <circle cx="11" cy="11" r="7" />
                    <path stroke-linecap="round" d="m20 20-3.5-3.5" />
                </svg>
                <span>Nova consulta</span>
            </a>
        @endunless

        @if(!$assinaturaAtiva && ! $participante->is_cpf)
            <button type="button" id="btn-criar-assinatura"
                    class="auth-control inline-flex w-full cursor-pointer items-center justify-center gap-2 whitespace-nowrap rounded border font-medium transition-colors hover:opacity-90 xl:w-auto"
                    style="background-color: var(--ui-tint-action-bg); border-color: var(--ui-tint-action-border); color: var(--ui-action)">
                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M18 8a6 6 0 1 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4" />
                </svg>
                <span>Criar assinatura</span>
            </button>
        @endif

        {{-- Botão único Exportar → modal de formato (design system). --}}
        <x-export-menu id="modal-exportar-participante" label="Exportar"
                       titulo="Exportar dossiê" class="w-full whitespace-nowrap xl:w-auto"
                       descricao="Dossiê de {{ $participante->razao_social ?? $participante->cnpj_formatado }}. Escolha o formato.">
            <x-export-grupo label="Documento" />
            <x-export-option format="pdf" modal-id="modal-exportar-participante"
                             overlay="download-overlay-participante-show"
                             path="/app/participante/{{ $participante->id }}/dossie"
                             descricao="Dossiê completo (cadastro, movimentação, certidões e score)." />
            <x-export-grupo label="Planilha" />
            <x-export-option format="xlsx" modal-id="modal-exportar-participante"
                             overlay="download-overlay-participante-show"
                             path="/app/participante/{{ $participante->id }}/dossie" query="formato=xlsx"
                             descricao="Mesmos dados do PDF em planilha." />
        </x-export-menu>

        <a href="{{ $returnToUrl }}" data-link
           class="auth-control inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded border border-gray-300 bg-white font-medium text-gray-700 transition-colors hover:bg-gray-50 xl:w-auto">
            <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6" />
            </svg>
            <span>Voltar</span>
        </a>
    </x-proximos-passos>


    @if($assinaturaAtiva)
        <x-cockpit.secao titulo="Gestão do Monitoramento" subtitulo="Configuração operacional deste participante.">
            <x-slot:acao>
                <span class="whitespace-nowrap rounded px-2 py-0.5 text-sm font-semibold text-white" style="background-color: #047857">Assinatura Ativa</span>
            </x-slot:acao>
            <x-cockpit.dados :itens="[
                ['label' => 'Plano', 'valor' => $assinaturaAtiva->plano->nome ?? '-'],
                ['label' => 'Frequência', 'valor' => ucfirst((string) $assinaturaAtiva->frequencia)],
                ['label' => 'Próxima Execução', 'valor' => $assinaturaAtiva->proxima_execucao_em?->format('d/m/Y H:i') ?? '-'],
                ['label' => 'Última Execução', 'valor' => $assinaturaAtiva->ultima_execucao_em?->format('d/m/Y H:i') ?? 'Nunca'],
                ['label' => 'Custo por Execução', 'valor' => \App\Support\Dinheiro::brl($assinaturaAtiva->plano->custo_creditos ?? 0), 'mono' => true],
            ]" />
            <div class="mt-4 flex flex-wrap gap-2 border-t border-gray-200 pt-4">
                @if($assinaturaAtiva->status === 'ativo')
                    <button type="button" class="btn-pausar-assinatura auth-control rounded border border-gray-300 bg-white px-3 text-sm font-semibold text-gray-600 hover:bg-gray-50" data-assinatura-id="{{ $assinaturaAtiva->id }}">Pausar</button>
                @else
                    <button type="button" class="btn-reativar-assinatura auth-control rounded border border-gray-300 bg-white px-3 text-sm font-semibold text-gray-600 hover:bg-gray-50" data-assinatura-id="{{ $assinaturaAtiva->id }}">Reativar</button>
                @endif
                <button type="button" class="btn-cancelar-assinatura auth-control rounded border border-gray-300 bg-white px-3 text-sm font-semibold text-gray-600 hover:bg-gray-50" data-assinatura-id="{{ $assinaturaAtiva->id }}">Cancelar</button>
            </div>
        </x-cockpit.secao>
    @endif
    </div>
</x-perfil.layout>

{{-- Modal Criar Assinatura --}}
<x-modal-painel id="modal-criar-assinatura" titulo="Criar assinatura" largura="28rem"
                subtitulo="{{ $participante->razao_social ?? $participante->cnpj_formatado }}">
    <x-slot:corpo>
        <form id="form-criar-assinatura" class="px-4 sm:px-5 py-4 space-y-4">
            <div>
                <label class="block text-sm font-semibold text-gray-600 mb-2">Selecione o Plano</label>
                <select name="plano_id" id="select-plano-assinatura" class="w-full px-3 py-2 text-sm border border-gray-300 rounded focus:ring-1 focus:ring-gray-400 focus:border-gray-400" required>
                    <option value="">Selecione...</option>
                    @foreach($planos as $plano)
                        <option value="{{ $plano->id }}">
                            {{ $plano->nome }} ({{ \App\Support\Dinheiro::brl(($plano->custo_creditos)) }}/consulta)
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-semibold text-gray-600 mb-2">Frequência</label>
                <select name="frequencia" id="select-frequencia" class="w-full px-3 py-2 text-sm border border-gray-300 rounded focus:ring-1 focus:ring-gray-400 focus:border-gray-400" required>
                    <option value="diario" @disabled($freqMinDias > 1)>Diária @if($freqMinDias > 1): requer plano superior @endif</option>
                    <option value="semanal" @disabled($freqMinDias > 7)>Semanal @if($freqMinDias > 7): requer plano superior @endif</option>
                    <option value="quinzenal" @disabled($freqMinDias > 15) @selected($freqMinDias <= 15)>Quinzenal @if($freqMinDias > 15): requer plano superior @endif</option>
                    <option value="mensal" @selected($freqMinDias > 15)>Mensal</option>
                </select>
                @if($freqMinDias > 1)
                    <p class="text-sm text-gray-500 mt-1">Seu plano permite no máximo a cada {{ $freqMinDias }} dias. Faça upgrade para monitorar com mais frequência.</p>
                @endif
            </div>
            {{-- Quem é o participante já está no subtítulo da faixa; aqui fica só o documento, que
                 é o que se confere antes de assinar. --}}
            <div class="bg-gray-50 border border-gray-200 rounded px-3 py-2">
                <p class="text-sm font-semibold text-gray-900">{{ $participante->razao_social ?? $participante->cnpj_formatado }}</p>
                <p class="text-sm text-gray-500 font-mono">{{ $participante->cnpj_formatado }}</p>
            </div>
        </form>
    </x-slot:corpo>

    <x-slot:rodape>
        {{-- `form=` alcança o formulário do corpo: corpo e rodapé são divs irmãs no esqueleto. --}}
        <x-acoes-modal fechar="modalPainel('modal-criar-assinatura', false)">
            <x-botao-modal tipo="submit" form="form-criar-assinatura">Criar assinatura</x-botao-modal>
        </x-acoes-modal>
    </x-slot:rodape>
</x-modal-painel>


<script>
(function() {
    'use strict';

    function initMonitoramentoParticipante() {
        const container = document.getElementById('monitoramento-participante-container');
        if (!container) return;

        if (container._participanteInitialized) return;
        container._participanteInitialized = true;

        console.log('[Monitoramento Participante] Inicializando...');

        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
        const participanteId = Number(container.querySelector('[data-participante-id]').dataset.participanteId);

        // Elementos
        const btnCriarAssinatura = document.getElementById('btn-criar-assinatura');
        const modalCriarAssinatura = document.getElementById('modal-criar-assinatura');
        const formCriarAssinatura = document.getElementById('form-criar-assinatura');

        // Abrir modal criar assinatura
        if (btnCriarAssinatura) {
            btnCriarAssinatura.addEventListener('click', function() {
                // Abertura, trava de scroll e centralização sobre a área de conteúdo ficam com o
                // componente (`x-modal-painel`).
                window.modalPainel('modal-criar-assinatura', true);
            });
        }

        // Submit criar assinatura
        if (formCriarAssinatura) {
            formCriarAssinatura.addEventListener('submit', async function(e) {
                e.preventDefault();

                const planoId = document.getElementById('select-plano-assinatura').value;
                const frequencia = document.getElementById('select-frequencia').value;

                if (!planoId) {
                    window.showToast && window.showToast('Selecione um plano', 'error');
                    return;
                }

                // O submit mora no RODAPÉ do modal e alcança o formulário por `form=` — não está
                // dentro dele, então `this.querySelector` não acha.
                const submitBtn = document.querySelector('[form="form-criar-assinatura"][type="submit"]');
                const originalText = submitBtn.textContent;
                submitBtn.disabled = true;
                submitBtn.textContent = 'Criando...';

                try {
                    const response = await fetch('/app/monitoramento/assinatura', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                            'Accept': 'application/json',
                        },
                        credentials: 'same-origin',
                        body: JSON.stringify({
                            participante_id: participanteId,
                            plano_id: planoId,
                            frequencia: frequencia,
                        }),
                    });

                    const data = await response.json();
                    if (!container.isConnected) return;

                    if (!response.ok) {
                        throw new Error(data.error || 'Erro ao criar assinatura');
                    }

                    window.showToast && window.showToast('Assinatura criada com sucesso!', 'success');
                    window.modalPainel('modal-criar-assinatura', false);

                    // Recarregar pagina para atualizar
                    setTimeout(function() {
                        if (container.isConnected) window.location.reload();
                    }, 1500);

                } catch (err) {
                    console.error('[Monitoramento Participante] Erro:', err);
                    window.showToast && window.showToast(err.message || 'Erro ao criar assinatura', 'error');
                } finally {
                    submitBtn.disabled = false;
                    submitBtn.textContent = originalText;
                }
            });
        }

        // Pausar assinatura
        document.querySelectorAll('.btn-pausar-assinatura').forEach(function(btn) {
            btn.addEventListener('click', async function() {
                if (!confirm('Deseja pausar esta assinatura?')) return;

                const assinaturaId = this.dataset.assinaturaId;
                try {
                    const response = await fetch('/app/monitoramento/assinatura/' + assinaturaId + '/pausar', {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrf,
                            'Accept': 'application/json',
                        },
                        credentials: 'same-origin',
                    });

                    const data = await response.json();
                    if (!container.isConnected) return;

                    if (!response.ok) {
                        throw new Error(data.error || 'Erro ao pausar assinatura');
                    }

                    window.showToast && window.showToast('Assinatura pausada com sucesso!', 'success');
                    setTimeout(function() {
                        if (container.isConnected) window.location.reload();
                    }, 1000);
                } catch (err) {
                    window.showToast && window.showToast(err.message, 'error');
                }
            });
        });

        // Reativar assinatura
        document.querySelectorAll('.btn-reativar-assinatura').forEach(function(btn) {
            btn.addEventListener('click', async function() {
                const assinaturaId = this.dataset.assinaturaId;
                try {
                    const response = await fetch('/app/monitoramento/assinatura/' + assinaturaId + '/reativar', {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': csrf,
                            'Accept': 'application/json',
                        },
                        credentials: 'same-origin',
                    });

                    const data = await response.json();
                    if (!container.isConnected) return;

                    if (!response.ok) {
                        throw new Error(data.error || 'Erro ao reativar assinatura');
                    }

                    window.showToast && window.showToast('Assinatura reativada com sucesso!', 'success');
                    setTimeout(function() {
                        if (container.isConnected) window.location.reload();
                    }, 1000);
                } catch (err) {
                    window.showToast && window.showToast(err.message, 'error');
                }
            });
        });

        // Cancelar assinatura
        document.querySelectorAll('.btn-cancelar-assinatura').forEach(function(btn) {
            btn.addEventListener('click', async function() {
                if (!confirm('Tem certeza que deseja cancelar esta assinatura? Esta ação não pode ser desfeita.')) return;

                const assinaturaId = this.dataset.assinaturaId;
                try {
                    const response = await fetch('/app/monitoramento/assinatura/' + assinaturaId, {
                        method: 'DELETE',
                        headers: {
                            'X-CSRF-TOKEN': csrf,
                            'Accept': 'application/json',
                        },
                        credentials: 'same-origin',
                    });

                    const data = await response.json();
                    if (!container.isConnected) return;

                    if (!response.ok) {
                        throw new Error(data.error || 'Erro ao cancelar assinatura');
                    }

                    window.showToast && window.showToast('Assinatura cancelada com sucesso!', 'success');
                    setTimeout(function() {
                        if (container.isConnected) window.location.reload();
                    }, 1000);
                } catch (err) {
                    window.showToast && window.showToast(err.message, 'error');
                }
            });
        });

        // Copiar chave de acesso
        document.querySelectorAll('.btn-copiar-chave').forEach(function(btn) {
            btn.addEventListener('click', function() {
                const chave = this.dataset.chave;

                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(chave).then(function() {
                        window.showToast && window.showToast('Chave copiada para a área de transferência!', 'success');
                    }).catch(function() {
                        fallbackCopyTextToClipboard(chave);
                    });
                } else {
                    fallbackCopyTextToClipboard(chave);
                }
            });
        });

        // Fallback para copiar texto
        function fallbackCopyTextToClipboard(text) {
            const textArea = document.createElement('textarea');
            textArea.value = text;
            textArea.style.position = 'fixed';
            textArea.style.left = '-999999px';
            textArea.style.top = '-999999px';
            document.body.appendChild(textArea);
            textArea.focus();
            textArea.select();

            try {
                document.execCommand('copy');
                window.showToast && window.showToast('Chave copiada para a área de transferência!', 'success');
            } catch (err) {
                window.showToast && window.showToast('Erro ao copiar chave', 'error');
            }

            document.body.removeChild(textArea);
        }

        // Fechar (X, botão do rodapé, clique no fundo e Esc) é do `x-modal-painel`: ele também
        // devolve o scroll do corpo, que o fechamento manual daqui esquecia quando havia outro
        // painel aberto por baixo.

        console.log('[Monitoramento Participante] Inicialização concluída');
    }

    // Expor globalmente para SPA
    window.initMonitoramentoParticipante = initMonitoramentoParticipante;

    // Auto-inicializar
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initMonitoramentoParticipante, { once: true });
    } else {
        initMonitoramentoParticipante();
    }
})();
</script>
