{{--
    Sistema do admin novo (docs/produtos/admin/README.md). Coluna: Auditoria e Bases locais. Lado:
    Outros, cada linha abre a gaveta do recurso. As gavetas dos recursos são montadas só quando
    pedidas (?gaveta=), então a linha é link com data-abrir: com a gaveta na página o admin.js abre,
    sem ela o navegador segue o endereço. Os formulários postam nas rotas das telas antigas com
    _gaveta, e o controller de lá devolve para cá.
--}}
@extends('admin.layout')

@use('App\Support\Dinheiro')
@use('App\Support\HoraBr')

@section('titulo', 'Sistema')
@section('subtitulo', 'O que roda por baixo')

@push('estilos')
    <link rel="stylesheet" href="/css/admin-sistema.css?v={{ filemtime(public_path('css/admin-sistema.css')) }}">
@endpush

@php
    // "hoje 20:12", "ontem 11:05" ou a data: a trilha recente se lê pelo dia, no relógio de quem lê.
    $quando = function ($data) {
        if (! $data) {
            return null;
        }
        $instante = \Carbon\CarbonImmutable::instance($data)->setTimezone(HoraBr::FUSO);
        $hoje = \Carbon\CarbonImmutable::now(HoraBr::FUSO)->startOfDay();

        return match (true) {
            $instante->gte($hoje) => 'hoje '.$instante->format('H:i'),
            $instante->gte($hoje->subDay()) => 'ontem '.$instante->format('H:i'),
            default => $instante->format('d/m/Y H:i'),
        };
    };
    // Estado da base em uma palavra. Carga correndo ou pedida vence o resto: é o que muda a seguir.
    $estadoBase = fn (array $base) => match (true) {
        (bool) $base['em_andamento'] => ['Carregando', 'az'],
        ! empty($base['pedido']) => ['Pedida', 'az'],
        (bool) ($base['ultima']?->erro ?? null) => ['Falhou', 'rs'],
        (bool) $base['desatualizada'] => ['Versão nova', 'at'],
        (bool) $base['versao'] => ['Em dia', 'ok'],
        default => ['Nunca carregada', 'ci'],
    };
    $plural = fn (int $n, string $um, string $varios) => $n.' '.($n === 1 ? $um : $varios);
    $outros = [
        ['armazenamento', 'Armazenamento', 'doc', $disco['disponivel'] ? $disco['usado_formatado'].' de '.$disco['total_formatado'].' usados' : 'Medição do disco indisponível'],
        ['clara', 'Uso da Clara', 'balao', 'Conversas e custo por cliente'],
        ['novidades', 'Novidades', 'estrela', $novidadesPublicadas === 0 ? 'Nenhuma publicada' : $plural($novidadesPublicadas, 'publicada', 'publicadas')],
        ['rotulos', 'Rótulos processuais', 'tarefa', $rotulosPendentes === 0 ? 'Nomes das movimentações, nada na fila' : $plural($rotulosPendentes, 'aguarda classificação', 'aguardam classificação')],
        ['mapas', 'Mapas e geolocalização', 'predio', Dinheiro::brl($custoMapas).' neste mês, '.($tetoMapas > 0 ? 'teto de '.Dinheiro::brl($tetoMapas) : 'sem teto')],
        ['cadastro', 'Cadastro', 'equipe', $opcoesCadastro === 0 ? 'Formulário no padrão do código' : $plural($opcoesCadastro, 'opção ativa no formulário', 'opções ativas no formulário')],
        ['saude-fontes', 'Saúde das fontes', 'alerta', $fontesAMao->isEmpty() ? 'Todas no controle automático' : $plural($fontesAMao->count(), 'fonte com ajuste manual', 'fontes com ajuste manual')],
    ];
@endphp

@section('conteudo')
    <div class="grade">
        <div class="col">
            <section class="bloco" aria-labelledby="sistema-auditoria-titulo">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'escudo', 'tamanho' => 20])</span>
                    <h2 id="sistema-auditoria-titulo">Auditoria</h2>
                    <a class="ac" href="{{ route('app.admin.sistema', ['gaveta' => 'auditoria']) }}" data-abrir="auditoria">Ver tudo</a>
                </div>
                @forelse ($auditoriaRecente as $log)
                    <div class="ln">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'escudo', 'tamanho' => 20])</span>
                        <div class="tx">
                            <span class="dd">{{ $log->acao_label }}</span>
                            <span class="rt">{{ implode(', ', array_filter([$log->alvo?->name, $quando($log->created_at), $log->admin ? 'por '.$log->admin->name : null])) }}</span>
                        </div>
                    </div>
                @empty
                    <p class="vazio">Nenhuma ação de admin registrada.</p>
                @endforelse
            </section>

            <section class="bloco" aria-labelledby="sistema-bases-titulo">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'lista', 'tamanho' => 20])</span>
                    <h2 id="sistema-bases-titulo">Bases locais</h2>
                </div>
                @if ($bases === null)
                    <p class="vazio">Não foi possível ler as bases locais agora.</p>
                @else
                    @forelse ($bases as $base)
                        @php [$estado, $tom] = $estadoBase($base); @endphp
                        <div class="ln">
                            <span class="ic">@include('admin.partials.icone', ['nome' => 'doc', 'tamanho' => 20])</span>
                            <div class="tx">
                                <span class="dd">{{ $base['rotulo'] }}</span>
                                <span class="rt">{{ $base['publicada']?->terminada_em ? 'Atualizada em '.$base['publicada']->terminada_em->format('d/m/Y') : 'Nunca carregada' }}</span>
                            </div>
                            <span class="chip adm-chip-texto {{ $tom }}">{{ $estado }}</span>
                            <button type="button" class="ac" data-abrir="base-{{ $base['chave'] }}" aria-label="Atualizar {{ $base['rotulo'] }}">Atualizar</button>
                        </div>
                    @empty
                        <p class="vazio">Nenhuma base local registrada.</p>
                    @endforelse
                @endif
            </section>
        </div>

        <aside class="lado">
            <section class="bloco" aria-labelledby="sistema-outros-titulo">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'tela', 'tamanho' => 20])</span>
                    <h2 id="sistema-outros-titulo">Outros</h2>
                </div>
                @foreach ($outros as [$gaveta, $rotulo, $icone, $resumo])
                    <a class="ln ln-botao" href="{{ route('app.admin.sistema', ['gaveta' => $gaveta]) }}" data-abrir="{{ $gaveta }}">
                        <span class="ic">@include('admin.partials.icone', ['nome' => $icone, 'tamanho' => 20])</span>
                        <span class="tx"><span class="dd">{{ $rotulo }}</span><span class="rt">{{ $resumo }}</span></span>
                        @include('admin.partials.icone', ['nome' => 'seta', 'tamanho' => 18])
                    </a>
                @endforeach
            </section>
        </aside>
    </div>
@endsection

@push('gavetas')
    @php
        // O que o formulário que voltou com erro digitou só volta na gaveta dele.
        $velho = fn (string $gaveta, string $campo, $padrao = null) => old('_gaveta') === $gaveta ? old($campo, $padrao) : $padrao;
    @endphp
    @include('admin.sistema.bases')
    @includeWhen($auditoria, 'admin.sistema.auditoria')
    @includeWhen($armazenamentoDados, 'admin.sistema.armazenamento')
    @includeWhen($clara, 'admin.sistema.clara')
    @includeWhen($claraPedidos, 'admin.sistema.clara-pedidos')
    @includeWhen($conversa, 'admin.sistema.conversa')
    @includeWhen($novidades, 'admin.sistema.novidades')
    @includeWhen($novidade, 'admin.sistema.novidade')
    @includeWhen($rotulos, 'admin.sistema.rotulos')
    @includeWhen($mapasDados, 'admin.sistema.mapas')
    @includeWhen($cadastro, 'admin.sistema.cadastro')
    @includeWhen($saude, 'admin.sistema.saude-fontes')
@endpush
