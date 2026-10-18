@php
    $indice = $indice ?? 0;
    $detalheId = 'consulta-detalhe-r-'.$indice;
    $ehCpf = (bool) ($resultado['is_cpf'] ?? false);
    $blocosResultado = collect($resultado['detalhe_blocos'] ?? [])->map(function ($bloco) use ($resultado) {
        if (in_array($bloco['chave'] ?? '', ['cadastro', 'cadastro_pf'], true)) {
            $bloco['itens'] = array_values(array_filter($bloco['itens'] ?? [], function ($item) use ($resultado) {
                $label = $item['label'] ?? '';
                $value = trim((string) ($item['valor'] ?? ''));

                return !(in_array($label, ['Nome', 'Nome civil', 'Razão social'], true) && $value === ($resultado['razao_social'] ?? ''))
                    && !(in_array($label, ['CPF', 'CNPJ'], true) && $value === ($resultado['documento_formatado'] ?? ''));
            }));
            if (($bloco['chave'] ?? '') === 'cadastro' && !collect($bloco['itens'])->contains('label', 'Regime tributário')) {
                $bloco['itens'][] = ['label' => 'Regime tributário', 'valor' => 'Não consultado'];
            }
        }

        return $bloco;
    });
    $pendentesResultado = $blocosResultado->reject(fn ($b) => !empty($b['reaproveitado']))->filter(function ($b) {
        if (!empty($b['falha_destacada']) || in_array(strtoupper($b['status_consulta'] ?? ''), ['EM_EMISSAO', 'ERRO', 'FALHA', 'FATAL', 'INDISPONIVEL', 'NAO_CONSULTADA'], true)) {
            return true;
        }

        return empty($b['itens']) && empty($b['listas']) && empty($b['comprovante_url'])
            && in_array(trim($b['badge']['label'] ?? ''), ['', '—', '-'], true)
            && !in_array(strtoupper($b['status_consulta'] ?? ''), ['SUCESSO', 'NAO_ENCONTRADO', 'NAO_ENCONTRADA'], true);
    });
    $fontesDaExecucao = $blocosResultado->reject(fn ($b) => !empty($b['reaproveitado']));
    $respostasResultado = $fontesDaExecucao->count() - $pendentesResultado->count();
    $fontesDocumentadas = $blocosResultado->filter(fn ($b) => !empty($b['comprovante_url'])
        && empty($b['comprovante_pendente']) && empty($b['comprovante_excluido']) && empty($b['comprovante_indisponivel']));
    $municipioResultado = $resultado['municipio'] ?? collect($blocosResultado->firstWhere('chave', 'cadastro')['itens'] ?? [])->firstWhere('label', 'Município')['valor'] ?? null;
    $parecerResultado = $resultado['parecer'] ?? [];
@endphp

<article class="consulta-ficha" data-resultado-card>
    <header class="consulta-ficha__identidade">
        <div class="consulta-ficha__nome">
            <h2>@include('autenticado.consulta.partials._alvo-nome')</h2>
            <div class="consulta-ficha__documento">
                <span class="whitespace-nowrap">{{ $ehCpf ? 'CPF' : 'CNPJ' }} {{ $resultado['documento_formatado'] ?: 'Documento não informado' }}</span>
                @if($municipioResultado || !empty($resultado['uf']))<span>{{ $municipioResultado }}@if($municipioResultado && !empty($resultado['uf'])) · @endif{{ $resultado['uf'] ?? '' }}</span>@endif
                @if(!empty($resultado['consultado_em_label']) && $resultado['consultado_em_label'] !== '—')
                    <span>Consultado em {{ $resultado['consultado_em_label'] }}</span>
                @endif
            </div>
            @if(($exibirStatusResultado ?? true) && !empty($resultado['status_label']))
                <p class="consulta-ficha__execucao" data-status-resultado-card>Execução: {{ $resultado['status_label'] }}</p>
            @endif
        </div>
    </header>

    @if($blocosResultado->isNotEmpty())
        <div class="consulta-ficha__sintese" aria-label="Síntese das fontes">
            <p><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M5 3h14v18H5zM8 8h8M8 12h8M8 16h5" /></svg><span><strong>{{ $respostasResultado }} de {{ $fontesDaExecucao->count() }}</strong> fontes com resposta</span></p>
            @if($fontesDocumentadas->isNotEmpty())
                <p><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M5 2h9l5 5v15H5V2Zm9 0v6h5M8 12h8M8 16h6" /></svg><span><strong>{{ $fontesDocumentadas->count() }}</strong> {{ $fontesDocumentadas->count() === 1 ? 'fonte com documento' : 'fontes com documento' }}</span></p>
            @endif
            @if($pendentesResultado->isNotEmpty())
                <p><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="m12 3 10 18H2L12 3ZM12 9v4m0 3v1" /></svg><span><strong>{{ $pendentesResultado->count() }}</strong> {{ $pendentesResultado->count() === 1 ? 'fonte sem resposta concluída' : 'fontes sem resposta concluída' }}</span></p>
            @endif
            @if(!empty($parecerResultado))
                <p><button type="button" class="consulta-ficha__ver-sinalizacoes" aria-controls="consulta-sinalizacoes-{{ $indice }}" aria-expanded="false"
                    onclick="var d=document.getElementById(this.getAttribute('aria-controls'));d.open=!d.open;this.setAttribute('aria-expanded',d.open?'true':'false');if(d.open){d.querySelector('summary').focus({preventScroll:true});d.scrollIntoView({block:'nearest',behavior:window.matchMedia('(prefers-reduced-motion: reduce)').matches?'auto':'smooth'})}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M5 21V3m0 1h14l-3 5 3 5H5" /></svg><span><strong>{{ count($parecerResultado) }}</strong> {{ count($parecerResultado) === 1 ? 'sinalização' : 'sinalizações' }} <span aria-hidden="true">↗</span></span>
                </button></p>
            @endif
        </div>
    @endif
    @if(!empty($parecerResultado))
        <details id="consulta-sinalizacoes-{{ $indice }}" class="consulta-ficha__sinalizacoes"
                 ontoggle="this.closest('[data-resultado-card]').querySelector('.consulta-ficha__ver-sinalizacoes').setAttribute('aria-expanded',this.open?'true':'false')">
            <summary tabindex="-1">Sinalizações para analisar</summary>
            <ul>@foreach($parecerResultado as $parecer)
                <li><strong>{{ $parecer['badge_label'] ?? ($parecer['titulo'] ?? ($parecer['chave'] ?? 'Sinalização')) }}</strong>@if(!empty($parecer['descricao'])) — {{ $parecer['descricao'] }}@endif</li>
            @endforeach</ul>
            @if(!empty($resultado['mensagem_exibivel']) && $resultado['mensagem_exibivel'] !== ($resultado['resumo_texto'] ?? ''))
                <p class="consulta-ficha__mensagem">{{ $resultado['mensagem_exibivel'] }}</p>
            @endif
        </details>
    @endif
    @if(empty($parecerResultado) && !empty($resultado['mensagem_exibivel']) && $resultado['mensagem_exibivel'] !== ($resultado['resumo_texto'] ?? ''))
        <p class="consulta-ficha__mensagem">{{ $resultado['mensagem_exibivel'] }}</p>
    @endif
    <div id="{{ $detalheId }}" class="consulta-ficha__detalhe" data-resultado-detalhe>
        @include('autenticado.consulta.partials.detalhe-blocos', [
            'blocos' => $blocosResultado->all(), 'resumo' => null, 'certidoes' => [],
            'ocultarComprovantes' => false, 'mesaEditorial' => true, 'cabecalho' => [],
            'renovacao' => $renovacao ?? [],
        ])
        @if(!empty($resultado['fiscal_resumo']))
            @include('autenticado.consulta.partials.relacionamento-fiscal', ['fiscal' => $resultado['fiscal_resumo']])
        @endif
    </div>
    @if(($exibirStatusResultado ?? true) && !empty($resultado['colaboracao_resultado_id']) && isset($accountContext) && $accountContext->permits('tarefas'))
        <details class="consulta-ficha__apoio"><summary>Organizar este alvo com a equipe</summary><x-colaboracao-acoes tipo="resultado" :id="$resultado['colaboracao_resultado_id']" /></details>
    @endif
</article>
