@extends('ficha.layout')

@php
    use App\Services\Ficha\AdminClientesFicha;
    use App\Services\Ficha\AdminPedidosFicha;
    use App\Support\Documento;
    use App\Support\Ficha\AreaFicha;
    use App\Support\Financeiro\TipoSaldo;
    $documento = Documento::formatar($cliente->cnpj ?: $cliente->cpf);
    $fuso = AdminPedidosFicha::FUSO;
    $origem = AdminClientesFicha::origem($cliente);
    $formulario = $errors->any() ? old('formulario') : null;
    $valorAnterior = is_scalar(old('valor')) ? old('valor') : '';
    $motivoAnterior = is_string(old('motivo')) ? AdminPedidosFicha::mascarar(old('motivo')) : '';
@endphp

@section('conteudo')
    <a class="a-link a-admin-lista-link" href="{{ route('ficha.admin.clientes') }}">@include('ficha.partials.icone', ['nome' => 'voltar']) Clientes</a>
    <header class="a-cab a-clientes-cab">
        <div>
            <h1>{{ AdminClientesFicha::nome($cliente) }}</h1>
            <p>{{ $cliente->email }}@if ($documento) · {{ $cliente->cnpj ? 'CNPJ' : 'CPF' }} {{ $documento }}@endif</p>
            <p class="a-fina">
                Conta desde {{ $cliente->created_at?->timezone($fuso)->format('d/m/Y') ?? '-' }}
                @if ($origem !== '-') · Origem {{ $origem }} @endif
            </p>
        </div>
        <div>@include('ficha.admin.cliente-selos', ['pessoa' => $cliente])</div>
    </header>

    @if (session('status'))
        <p class="a-admin-caixa a-admin-retorno" role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <ul class="a-admin-caixa a-admin-retorno a-admin-erros" role="alert">
            @foreach ($errors->all() as $erro)<li>{{ $erro }}</li>@endforeach
        </ul>
    @endif

    @if ($dono)
        @unless ($cliente->is($dono))
            <p class="a-clientes-vinculo">Equipe de <a href="{{ route('ficha.admin.cliente', $dono) }}">{{ AdminClientesFicha::nome($dono) }}</a></p>
        @endunless
        <div class="a-clientes-resumo">
            <section class="a-admin-caixa" aria-labelledby="cliente-saldo">
                <h2 id="cliente-saldo">Saldo da conta</h2>
                <p class="a-clientes-saldo">{{ AreaFicha::brl($saldoTotal) }}</p>
                <dl>
                    <div><dt>Dinheiro</dt><dd>{{ AreaFicha::brl($plano['saldo']) }}</dd></div>
                    <div><dt>Crédito do plano</dt><dd>{{ AreaFicha::brl($plano['credito']) }}</dd></div>
                </dl>
            </section>
            <section class="a-admin-caixa" aria-labelledby="cliente-plano">
                <h2 id="cliente-plano">Plano</h2>
                @if ($plano['plano'])
                    <p><strong>{{ $plano['plano']->nome }}</strong> · {{ AreaFicha::brl($plano['plano']->preco_mensal_centavos / 100) }}/mês</p>
                    @unless ($plano['ativa'])<p class="a-fina">Assinatura inativa.</p>@endunless
                @else
                    <p class="a-fina">Sem assinatura.</p>
                @endif
                @if ($plano['credito_vence'])
                    <p class="a-fina">Crédito de {{ AreaFicha::brl($plano['credito']) }} até {{ $plano['credito_vence']->timezone($fuso)->format('d/m/Y') }}</p>
                @endif
                @if ($plano['renova_em'])
                    <p class="a-fina">{{ $plano['cancelando'] ? 'Acesso até' : 'Próxima cobrança' }} {{ $plano['renova_em']->timezone($fuso)->format('d/m/Y') }}</p>
                @endif
            </section>
            <section class="a-admin-caixa" aria-labelledby="cliente-equipe">
                <h2 id="cliente-equipe">Equipe</h2>
                <ul class="a-clientes-equipe">
                    <li>
                        @if ($cliente->is($dono))
                            <strong>{{ AdminClientesFicha::nome($dono) }}</strong>
                        @else
                            <a href="{{ route('ficha.admin.cliente', $dono) }}">{{ AdminClientesFicha::nome($dono) }}</a>
                        @endif
                        <span class="a-fina">Titular</span>
                    </li>
                    @foreach ($equipe as $membro)
                        <li>
                            @if ($cliente->is($membro->user))
                                <strong>{{ AdminClientesFicha::nome($membro->user) }}</strong>
                            @else
                                <a href="{{ route('ficha.admin.cliente', $membro->user) }}">{{ AdminClientesFicha::nome($membro->user) }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
                @if ($convites)
                    <p class="a-fina">{{ $convites }} {{ $convites === 1 ? 'convite aberto' : 'convites abertos' }}</p>
                @endif
            </section>
        </div>
    @endif

    <section class="a-admin-caixa a-admin-bloco" aria-labelledby="cliente-acoes">
        <h2 id="cliente-acoes">Ações</h2>
        <div class="a-admin-acoes a-clientes-acoes">
            @foreach ($acoes as $acao => $rotulo)
                <details @if ($formulario === $acao) open @endif>
                    <summary>{{ $rotulo }}</summary>
                    <form method="POST" action="{{ route('ficha.admin.cliente.acao', [$cliente, $acao]) }}" data-acao-admin>
                        @csrf
                        <input type="hidden" name="formulario" value="{{ $acao }}">
                        @if ($acao === 'credito')
                            <label class="a-campo">Valor do crédito em reais
                                <input type="number" inputmode="decimal" name="valor" min="0.01" max="1000" step="0.01" required aria-describedby="limite-credito"
                                    value="{{ $formulario === $acao ? $valorAnterior : '' }}">
                            </label>
                            <p class="a-fina" id="limite-credito">De R$ 0,01 a R$ 1.000,00 por crédito.</p>
                        @endif
                        @if ($acao === 'liberar-localizacao')
                            <p class="a-fina">Abre para a conta: contatos e endereços, localização completa e CPF pelo nome. Escreva quem é o cliente e por que ele precisa.</p>
                        @elseif ($acao === 'retirar-localizacao')
                            <p class="a-fina">A conta deixa de pedir estas consultas. Os pedidos já feitos continuam com ela.</p>
                        @endif
                        @if ($acao !== 'senha')
                            <label class="a-campo">{{ $acao === 'nota' ? 'Nota' : 'Motivo' }}
                                <textarea name="motivo" maxlength="1000" required>{{ $formulario === $acao ? $motivoAnterior : '' }}</textarea>
                            </label>
                        @else
                            <p class="a-fina">O link será enviado para {{ $cliente->email }}.</p>
                        @endif
                        <button class="a-btn" type="submit">{{ $acao === 'nota' ? 'Registrar nota' : 'Confirmar' }}</button>
                    </form>
                </details>
            @endforeach
        </div>
    </section>

    <section class="a-admin-bloco" aria-labelledby="cliente-pedidos">
        <h2 id="cliente-pedidos">Pedidos da conta <span class="a-fina">({{ $pedidos->total() }})</span></h2>
        @if ($pedidos->isEmpty())
            <p class="a-admin-caixa a-admin-vazio">{{ $pedidos->total() ? 'Nenhum pedido nesta página.' : 'Nenhum pedido na conta.' }}</p>
        @else
            @include('ficha.admin.tabela-pedidos')
        @endif
        @include('ficha.admin.paginacao', ['paginador' => $pedidos, 'rotulo' => 'Páginas de pedidos da conta'])
    </section>

    <section class="a-admin-bloco" aria-labelledby="cliente-extrato">
        <div class="a-admin-subcab">
            <h2 id="cliente-extrato">Extrato da conta</h2>
            <span class="a-fina">Últimos 50 lançamentos</span>
        </div>
        @if ($extrato->isEmpty())
            <p class="a-admin-caixa a-admin-vazio">Nenhum lançamento no extrato.</p>
        @else
            <div class="a-admin-caixa a-clientes-tabela a-clientes-extrato">
                <table>
                    <thead><tr><th scope="col">Data</th><th scope="col">Tipo</th><th scope="col">Descrição</th><th scope="col">Valor</th><th scope="col">Saldo após lançamento</th></tr></thead>
                    <tbody>
                    @foreach ($extrato as $movimento)
                        <tr>
                            <td><span class="a-clientes-rotulo" aria-hidden="true">Data</span><time datetime="{{ $movimento->created_at?->toIso8601String() }}">{{ $movimento->created_at?->timezone($fuso)->format('d/m/Y H:i') }}</time></td>
                            <th scope="row">{{ TipoSaldo::label($movimento->type) }}</th>
                            <td>{{ AdminPedidosFicha::mascarar((string) $movimento->description) ?: '-' }}</td>
                            <td><span class="a-clientes-rotulo" aria-hidden="true">Valor</span>{{ AreaFicha::sinal($movimento->amount) ?: AreaFicha::brl(0) }}</td>
                            <td><span class="a-clientes-rotulo" aria-hidden="true">Saldo depois</span>{{ AreaFicha::brl($movimento->balance_after) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <section class="a-admin-bloco" aria-labelledby="cliente-auditoria">
        <h2 id="cliente-auditoria">Ações do admin</h2>
        @if ($historico->isEmpty())
            <p class="a-admin-caixa a-admin-vazio">{{ $historico->total() ? 'Nenhuma ação nesta página.' : 'Nenhuma ação registrada para este cliente.' }}</p>
        @else
            <ol class="a-admin-caixa a-admin-eventos a-clientes-auditoria">
                @foreach ($historico as $log)
                    <li>
                        <time class="a-fina" datetime="{{ $log->created_at?->toIso8601String() }}">{{ $log->created_at?->timezone($fuso)->format('d/m/Y H:i') }}</time>
                        <div>
                            <strong>{{ match ($log->acao) {
                                'ficha_cliente_nota' => 'Nota',
                                'fontes_sensiveis_definir' => array_intersect((array) data_get($log->detalhe, 'depois'), \App\Services\Ficha\AdminClientesFicha::LOCALIZACAO) !== [] ? 'Localizar pessoas liberado' : 'Localizar pessoas retirado',
                                'ficha_cliente_senha' => data_get($log->detalhe, 'enviado') ? 'Link de senha enviado' : 'Envio do link de senha limitado',
                                default => $log->acao_label,
                            } }}</strong>
                            <span class="a-fina"> · {{ $log->admin?->name ?? 'Admin' }}</span>
                            @if (isset($log->detalhe['valor']))<p>{{ AreaFicha::brl((float) $log->detalhe['valor']) }}</p>@endif
                            @if ($log->motivo)<p>{{ AdminPedidosFicha::mascarar($log->motivo) }}</p>@endif
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
        @include('ficha.admin.paginacao', ['paginador' => $historico, 'rotulo' => 'Páginas de ações do admin'])
    </section>
@endsection
