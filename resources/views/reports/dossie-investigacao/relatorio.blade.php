{{-- SPIKE DE MEDIÇÃO — dossiê exportável da investigação.
     Spec: docs/produtos/investigacao/dossie-exportavel-prospeccao.md --}}
@extends('reports.layout')

@section('titulo', 'Dossiê de investigação')
@section('rodape_hash', $hashDoc)

@section('meta')
    <div>Caso: {{ $investigacao->nome ?: $investigacao->alvo_documento }}</div>
    <div>Emitido em: {{ $emitidoEm }}</div>
@endsection

@section('capa')
    @include('reports.partials._capa-parecer', [
        'eyebrow' => 'DOSSIÊ DE INVESTIGAÇÃO',
        'nome' => $investigacao->nome ?: $investigacao->alvo_documento,
        'documento' => $investigacao->nome && $investigacao->alvo_documento ? (\App\Support\Documento::formatar((string) $investigacao->alvo_documento) ?? $investigacao->alvo_documento) : null,
        'selo' => ['rotulo' => 'ACERVO DO CASO', 'valor' => $totais['documentos'].' '.((int) $totais['documentos'] === 1 ? 'documento' : 'documentos'), 'resumo' => $totais['bens'].' bens · '.$totais['processos'].' processos · '.$totais['certidoes'].' certidões'],
        'meta' => ['Emitido em' => $emitidoEm, 'Natureza' => 'Apoio à investigação, não é certidão'],
    ])
@endsection

@section('rodape_nota')
    Documento de apoio à investigação. Reúne o que foi consultado por esta conta e o que o
    cruzamento desses registros sugere — <strong>não é certidão, não prova titularidade e não
    afirma identidade de sócio com CPF mascarado</strong>. Cada ficha declara o que não afirma.
@endsection

@section('conteudo')

    {{-- ══ CADERNO A ══ --}}

    <div class="secao">
        <div class="secao-header">
            Caderno A · Ficha geral do caso
            <span class="meta">Dossiê {{ $hashDoc }}</span>
        </div>
        <div class="secao-body">
            <table class="ident">
                <tr>
                    <td>
                        <div class="ident-k">Alvo-raiz</div>
                        <div class="ident-v">{{ $investigacao->alvo_nome ?: '—' }}</div>
                        <div class="small muted mono">{{ $investigacao->alvo_documento }}</div>
                    </td>
                    <td>
                        <div class="ident-k">Finalidade declarada (LGPD)</div>
                        <div class="ident-v">{{ $investigacao->finalidade_lgpd ?: 'Não declarada' }}</div>
                    </td>
                </tr>
                <tr>
                    <td>
                        <div class="ident-k">Caso aberto em</div>
                        <div class="ident-v">{{ optional($investigacao->created_at)->format('d/m/Y') ?: '—' }}</div>
                    </td>
                    <td>
                        <div class="ident-k">Emitido para</div>
                        <div class="ident-v">{{ $investigacao->user?->name ?: '—' }}</div>
                    </td>
                </tr>
            </table>
        </div>
    </div>

    <div class="card-slate" style="margin-bottom:14px;">
        @include('reports.partials._kpi-strip', ['compacto' => true, 'itens' => [
            ['label' => 'Documentos', 'valor' => $totais['documentos']],
            ['label' => 'Nós no quadro', 'valor' => count($rede['nos'] ?? [])],
            ['label' => 'Bens', 'valor' => $totais['bens']],
            ['label' => 'Processos', 'valor' => $totais['processos']],
            ['label' => 'Certidões', 'valor' => $totais['certidoes']],
            ['label' => 'Consultas', 'valor' => $totais['consultas']],
            ['label' => 'Correlações', 'valor' => $totais['correlacoes']],
            ['label' => 'Gasto (soma dos rateios)', 'valor' => \App\Support\Dinheiro::brl($totais['gasto'])],
        ]])
    </div>

    <div class="secao">
        <div class="secao-header">Quem foi investigado<span class="meta">{{ $totais['documentos'] }} documento(s)</span></div>
        <div class="secao-body">
            <table class="table">
                <thead>
                    <tr>
                        <th style="width:16px;">#</th>
                        <th style="width:96px;">Documento</th>
                        <th>Identificação</th>
                        <th style="width:34px;" class="center">Bens</th>
                        <th style="width:38px;" class="center">Proc.</th>
                        <th style="width:38px;" class="center">Cert.</th>
                        <th style="width:44px;" class="center">Consult.</th>
                        <th style="width:58px;" class="right">Ficha</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($fichas as $i => $ficha)
                        <tr>
                            <td class="mono">{{ $i + 1 }}</td>
                            <td class="mono">{{ $ficha['documento_formatado'] ?? $ficha['documento'] }}</td>
                            <td>
                                {{ $ficha['rotulo'] }}
                                @if($ficha['raiz'])
                                    <span class="badge" style="background-color:#1e4679;margin-left:4px;">Raiz</span>
                                @endif
                            </td>
                            <td class="center">{{ $ficha['totais']['bens'] ?? 0 }}</td>
                            <td class="center">{{ $ficha['totais']['processos'] ?? 0 }}</td>
                            <td class="center">{{ count($ficha['certidoes'] ?? []) }}</td>
                            <td class="center">{{ $ficha['totais']['consultas'] ?? 0 }}</td>
                            <td class="right small muted">{{ $ficha['peso'] === 'completa' ? 'B'.($i + 1) : 'resumida' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- A rede, em página inteira. Deitada quando o quadro é largo: o dompdf não troca a
         orientação da página, então quem gira é a imagem. --}}
    @if(!empty($grafo_imagem))
        @php
            // Área útil da página: 531px de largura (A4 menos as margens do layout) por ~660px de
            // altura descontando header e rodapé. Escolhe a menor razão para caber inteira — a
            // figura nunca sangra para uma segunda página, que a partiria no meio de um nó.
            $escalaGrafo = min(531 / max(1, $grafo_imagem['largura']), 660 / max(1, $grafo_imagem['altura']));
        @endphp
        <div class="secao" style="page-break-before:always;">
            <div class="secao-header">
                A rede do caso
                <span class="meta">{{ $grafo_imagem['nos'] }} nós · {{ $grafo_imagem['arestas'] }} vínculos{{ $grafo_imagem['deitado'] ? ' · vire a página' : '' }}</span>
            </div>
            <div class="secao-body center">
                <img src="{{ $grafo_imagem['data_uri'] }}"
                     width="{{ (int) round($grafo_imagem['largura'] * $escalaGrafo) }}"
                     height="{{ (int) round($grafo_imagem['altura'] * $escalaGrafo) }}">
                <div class="small muted" style="margin-top:4px;">
                    Arranjo salvo pelo próprio usuário em {{ optional($investigacao->updated_at)->format('d/m/Y H:i') ?: '—' }}.
                    A posição dos cards é decisão de leitura, não hierarquia.
                </div>
            </div>
        </div>
    @endif

    {{-- 🔴 LEITURA ASSISTIDA — bloco próprio, carimbado, fora das fichas e fora da proveniência.
         Não é fonte, não cita número que não esteja no acervo (a trava está em
         `LeituraAssistida::conferirNumeros()`), e toda hipótese carrega o que ela não afirma. --}}
    @if(!empty($leitura))
        <div class="secao" style="page-break-before:always;">
            <div class="secao-header">
                Leitura assistida do caso
                <span class="meta">gerada por IA · não é fonte</span>
            </div>
            <div class="secao-body">
                <div class="card-slate" style="margin-bottom:10px;">
                    <strong>Este bloco foi redigido por um modelo de linguagem</strong>
                    ({{ $leitura['modelo'] }}, em {{ $leitura['gerado_em'] }}) sobre os fatos que este
                    dossiê já reunia — sem consultar nenhuma origem e sem acrescentar dado.
                    <strong>Não é fonte, não é prova e não substitui as fichas.</strong> O que sustenta
                    afirmação é o Caderno B e a folha de proveniência; isto é leitura.
                    @if(!empty($leitura['recusados']))
                        <br>⚠️ A conferência automática recusou trecho(s) em
                        <strong>{{ implode(', ', $leitura['recusados']) }}</strong> por citarem número que
                        não está no acervo. O recusado não foi impresso.
                    @endif
                </div>

                @if(!empty($leitura['sumario']))
                    <div class="small muted" style="text-transform:uppercase;letter-spacing:.08em;margin:10px 0 3px;">Sumário executivo</div>
                    <p>{{ $leitura['sumario'] }}</p>
                @endif

                @if(!empty($leitura['rede']))
                    <div class="small muted" style="text-transform:uppercase;letter-spacing:.08em;margin:10px 0 3px;">A rede, em texto</div>
                    <p>{{ $leitura['rede'] }}</p>
                @endif

                @if(!empty($leitura['diligencia']))
                    <div class="small muted" style="text-transform:uppercase;letter-spacing:.08em;margin:10px 0 3px;">Próximos passos de diligência</div>
                    <table class="table">
                        <thead><tr><th style="width:38%;">Passo</th><th>Por quê</th></tr></thead>
                        <tbody>
                            @foreach($leitura['diligencia'] as $passo)
                                <tr><td>{{ $passo['passo'] }}</td><td>{{ $passo['porque'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif

                @if(!empty($leitura['hipoteses']))
                    <div class="small muted" style="text-transform:uppercase;letter-spacing:.08em;margin:10px 0 3px;">Hipóteses de trabalho</div>
                    @foreach($leitura['hipoteses'] as $hipotese)
                        <div style="margin-bottom:7px;">
                            <div style="font-weight:bold;">{{ $hipotese['hipotese'] }}</div>
                            <div class="small">{{ $hipotese['base'] }}</div>
                            <div class="small muted"><strong>O que não afirma:</strong> {{ $hipotese['nao_afirma'] }}</div>
                        </div>
                    @endforeach
                @endif
            </div>
        </div>
    @endif

    {{-- O mapa-índice entra no lugar da figura quando o quadro cresceu além do que a página lê.
         Ele não tem rótulo de propósito: diz a FORMA do caso e remete, pelo número, à ficha. --}}
    @if(!empty($grafo_mapa))
        @php
            $escalaMapa = min(531 / max(1, $grafo_mapa['largura']), 640 / max(1, $grafo_mapa['altura']));
        @endphp
        <div class="secao" style="page-break-before:always;">
            <div class="secao-header">
                Mapa do caso
                <span class="meta">{{ $grafo_mapa['nos'] }} nós · {{ $grafo_mapa['arestas'] }} vínculos{{ $grafo_mapa['deitado'] ? ' · vire a página' : '' }}</span>
            </div>
            <div class="secao-body center">
                <img src="{{ $grafo_mapa['data_uri'] }}"
                     width="{{ (int) round($grafo_mapa['largura'] * $escalaMapa) }}"
                     height="{{ (int) round($grafo_mapa['altura'] * $escalaMapa) }}">
                <div class="small muted" style="margin-top:4px; text-align:left;">
                    <strong>Este mapa não se lê — ele localiza.</strong> O quadro tem
                    {{ $grafo_mapa['nos'] }} nós e, impresso inteiro nesta página, o nome de cada card sairia
                    com {{ $grafo_corpo_pt ?: '—' }} pt: ilegível. Cada bolha numerada é um documento e leva
                    à ficha de mesmo número no Caderno B, onde a rede dele aparece em escala de leitura.
                    A cor do card é a natureza do nó (raiz, empresa, pessoa, bem, cadastro, grupo).
                    Arranjo salvo pelo próprio usuário em {{ optional($investigacao->updated_at)->format('d/m/Y H:i') ?: '—' }};
                    a posição é decisão de leitura, não hierarquia.
                </div>
            </div>
        </div>
    @endif

    {{-- 🔴 A figura mostra QUE existe ligação; só a tabela diz COM QUE CONFIANÇA e POR QUAL FONTE.
         Num dossiê de execução é a segunda que decide petição.

         Agrupada por origem: uma linha por aresta era, no caso 20, cinco páginas de
         "Telefone associado · Indício · Fonte investigativa" repetido. Ver `legendaDasArestas()`. --}}
    @if(!empty($arestas))
        <div class="secao" style="page-break-before:always;">
            <div class="secao-header">
                Legenda da rede — o que cada linha afirma
                <span class="meta">{{ collect($arestas)->sum('total') }} vínculos · {{ count($arestas) }} origens</span>
            </div>
            <div class="secao-body">
                @foreach($arestas as $origem)
                    <div style="margin-bottom:9px;">
                        <div style="font-weight:bold;">
                            {{ $origem['de'] }}
                            <span class="small muted">— {{ $origem['total'] }} vínculo(s)</span>
                        </div>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th style="width:19%;">Vínculo</th>
                                    <th style="width:12%;">Confiança</th>
                                    <th style="width:19%;">Fonte</th>
                                    <th>Para</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($origem['grupos'] as $grupo)
                                    <tr>
                                        <td>
                                            {{ $grupo['vinculo'] }}
                                            @if($grupo['quantos'] > 1)
                                                <span class="small muted">× {{ $grupo['quantos'] }}</span>
                                            @endif
                                            @if($grupo['desde'])
                                                <div class="small muted">desde {{ $grupo['desde'] }}</div>
                                            @endif
                                        </td>
                                        <td>{{ $grupo['confianca'] }}</td>
                                        <td class="small">{{ $grupo['fonte'] }}</td>
                                        <td class="small">{{ implode(' · ', $grupo['itens']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- 🔴 A CRONOLOGIA — a peça que não existe em nenhuma outra tela do produto. Bem, sociedade,
         processo e certidão vivem cada um na sua lista; a pergunta que fecha diligência é o que
         aconteceu e em que ordem. Fato e descoberta ficam em colunas distintas de propósito: data
         de consulta impressa como data de aquisição é o erro que um dossiê não pode cometer. --}}
    @if(!empty($cronologia))
        <div class="secao" style="page-break-before:always;">
            <div class="secao-header">
                Cronologia do caso
                <span class="meta">{{ count($cronologia) }} evento(s) datado(s)</span>
            </div>
            <div class="secao-body">
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width:62px;">Quando</th>
                            <th style="width:58px;">Natureza</th>
                            <th style="width:30%;">O que</th>
                            <th>Detalhe</th>
                            <th style="width:22%;">Documento</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($cronologia as $evento)
                            <tr>
                                <td class="mono">{{ $evento['quando'] }}</td>
                                <td class="small">
                                    @if($evento['natureza'] === 'fato')
                                        <span class="badge" style="background-color:#1e4679;">Fato</span>
                                    @else
                                        <span class="badge" style="background-color:#64748b;">Descoberta</span>
                                    @endif
                                </td>
                                <td>{{ $evento['titulo'] }}</td>
                                <td class="small">{{ \Illuminate\Support\Str::limit((string) $evento['detalhe'], 160) }}</td>
                                <td class="small">
                                    {{ $evento['documento'] }}
                                    @if($evento['ficha'])<span class="muted"> · B{{ $evento['ficha'] }}</span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="small muted" style="margin-top:4px;">
                    <strong>Fato</strong> é quando a coisa aconteceu no mundo (entrada na sociedade,
                    distribuição do processo, emissão da certidão). <strong>Descoberta</strong> é quando
                    esta conta soube — data de consulta nunca é data de aquisição. Só entra o que a
                    origem publicou com data; ausência aqui é ausência de data, não de fato.
                </div>
            </div>
        </div>
    @endif

    {{-- 🔴 §8 do Caderno A. "Não procuramos" NUNCA é "não achamos" — e a única forma de não dizer
         a segunda por omissão é declarar a cobertura no mesmo documento que traz o resultado. --}}
    @php $comCobertura = collect($fichas)->filter(fn ($f) => !empty($f['cobertura']['fontes'])); @endphp
    @if($comCobertura->isNotEmpty())
        <div class="secao" style="page-break-before:always;">
            <div class="secao-header">O que este levantamento NÃO alcança<span class="meta">cobertura declarada</span></div>
            <div class="secao-body">
                <div class="card-slate" style="margin-bottom:10px;">
                    Abaixo, por documento, as bases de busca patrimonial que
                    <strong>não foram consultadas</strong> nesta investigação. Uma base que não rodou não produziu
                    resultado negativo: ela não produziu resultado nenhum.
                    <strong>Ausência aqui não é prova de inexistência de bem.</strong>
                </div>
                @foreach($comCobertura as $ficha)
                    @php
                        $naoRodou = collect($ficha['cobertura']['fontes'])->reject(fn ($f) => $f['ja_consultada'] ?? false);
                        $rodou = collect($ficha['cobertura']['fontes'])->filter(fn ($f) => $f['ja_consultada'] ?? false);
                    @endphp
                    <div style="margin-bottom:9px;">
                        <div style="font-weight:bold;">
                            B{{ $ficha['numero'] }} · {{ $ficha['rotulo'] }}
                            <span class="small muted">— {{ $rodou->count() }} consultada(s), {{ $naoRodou->count() }} não consultada(s)</span>
                        </div>
                        @if($naoRodou->isNotEmpty())
                            <table class="table">
                                <thead><tr><th style="width:38%;">Base não consultada</th><th>O que ela responderia</th><th style="width:70px;" class="right">Preço</th></tr></thead>
                                <tbody>
                                    @foreach($naoRodou as $fonte)
                                        <tr>
                                            <td>{{ $fonte['nome'] ?? $fonte['chave'] ?? '—' }}</td>
                                            <td class="small">{{ $fonte['descricao'] ?? $fonte['resumo'] ?? '—' }}</td>
                                            <td class="right mono">{{ isset($fonte['preco']) ? \App\Support\Dinheiro::brl((float) $fonte['preco']) : '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                        @if($rodou->isNotEmpty())
                            <div class="small muted">
                                <strong>Consultadas:</strong>
                                {{ $rodou->map(fn ($f) => ($f['nome'] ?? $f['chave']).(!empty($f['consultado_em']) ? ' ('.\Carbon\Carbon::parse($f['consultado_em'])->format('d/m/Y').')' : ''))->implode(' · ') }}
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- 🔴 §9 do Caderno A. Toda consulta que sustenta o dossiê, SEM TETO: proveniência com corte
         é amostra, não proveniência. O custo é rateio do lote — ver `gastoPorDocumento()`. --}}
    @php $comProveniencia = collect($fichas)->filter(fn ($f) => !empty($f['proveniencia'])); @endphp
    @if($comProveniencia->isNotEmpty())
        <div class="secao" style="page-break-before:always;">
            <div class="secao-header">
                Folha de proveniência
                <span class="meta">{{ $comProveniencia->sum(fn ($f) => count($f['proveniencia'])) }} execução(ões)</span>
            </div>
            <div class="secao-body">
                @foreach($comProveniencia as $ficha)
                    <div style="margin-bottom:9px;">
                        <div style="font-weight:bold;">
                            B{{ $ficha['numero'] }} · {{ $ficha['rotulo'] }}
                            <span class="small muted">— {{ count($ficha['proveniencia']) }} execução(ões)</span>
                        </div>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th style="width:74px;">Quando</th>
                                    <th style="width:76px;">Protocolo</th>
                                    <th>Fontes do pedido</th>
                                    <th style="width:58px;">Situação</th>
                                    <th style="width:64px;" class="right">Custo</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($ficha['proveniencia'] as $linha)
                                    <tr>
                                        <td class="mono small">{{ $linha['consultado_em'] ? \Carbon\Carbon::parse($linha['consultado_em'])->format('d/m/Y H:i') : '—' }}</td>
                                        <td class="mono small">{{ $linha['protocolo'] }}</td>
                                        <td class="small">{{ $linha['fontes'] ? implode(' · ', $linha['fontes']) : '—' }}</td>
                                        {{-- 🔴 Execução que FALHOU é uma terceira categoria: não é
                                             achado e não é "não procuramos". A origem foi procurada
                                             e não respondeu — e quem lê precisa saber disso para
                                             decidir se manda de novo. --}}
                                        <td class="small">
                                            {{ $linha['status'] }}
                                            @if($linha['erro'])
                                                <div class="muted">{{ \Illuminate\Support\Str::limit((string) $linha['erro'], 90) }}</div>
                                            @endif
                                        </td>
                                        <td class="right mono small">
                                            {{ \App\Support\Dinheiro::brl($linha['custo']) }}{{ $linha['rateado'] ? '*' : '' }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endforeach
                <div class="small muted" style="margin-top:4px;">
                    O custo é <strong>rateio do lote</strong>: o sistema grava o débito por pedido, não
                    por fonte, e um pedido pode cobrir vários alvos. <strong>*</strong> marca a linha
                    dividida entre mais de um alvo — nela o valor é aproximado. Estorno não está
                    descontado aqui; o total do caso, na capa, já considera o ledger.
                </div>
            </div>
        </div>
    @endif

    {{-- ══ CADERNO B ══ --}}

    @foreach($fichas as $i => $ficha)
        @include('reports.dossie-investigacao._ficha', ['ficha' => $ficha, 'numero' => $i + 1])
    @endforeach

    {{-- ══ CADERNO C ══
         🔴 O manifesto é a cadeia de custódia. O hash prova que o anexo é byte a byte o que esta
         conta arquivou — não que o cartório o emitiu. Quem prova origem é o código de controle. --}}
    @if(!empty($anexos))
        <div class="secao" style="page-break-before:always;">
            <div class="secao-header">
                Caderno C · Índice de anexos
                <span class="meta">{{ count($anexos) }} anexo(s) · SHA-256</span>
            </div>
            <div class="secao-body">
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width:38px;">#</th>
                            <th style="width:30%;">Anexo</th>
                            <th>Origem</th>
                            <th style="width:52px;" class="right">Tamanho</th>
                            <th style="width:31%;">SHA-256</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($anexos as $anexo)
                            <tr>
                                <td class="mono">{{ $anexo['numero'] }}</td>
                                <td>
                                    {{ $anexo['titulo'] }}
                                    @if($anexo['documento'])
                                        <div class="small muted">{{ $anexo['documento'] }}@if($anexo['ficha']) · B{{ $anexo['ficha'] }}@endif</div>
                                    @endif
                                </td>
                                <td class="small">{{ $anexo['origem'] }}</td>
                                <td class="right mono small">
                                    {{ $anexo['existe'] ? number_format($anexo['bytes'] / 1024, 0, ',', '.').' KB' : '—' }}
                                </td>
                                <td class="mono" style="font-size:6.4pt;word-break:break-all;">
                                    @if($anexo['sha256'])
                                        {{ $anexo['sha256'] }}
                                    @else
                                        <span class="muted">ausente — o arquivo não está mais no acervo</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="small muted" style="margin-top:4px;">
                    Os arquivos originais acompanham este dossiê no pacote <strong>.zip</strong>, na pasta
                    <span class="mono">anexos/</span>, junto do <span class="mono">manifesto.json</span> com
                    estes mesmos hashes. <strong>O SHA-256 prova integridade a partir deste acervo</strong> —
                    que o anexo é byte a byte o que foi arquivado no dia da consulta. Ele não prova a
                    autenticidade na origem: isso é o código de controle da certidão, impresso na ficha.
                </div>
            </div>
        </div>
    @endif

@endsection
