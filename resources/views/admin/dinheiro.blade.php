@extends('admin.layout')

@use('App\Support\Dinheiro')
@use('App\Support\HoraBr')
@use('App\Services\Admin\AuditoriaReceitaService')

@section('titulo', 'Dinheiro')
@section('subtitulo', $mes)

@section('conteudo')
    <section class="bloco adm-resumo" aria-label="Números do mês">
        <div class="nums">
            <div><span class="rt">Entrou no Mês</span><span class="big">{{ Dinheiro::brl($entradas['planos'] + $entradas['depositos']) }}</span></div>
            <div><span class="rt">Assinaturas Pagantes</span><span class="big">{{ $mrr['contagem_pagante'] }}</span></div>
            <div><span class="rt">Gasto com Provedores no Mês</span><span class="big">{{ Dinheiro::brl($gasto) }}</span></div>
            <div><span class="rt">Saldo Parado nos Clientes</span><span class="big">{{ Dinheiro::brl($saldo) }}</span></div>
        </div>
    </section>
    <div class="grade">
        <div class="col">
            <section class="bloco">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'equipe'])</span>
                    <h2>Assinaturas</h2>
                    <button class="odBotao" data-abrir="assinaturas">Ver Todas</button>
                </div>
                @forelse (array_slice($mrr['grupos'][AuditoriaReceitaService::CLASSE_CLIENTE]['linhas'], 0, 8) as $assinatura)
                    <div class="ln">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'predio'])</span>
                        <div class="tx">
                            <span class="dd">{{ $assinatura['nome'] }}</span>
                            <span class="rt">{{ $assinatura['plano'] }}, {{ Dinheiro::brl($assinatura['valor']) }} por mês</span>
                        </div>
                        <span class="adm-selo"><span class="chip ok">Em Dia</span></span>
                        <a class="odBotao" href="{{ route('app.admin.cliente', $assinatura['user_id']) }}">Abrir Ficha</a>
                    </div>
                @empty
                    <p class="vazio">Nenhuma assinatura pagante ativa.</p>
                @endforelse
                <div class="ln">
                    <div class="tx"><span class="rt">Receita Mensal Recorrente</span><span class="dd">{{ Dinheiro::brl($mrr['total']) }}</span></div>
                    <a class="odBotao" href="{{ route('app.admin.dinheiro', ['gaveta' => 'analytics']) }}">Ver Analytics</a>
                </div>
            </section>

            <section class="bloco">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'doc'])</span>
                    <h2>Notas Fiscais</h2>
                    <a class="odBotao" href="{{ route('app.admin.dinheiro', ['gaveta' => 'notas-fiscais']) }}">Ver Todas</a>
                </div>
                @forelse ($pagamentos as $pagamento)
                    @include('admin.partials.nota-pagamento')
                @empty
                    <p class="vazio">Nenhum pagamento aprovado no Asaas.</p>
                @endforelse
            </section>
        </div>
        <aside class="lado">
            <section class="bloco">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'carteira'])</span>
                    <h2>Caixa dos Provedores</h2>
                </div>
                @foreach (['provedores' => 'Conferir', 'mensalidades' => 'Pagar', 'posPago' => 'Acertar'] as $tipo => $acao)
                    @foreach ($caixa[$tipo] as $provedor)
                        <div class="ln">
                            <div class="tx">
                                <span class="dd">{{ $provedor['rotulo'] }}</span>
                                <span class="rt">
                                    @if ($tipo === 'provedores')
                                        {{ $provedor['saldo'] === null ? 'Saldo a Conferir' : ($provedor['origem'] === 'lido' ? 'Saldo do Portal' : 'Saldo Estimado') }}
                                    @elseif ($tipo === 'mensalidades')
                                        Mensalidade, {{ str_replace('_', ' ', $provedor['estado']) }}
                                    @else
                                        Pós-pago, Consumo Local do Mês
                                    @endif
                                </span>
                            </div>
                            @if ($tipo === 'provedores' && $provedor['saldo'] !== null)
                                <strong>{{ Dinheiro::brl($provedor['saldo']) }}</strong>
                            @elseif ($tipo === 'mensalidades' && $provedor['valido_ate'])
                                <div><span class="rt">Até</span><strong>{{ $provedor['valido_ate']->format('d/m/Y') }}</strong></div>
                            @elseif ($tipo === 'posPago')
                                <strong>{{ Dinheiro::brl($provedor['atual']['ledger_total']) }}</strong>
                            @endif
                            <button class="odBotao" data-abrir="caixa-{{ $tipo }}-{{ $provedor['provedor'] }}">{{ $acao }}</button>
                        </div>
                    @endforeach
                @endforeach
                <div class="ln">
                    <button class="odBotao" data-abrir="custo-provedor">Lançar Custo</button>
                    <a class="odBotao" href="{{ route('app.admin.dinheiro', ['gaveta' => 'custos']) }}">Custos e Margens</a>
                </div>
            </section>
        </aside>
    </div>
@endsection

@push('gavetas')
    @includeWhen($receita, 'admin.partials.receita')
    @component('admin.partials.gaveta', ['id' => 'assinaturas', 'titulo' => 'Assinaturas', 'icone' => 'equipe', 'larga' => true])
        @foreach ($mrr['grupos'] as $grupo)
            <section class="bloco">
                <div class="bt"><h2>{{ $grupo['rotulo'] }} ({{ count($grupo['linhas']) }})</h2></div>
                @forelse ($grupo['linhas'] as $assinatura)
                    <article class="adm-item">
                        <h3>{{ $assinatura['nome'] }}</h3>
                        <p class="rt">{{ $assinatura['plano'] }}, {{ Dinheiro::brl($assinatura['valor']) }} por mês, {{ $assinatura['ciclo'] }}</p>
                        @if ($assinatura['motivo']) <p>{{ $assinatura['motivo'] }}</p> @endif
                        @foreach ($assinatura['sinais'] as $sinal)
                            <p class="rt">{{ str_replace([" \u{00B7} ", "\u{2014}"], [', ', ','], $sinal) }}</p>
                        @endforeach
                        @if ($assinatura['user_id'])
                            <a class="odBotao" href="{{ route('app.admin.cliente', $assinatura['user_id']) }}">Abrir Ficha</a>
                        @endif
                    </article>
                @empty
                    <p class="vazio">Nenhuma assinatura neste grupo.</p>
                @endforelse
            </section>
        @endforeach
    @endcomponent
    @if ($analytics)
        @include('admin.partials.dinheiro-analytics')
    @endif
    @if ($notas)
        @include('admin.partials.notas-fiscais')
    @endif
    @if ($emissao)
        @component('admin.partials.gaveta', ['id' => 'emitir-nota', 'parametros' => ['nota'], 'titulo' => 'Emitir Nota Fiscal', 'icone' => 'doc', 'larga' => true])
            <p class="adm-nota">Pagamento #{{ $emissao['pagamento']->id }} de {{ $emissao['pagamento']->user?->name ?? 'titular sem cadastro' }}.</p>
            <div class="adm-editor">
                @include('admin.partials.form-emissao', $emissao + ['noAdminNovo' => true])
            </div>
        @endcomponent
    @endif
    @foreach (['provedores', 'mensalidades', 'posPago'] as $tipo)
        @foreach ($caixa[$tipo] as $provedor)
            @include('admin.partials.caixa-provedor')
        @endforeach
    @endforeach
    @if (isset($caixa['margens']))
        @include('admin.partials.custos-provedores')
    @endif
    @component('admin.partials.gaveta', ['id' => 'custo-provedor', 'titulo' => 'Lançar Custo de Provedor', 'icone' => 'carteira'])
        <form class="adm-form" method="POST" action="{{ route('app.admin.provedores.custo') }}">
            @csrf
            <input type="hidden" name="_dinheiro" value="1">
            <input type="hidden" name="_gaveta" value="custo-provedor">
            <label>Provedor
                <select name="provedor" required>
                    @foreach ($caixa['provedoresOpcoes'] as $chave => $nome)
                        <option value="{{ $chave }}" @selected(old('provedor') === $chave)>{{ $nome }}</option>
                    @endforeach
                </select>
            </label>
            <label>Valor (R$)<input name="custo_reais" type="number" step="0.01" min="0.01" max="999999.99" required value="{{ old('custo_reais') }}"></label>
            <label>Data<input name="data" type="date" required max="{{ HoraBr::agora('Y-m-d') }}" value="{{ old('data', HoraBr::agora('Y-m-d')) }}"></label>
            <label>Descrição<input name="descricao" maxlength="112" required value="{{ old('descricao') }}"></label>
            <button class="odBotao principal" type="submit">Registrar Custo</button>
        </form>
    @endcomponent
@endpush
