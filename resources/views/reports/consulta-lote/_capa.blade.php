{{-- Capa documental: identifica o alvo, a responsabilidade e o alcance da pesquisa. --}}
@php
    $alvosCapa = collect($resultados ?? []);
    $primeiro = $alvosCapa->first();
    $escopoCapa = $capa['escopo'] ?? [];
@endphp
<div class="consulta-capa">
    <div class="capa-eyebrow">Pesquisa documental · Relatório #{{ $lote->id }}</div>
    <h1 class="capa-titulo">Relatório de<br>pesquisa documental</h1>
    <div class="capa-label">{{ $alvosCapa->count() === 1 ? 'Pessoa ou empresa consultada' : 'Abrangência documental' }}</div>
    @if($alvosCapa->count() === 1 && $primeiro)
        <div class="capa-assunto">{{ $primeiro['razao_social'] ?: 'Documento consultado' }}</div>
        <div class="capa-documento mono">{{ ($primeiro['is_cpf'] ?? false) ? 'CPF' : 'CNPJ' }} {{ $primeiro['documento'] }}</div>
    @else
        <div class="capa-assunto">{{ $alvosCapa->count() }} documentos incluídos na pesquisa</div>
        <div class="capa-subtexto">Identificação e resultados individuais nas páginas seguintes.</div>
    @endif
    <table class="capa-meta">
        <tr>
            <td colspan="2"><div class="capa-label">Responsável pela emissão</div><div class="capa-valor">{{ $emitente }}</div></td>
        </tr>
        @if(!empty($capa['cliente']))
            <tr><td colspan="2"><div class="capa-label">Cliente vinculado</div><div class="capa-valor">{{ $capa['cliente'] }}</div></td></tr>
        @endif
        <tr>
            <td><div class="capa-label">Data da consulta</div><div class="capa-valor">{{ $capa['periodo_consulta'] ?? 'Sem data de consulta registrada' }}</div></td>
            <td><div class="capa-label">Emissão do relatório</div><div class="capa-valor">{{ $gerado_em }}</div></td>
        </tr>
    </table>
    <div class="capa-escopo">
        <div class="capa-escopo-titulo">Alcance da pesquisa</div>
        @forelse($escopoCapa as $tema => $fontesTema)
            <div class="capa-escopo-grupo">
                <div class="capa-tema">{{ $tema }}</div>
                <div class="capa-fontes">{{ implode(' · ', array_slice($fontesTema, 0, 3)) }}@if(count($fontesTema) > 3) · e mais {{ count($fontesTema) - 3 }} fontes detalhadas no relatório
                    @endif
                </div>
            </div>
        @empty
            <div class="capa-fontes">Escopo por fonte não disponível neste registro.</div>
        @endforelse
        <div class="capa-subtexto">A situação e a abrangência de cada fonte estão descritas nos resultados.</div>
    </div>
    <div class="capa-nota">Resultados por fonte, abrangência das consultas e acesso aos comprovantes reunidos neste relatório.</div>
    <div class="capa-restrito">Documento de uso restrito.</div>
</div>
