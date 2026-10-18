{{-- A APRESENTAÇÃO do caso — A4 deitado, um slide por página.

     🔴 Não é o relatório com fonte maior. O relatório existe para ser lido na mão, com a fonte ao
     lado de cada afirmação; o slide existe para ser PROJETADO numa reunião, onde ninguém lê tabela
     de 30 linhas. Aqui entra o que decide conversa: o tamanho do caso, a forma da rede, os marcos
     datados, o que falta procurar — e, no fim, o que o levantamento NÃO afirma, que é a única
     parte que não pode encolher por caber menos texto na tela. --}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 0; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: 'DejaVu Sans', sans-serif; color: #0f172a; font-size: 11pt; }
        .slide {
            /* Dompdf soma o padding à largura: A4 paisagem (841,89 pt) menos 80 pt. */
            width: 761.89pt; height: 520pt; padding: 34pt 40pt 30pt;
            page-break-after: always; position: relative;
        }
        .slide:last-child { page-break-after: auto; }
        .capa { background-color: #1e4679; color: #ffffff; }
        .rotulo { font-size:9pt; letter-spacing: .16em; text-transform: uppercase; color: #64748b; }
        .capa .rotulo { color: #93b0d6; }
        h1 { font-size: 30pt; margin: 6pt 0 0; line-height: 1.12; }
        h2 { font-size: 18pt; margin: 0 0 14pt; border-bottom: 2pt solid #1e4679; padding-bottom: 5pt; }
        .kpi { width: 100%; border-collapse: separate; border-spacing: 7pt 0; margin-top: 10pt; }
        .kpi td { background-color: #f1f5f9; padding: 12pt 10pt; text-align: center; width: 25%; }
        .kpi .n { font-size: 24pt; font-weight: bold; color: #1e4679; display: block; }
        .kpi .l { font-size:9pt; letter-spacing: .1em; text-transform: uppercase; color: #64748b; }
        table.dados { width:100%; border-collapse:collapse; table-layout:fixed; font-size:10pt; word-wrap:break-word; }
        table.dados th { text-align: left; font-size:10pt; letter-spacing: .1em; text-transform: uppercase;
            color: #64748b; border-bottom: 1pt solid #cbd5e1; padding: 4pt 6pt; }
        table.dados td { padding: 5pt 6pt; border-bottom: .5pt solid #e2e8f0; vertical-align: top; }
        .rodape { position: absolute; bottom: 14pt; left: 40pt; right: 40pt;
            font-size:9pt; color: #526175; border-top: .5pt solid #e2e8f0; padding-top: 5pt; }
        .capa .rodape { color: #93b0d6; border-color: #35578a; }
        .aviso { background-color: #fef3c7; border-left: 3pt solid #e3b95f; padding: 10pt 12pt; font-size: 10pt; }
        .muted { color: #64748b; }
        .mono { font-family: 'DejaVu Sans Mono', monospace; }
        .centro { text-align: center; }
    </style>
</head>
<body>

{{-- 1 · CAPA --}}
<div class="slide capa">
    <div class="rotulo">Dossiê de investigação · {{ $investigacao->finalidade_lgpd ?: 'finalidade não declarada' }}</div>
    <h1>{{ $investigacao->alvo_nome ?: $investigacao->alvo_documento }}</h1>
    <div style="margin-top:8pt;font-size:13pt;color:#c7d7ec;">
        {{ $investigacao->nome ?: 'Investigação '.$investigacao->id }}
        <span class="mono" style="margin-left:10pt;">{{ $investigacao->alvo_documento }}</span>
    </div>
    <div style="margin-top:44pt;font-size:11pt;color:#c7d7ec;">
        {{ $totais['documentos'] }} documentos investigados · {{ $totais['bens'] }} bens ·
        {{ count($rede['nos'] ?? []) }} nós na rede
    </div>
    <div class="rodape">
        Emitido em {{ $emitidoEm }} · Documento {{ $hashDoc }} · {{ \App\Support\PdfReport::emissor() }}
    </div>
</div>

{{-- 2 · O TAMANHO DO CASO --}}
<div class="slide">
    <h2>O tamanho do caso</h2>
    <table class="kpi">
        <tr>
            <td><span class="n">{{ $totais['documentos'] }}</span><span class="l">Documentos</span></td>
            <td><span class="n">{{ $totais['bens'] }}</span><span class="l">Bens localizados</span></td>
            <td><span class="n">{{ $totais['processos'] }}</span><span class="l">Processos</span></td>
            <td><span class="n">{{ $totais['correlacoes'] }}</span><span class="l">Correlações</span></td>
        </tr>
    </table>
    <table class="kpi" style="margin-top:7pt;">
        <tr>
            <td><span class="n">{{ count($rede['nos'] ?? []) }}</span><span class="l">Nós na rede</span></td>
            <td><span class="n">{{ collect($arestas)->sum('total') }}</span><span class="l">Vínculos</span></td>
            <td><span class="n">{{ count($cronologia ?? []) }}</span><span class="l">Fatos datados</span></td>
            <td><span class="n">{{ \App\Support\Dinheiro::brl($totais['gasto']) }}</span><span class="l">Custo do levantamento</span></td>
        </tr>
    </table>

    @php $porPeso = collect($fichas)->sortByDesc(fn ($f) => (int) ($f['totais']['bens'] ?? 0))->take(6); @endphp
    <div class="rotulo" style="margin-top:20pt;">Onde está o peso</div>
    <table class="dados">
        <thead><tr><th style="width:44%;">Documento</th><th class="centro">Bens</th><th class="centro">Processos</th><th class="centro">Certidões</th><th class="centro">Consultas</th></tr></thead>
        <tbody>
            @foreach($porPeso as $ficha)
                <tr>
                    <td>{{ $ficha['rotulo'] }} <span class="muted mono">{{ $ficha['documento_formatado'] ?? $ficha['documento'] }}</span></td>
                    <td class="centro">{{ $ficha['totais']['bens'] ?? 0 }}</td>
                    <td class="centro">{{ $ficha['totais']['processos'] ?? 0 }}</td>
                    <td class="centro">{{ count($ficha['certidoes'] ?? []) }}</td>
                    <td class="centro">{{ $ficha['totais']['consultas'] ?? 0 }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="rodape">{{ $investigacao->alvo_nome ?: $investigacao->alvo_documento }} · {{ $hashDoc }}</div>
</div>

{{-- 3 · A REDE --}}
@php $figura = $grafo_imagem ?: $grafo_mapa; @endphp
@if($figura)
    <div class="slide">
        <h2>A rede do caso</h2>
        @php $escala = min(700 / max(1, $figura['largura']), 400 / max(1, $figura['altura'])); @endphp
        <div class="centro">
            <img src="{{ $figura['data_uri'] }}"
                 width="{{ (int) round($figura['largura'] * $escala) }}"
                 height="{{ (int) round($figura['altura'] * $escala) }}">
        </div>
        <div class="muted" style="font-size:9pt;margin-top:6pt;">
            {{ $figura['nos'] }} nós · {{ $figura['arestas'] }} vínculos.
            @if(empty($grafo_imagem))
                Miniatura: cada bolha numerada é um documento com ficha própria no relatório. Nesta
                escala o rótulo não se lê — a leitura fina está no PDF, por ramo.
            @endif
        </div>
        <div class="rodape">{{ $investigacao->alvo_nome ?: $investigacao->alvo_documento }} · {{ $hashDoc }}</div>
    </div>
@endif

{{-- 4 · A LEITURA (quando existe) --}}
@if(!empty($leitura['sumario']))
    <div class="slide">
        <h2>Leitura do caso</h2>
        <div style="font-size:11.5pt;line-height:1.45;">{{ $leitura['sumario'] }}</div>
        <div class="aviso" style="margin-top:16pt;">
            <strong>Texto redigido por IA</strong> ({{ $leitura['modelo'] }}) sobre os fatos já apurados,
            sem consultar origem e sem acrescentar dado. Não é fonte e não substitui as fichas.
        </div>
        <div class="rodape">{{ $investigacao->alvo_nome ?: $investigacao->alvo_documento }} · {{ $hashDoc }}</div>
    </div>
@endif

{{-- 5 · MARCOS --}}
@php
    // O slide não cabe 91 eventos, e afinar por corte de cauda esconderia o começo da história.
    // Marcos = os mais antigos e os mais recentes, com o meio declarado como omitido.
    $marcos = collect($cronologia ?? [])->where('natureza', 'fato')->values();
    $inicio = $marcos->take(5);
    $fim = $marcos->count() > 10 ? $marcos->slice(-5) : collect();
    $omitidos = max(0, $marcos->count() - $inicio->count() - $fim->count());
@endphp
@if($marcos->isNotEmpty())
    <div class="slide">
        <h2>Marcos datados</h2>
        <table class="dados">
            <thead><tr><th style="width:70pt;">Quando</th><th style="width:32%;">O que</th><th>Detalhe</th><th style="width:24%;">Documento</th></tr></thead>
            <tbody>
                @foreach($inicio as $evento)
                    <tr>
                        <td class="mono">{{ $evento['quando'] }}</td>
                        <td>{{ $evento['titulo'] }}</td>
                        <td class="muted">{{ \Illuminate\Support\Str::limit((string) $evento['detalhe'], 70) }}</td>
                        <td class="muted">{{ $evento['documento'] }}</td>
                    </tr>
                @endforeach
                @if($omitidos > 0)
                    <tr><td colspan="4" class="centro muted" style="font-size:9pt;">
                        ⋯ {{ $omitidos }} evento(s) entre estas datas, todos no relatório ⋯
                    </td></tr>
                @endif
                @foreach($fim as $evento)
                    <tr>
                        <td class="mono">{{ $evento['quando'] }}</td>
                        <td>{{ $evento['titulo'] }}</td>
                        <td class="muted">{{ \Illuminate\Support\Str::limit((string) $evento['detalhe'], 70) }}</td>
                        <td class="muted">{{ $evento['documento'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="muted" style="font-size:9pt;margin-top:6pt;">
            Só fatos — data em que a coisa aconteceu. A data em que este acervo descobriu está no relatório,
            em coluna separada: consulta não é aquisição.
        </div>
        <div class="rodape">{{ $investigacao->alvo_nome ?: $investigacao->alvo_documento }} · {{ $hashDoc }}</div>
    </div>
@endif

{{-- 6 · HIPÓTESES (quando existem) --}}
@if(!empty($leitura['hipoteses']))
    <div class="slide">
        <h2>Hipóteses de trabalho</h2>
        @foreach(array_slice($leitura['hipoteses'], 0, 3) as $hipotese)
            <div style="margin-bottom:12pt;">
                <div style="font-size:12pt;font-weight:bold;">{{ $hipotese['hipotese'] }}</div>
                <div style="margin-top:2pt;">{{ $hipotese['base'] }}</div>
                <div class="muted" style="margin-top:2pt;font-size:9.5pt;"><strong>Não afirma:</strong> {{ $hipotese['nao_afirma'] }}</div>
            </div>
        @endforeach
        <div class="rodape">{{ $investigacao->alvo_nome ?: $investigacao->alvo_documento }} · {{ $hashDoc }}</div>
    </div>
@endif

{{-- 7 · O QUE FALTA PROCURAR --}}
@php
    $faltando = collect($fichas)
        ->flatMap(fn ($f) => collect($f['cobertura']['fontes'] ?? [])
            ->reject(fn ($fonte) => $fonte['ja_consultada'] ?? false)
            ->map(fn ($fonte) => ['nome' => $fonte['nome'] ?? '', 'preco' => (float) ($fonte['preco'] ?? 0), 'doc' => $f['rotulo']]))
        ->groupBy('nome');
@endphp
@if($faltando->isNotEmpty())
    <div class="slide">
        <h2>O que ainda não foi procurado</h2>
        <table class="dados">
            <thead><tr><th style="width:38%;">Base não consultada</th><th>Para quem falta</th><th style="width:80pt;" class="centro">Custo</th></tr></thead>
            <tbody>
                @foreach($faltando->take(8) as $nome => $itens)
                    <tr>
                        <td>{{ $nome }}</td>
                        <td class="muted">{{ collect($itens)->pluck('doc')->unique()->take(3)->implode(' · ') }}{{ collect($itens)->pluck('doc')->unique()->count() > 3 ? ' e outros' : '' }}</td>
                        <td class="centro mono">{{ \App\Support\Dinheiro::brl(collect($itens)->sum('preco')) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <div class="aviso" style="margin-top:14pt;">
            <strong>Base que não rodou não produziu resultado negativo</strong> — ela não produziu resultado
            nenhum. Nada nesta apresentação afirma que os bens listados são todos os bens.
        </div>
        <div class="rodape">{{ $investigacao->alvo_nome ?: $investigacao->alvo_documento }} · {{ $hashDoc }}</div>
    </div>
@endif

{{-- 8 · LIMITES --}}
<div class="slide">
    <h2>O que este levantamento não afirma</h2>
    <table class="dados">
        <tbody>
            <tr><td style="width:34%;"><strong>Não é certidão</strong></td><td>Reúne o que foi consultado por esta conta e o que o cruzamento sugere. Prova registral é a certidão do cartório, que se pede à parte.</td></tr>
            <tr><td><strong>Apontamento não é propriedade</strong></td><td>O indicador pessoal do serviço de registro de imóveis diz que há registro no nome; quem diz de quem é hoje, e com que ônus, é a matrícula.</td></tr>
            <tr><td><strong>CPF de sócio vem mascarado</strong></td><td>Casamento por máscara + nome produz <em>indício</em> de repetição, nunca identificação.</td></tr>
            <tr><td><strong>"Não procuramos" ≠ "não achamos"</strong></td><td>A cobertura declarada, no relatório, lista base por base o que ficou de fora.</td></tr>
            <tr><td><strong>Correlação não prova intenção</strong></td><td>Sócio recorrente, endereço compartilhado e janela societária desenham silhueta; intenção não está em fonte nenhuma.</td></tr>
        </tbody>
    </table>
    <div class="muted" style="font-size:9pt;margin-top:14pt;">
        Relatório completo, com fonte, data, confiança e custo de cada afirmação: documento
        <span class="mono">{{ $hashDoc }}</span>, emitido em {{ $emitidoEm }}.
        Os documentos originais e o manifesto SHA-256 acompanham o pacote.
    </div>
    <div class="rodape">{{ \App\Support\PdfReport::emissor() }} · {{ $hashDoc }}</div>
</div>

</body>
</html>
