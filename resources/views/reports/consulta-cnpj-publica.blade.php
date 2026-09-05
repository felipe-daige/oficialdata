@extends('reports.layout')

@section('titulo', 'Consulta CNPJ '.$cnpjFormatado)
@section('rodape_hash', $hashDoc)

@section('meta')
    <div>Origem: Receita Federal (dados abertos) via minhareceita.org</div>
    <div>Emitido em: {{ $emitidoEm }}</div>
@endsection

@php
    $endereco = $dados['endereco'] ?? [];
    $cnaes = collect($dados['cnaes'] ?? []);
    $qsa = collect($dados['qsa'] ?? []);
    $historico = collect($dados['regime_tributario_historico'] ?? [])->sortByDesc('ano');
    $dataBr = function (?string $iso) {
        if (! $iso) {
            return '—';
        }
        try {
            return \Illuminate\Support\Carbon::parse($iso)->format('d/m/Y');
        } catch (\Throwable) {
            return $iso;
        }
    };
    $logradouro = trim(implode(' ', array_filter([
        $endereco['tipo_logradouro'] ?? null,
        $endereco['logradouro'] ?? null,
        $endereco['numero'] ?? null,
    ])));
@endphp

@section('conteudo')
    <div class="secao">
        <div class="secao-header">
            Identificação
            <span class="meta">{{ ($dados['matriz_filial'] ?? '') === 'matriz' ? 'Matriz' : 'Filial' }}</span>
        </div>
        <div class="secao-body">
            <div class="card-slate">
                <table class="ident">
                    <tr>
                        <td>
                            <div class="ident-k">Razão social</div>
                            <div class="ident-v">{{ $dados['razao_social'] ?: '—' }}</div>
                        </td>
                        <td>
                            <div class="ident-k">CNPJ</div>
                            <div class="ident-v mono">{{ $cnpjFormatado }}</div>
                        </td>
                    </tr>
                    <tr>
                        <td>
                            <div class="ident-k">Nome fantasia</div>
                            <div class="ident-v">{{ $dados['nome_fantasia'] ?: '—' }}</div>
                        </td>
                        <td>
                            <div class="ident-k">Situação cadastral</div>
                            <div class="ident-v">
                                <span class="badge" style="background-color:{{ ($dados['ativa'] ?? false) ? '#047857' : '#b45309' }};">
                                    {{ $dados['situacao_cadastral'] ?: 'Não informada' }}
                                </span>
                            </div>
                        </td>
                    </tr>
                </table>
            </div>

            <table class="table" style="margin-top:8px;">
                <tr><td class="muted" style="width:170px;">Natureza jurídica</td><td>{{ $dados['natureza_juridica'] ?: '—' }}</td></tr>
                <tr><td class="muted">Porte</td><td>{{ $dados['porte'] ?: '—' }}</td></tr>
                <tr><td class="muted">Capital social</td><td>{{ $dados['capital_social'] !== null ? \App\Support\Dinheiro::brl((float) $dados['capital_social']) : '—' }}</td></tr>
                <tr><td class="muted">Início da atividade</td><td>{{ $dataBr($dados['data_inicio_atividade'] ?? null) }}</td></tr>
                @if($dados['motivo_situacao_cadastral'] ?? null)
                    <tr><td class="muted">Motivo da situação</td><td>{{ $dados['motivo_situacao_cadastral'] }}</td></tr>
                @endif
            </table>
        </div>
    </div>

    <div class="secao">
        <div class="secao-header">Endereço e contato</div>
        <div class="secao-body">
            <table class="table">
                <tr><td class="muted" style="width:170px;">Logradouro</td><td>{{ $logradouro ?: '—' }}</td></tr>
                <tr><td class="muted">Complemento</td><td>{{ $endereco['complemento'] ?: '—' }}</td></tr>
                <tr><td class="muted">Bairro</td><td>{{ $endereco['bairro'] ?: '—' }}</td></tr>
                <tr><td class="muted">Município / UF</td><td>{{ ($endereco['municipio'] ?: '—').' / '.($endereco['uf'] ?: '—') }}</td></tr>
                <tr><td class="muted">CEP</td><td class="mono">{{ $endereco['cep'] ?: '—' }}</td></tr>
                <tr><td class="muted">Telefone</td><td class="mono">{{ implode(' · ', array_filter([$dados['telefone_1'] ?? null, $dados['telefone_2'] ?? null])) ?: '—' }}</td></tr>
            </table>
        </div>
    </div>

    <div class="secao">
        <div class="secao-header">
            Tributação
            <span class="meta">{{ $dados['regime_tributario'] ?: 'Não informado' }}</span>
        </div>
        <div class="secao-body">
            <table class="table">
                <tr><td class="muted" style="width:170px;">Optante pelo Simples</td><td>{{ ($dados['simples_nacional'] ?? false) ? 'Sim' : 'Não' }}</td></tr>
                <tr><td class="muted">Opção pelo Simples em</td><td>{{ $dataBr($dados['data_opcao_simples'] ?? null) }}</td></tr>
                <tr><td class="muted">Exclusão do Simples em</td><td>{{ $dataBr($dados['data_exclusao_simples'] ?? null) }}</td></tr>
                <tr><td class="muted">MEI</td><td>{{ ($dados['mei'] ?? false) ? 'Sim' : 'Não' }}</td></tr>
            </table>

            @if($historico->isNotEmpty())
                <table class="table" style="margin-top:8px;">
                    <thead>
                        <tr><th style="width:60px;">Ano</th><th>Forma de tributação publicada pela RFB</th></tr>
                    </thead>
                    <tbody>
                        @foreach($historico as $linha)
                            <tr><td class="mono">{{ $linha['ano'] }}</td><td>{{ $linha['forma'] ?: '—' }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>

    <div class="secao">
        <div class="secao-header">
            Atividades econômicas
            <span class="meta">{{ $cnaes->count() }} CNAE(s)</span>
        </div>
        <div class="secao-body">
            @if($cnaes->isEmpty())
                <div class="muted">A Receita Federal não informa CNAE para este CNPJ.</div>
            @else
                <table class="table">
                    <thead>
                        <tr><th style="width:70px;">Código</th><th>Descrição</th><th class="center" style="width:60px;">Tipo</th></tr>
                    </thead>
                    <tbody>
                        @foreach($cnaes as $cnae)
                            <tr>
                                <td class="mono">{{ $cnae['codigo'] }}</td>
                                <td>{{ $cnae['descricao'] }}</td>
                                <td class="center">{{ ($cnae['principal'] ?? false) ? 'Principal' : 'Secundário' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>

    <div class="secao">
        <div class="secao-header">
            Quadro societário
            <span class="meta">{{ $qsa->count() }} registro(s)</span>
        </div>
        <div class="secao-body">
            @if($qsa->isEmpty())
                <div class="muted">
                    A Receita Federal não publica quadro societário para este CNPJ. É o caso normal de
                    empresário individual e MEI, onde não existe sócio a declarar.
                </div>
            @else
                <table class="table">
                    <thead>
                        <tr><th>Nome</th><th style="width:140px;">Qualificação</th><th style="width:70px;">Entrada</th></tr>
                    </thead>
                    <tbody>
                        @foreach($qsa as $socio)
                            <tr>
                                <td>{{ $socio['nome'] ?: '—' }}</td>
                                <td>{{ $socio['qualificacao'] ?: '—' }}</td>
                                <td class="mono">{{ $dataBr($socio['data_entrada'] ?? null) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>

    <div class="secao">
        <div class="secao-header">De onde vem e o que não cobre</div>
        <div class="secao-body">
            <div class="small muted">
                Origem: dados abertos da Receita Federal, servidos por minhareceita.org. A RFB republica
                a base uma vez por mês — um CNPJ aberto ou alterado nos últimos dias pode ainda não constar.
                <br><br>
                <strong>Este documento não é certidão</strong> e não substitui CND federal, estadual,
                municipal, FGTS ou CNDT. Não lista as filiais do mesmo CNPJ raiz (a base aberta é
                consultada por estabelecimento), não traz CPF de sócio e não contém inscrição estadual
                ou municipal — nenhuma das duas está no cadastro federal.
            </div>
        </div>
    </div>
@endsection
