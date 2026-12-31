{{--
    Ficha do cliente (docs/produtos/admin/README.md): a conta inteira numa tela, sem abas. Topo com
    quem é e os atalhos; números (saldo, consultas de hoje, gasto do mês); Acesso (trial, API, fontes
    sensíveis, Clara); Plano e acordo; últimas consultas e conversas da Clara; na lateral a Equipe,
    as ações do admin e Cuidado. Cada ação abre uma gaveta (resources/views/admin/cliente/*) que posta
    na rota de sempre (app.admin.usuarios.*) e volta para cá; o erro reabre a gaveta pelo _gaveta.
    Listas com limite: equipe mostra 8 pessoas (o resto numa gaveta), 5 consultas, 5 conversas.
--}}
@extends('admin.layout')

@php
    $ehEu = auth()->id() === $dono->id;
    $podeEntrar = ! $dono->is_admin && ! $ehEu && ! $dono->bloqueado_em;
    $motivoSemEntrar = $ehEu ? 'Não dá para entrar como a própria conta.' : ($dono->is_admin ? 'Entrar como admin é bloqueado.' : 'Usuário bloqueado não pode ser impersonado.');
    $iniciais = collect(preg_split('/\s+/u', trim($nome)) ?: [])->filter()->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->join('') ?: '?';
    $semConta = 'Sem conta ainda (nunca entrou)';
    $equipeVisivel = array_slice($equipe, 0, 8);
    $equipeResto = count($equipe) - count($equipeVisivel);
    $hojeSp = now(\App\Support\HoraBr::FUSO)->startOfDay();
    $acesso = function (?\Carbon\CarbonInterface $quando) use ($hojeSp) {
        if ($quando === null) {
            return 'Sem acesso registrado';
        }
        $local = $quando->copy()->setTimezone(\App\Support\HoraBr::FUSO);
        $dias = (int) $local->copy()->startOfDay()->diffInDays($hojeSp);

        return match (true) {
            $dias <= 0 => 'Último acesso hoje às '.$local->format('H:i'),
            $dias === 1 => 'Último acesso ontem',
            default => 'Último acesso em '.$local->format('d/m/Y'),
        };
    };
    $data = fn ($v, string $formato = 'd/m/Y') => \App\Support\HoraBr::de($v, $formato);
@endphp

@section('titulo', 'Ficha do cliente')
@section('subtitulo')
    <a class="adm-trilha" href="{{ route('app.admin.clientes') }}">Clientes</a> › {{ $nome }}
@endsection

@if ($editorParecer)
    @push('estilos')
        @vite('resources/css/app.css')
    @endpush
@endif

@section('conteudo')
    <div class="grade">
        <div class="col">
            <section class="bloco ficha-topo" id="ficha-topo" aria-label="Cliente">
                <span class="ib ficha-iniciais" aria-hidden="true">{{ $iniciais }}</span>
                <div class="ficha-quem">
                    <span class="ficha-nome">{{ $nome }}</span>
                    <span class="rt">{!! str_replace('@', '<wbr>@', e($dono->email)) !!}, {{ $conta ? 'conta desde' : 'cadastro em' }} {{ $data($desde) }}@if ($documento), {{ $documento }}@endif</span>
                    <div class="ficha-chips">
                        <span class="chip az">{{ $plano_nome }}</span>
                        @if ($trial['ativo'])
                            <span class="chip at">Trial até {{ $data($trial['expira_em'], 'd/m') }}</span>
                        @endif
                        @if ($api['liberada'])
                            <span class="chip ok">API Liberada</span>
                        @endif
                        @if ($conta)
                            <span class="chip ci">{{ count($equipe) }} {{ count($equipe) === 1 ? 'pessoa' : 'pessoas' }}</span>
                        @endif
                        @if ($dono->bloqueado_em)
                            <span class="chip rs">Bloqueada</span>
                        @endif
                        <span data-selo-whatsapp class="chip {{ $dono->telefone_verificado_em ? 'ok' : 'at' }}">
                            {{ $dono->telefone_verificado_em ? 'WhatsApp Confirmado' : 'WhatsApp Não Confirmado' }}
                        </span>
                        @if ($dono->suspeita_em)
                            <span class="chip rs">Suspeita</span>
                        @endif
                        @if ($dono->deletion_requested_at)
                            <span class="chip rs">Pediu Exclusão</span>
                        @endif
                        @if ($dono->is_admin)
                            <span class="chip ci">Admin</span>
                        @endif
                    </div>
                    @if ($telefonesConfirmados->isNotEmpty())
                        <p class="rt">Também confirmado em:
                            @foreach ($telefonesConfirmados as $outro)
                                <a class="adm-link" href="{{ route('app.admin.cliente', $outro) }}">{{ $outro->email }}</a>@unless ($loop->last), @endunless
                            @endforeach
                        </p>
                    @endif
                </div>
                <div class="ficha-botoes">
                    @if ($podeEntrar)
                        <button type="button" class="odBotao" data-abrir="entrar">Entrar como Cliente</button>
                    @else
                        <button type="button" class="odBotao" disabled title="{{ $motivoSemEntrar }}">Entrar como Cliente</button>
                    @endif
                    @if ($whatsapp)
                        <a class="odBotao principal" href="/app/whatsapp?telefone={{ $whatsapp }}">@include('admin.partials.icone', ['nome' => 'whatsapp', 'tamanho' => 18]) Falar no WhatsApp</a>
                    @endif
                </div>
            </section>

            <section class="bloco" id="ficha-numeros" aria-label="Números da conta">
                <div class="nums">
                    <div>
                        <span class="rt">Saldo</span>
                        <span class="big">{{ $saldo === null ? 'Conta Interna' : \App\Support\Dinheiro::brl($saldo) }}</span>
                        <div class="ficha-saldo-acoes">
                            <button type="button" class="odBotao" data-abrir="saldo-creditar">Creditar</button>
                            <button type="button" class="odBotao" data-abrir="saldo-debitar">Debitar</button>
                        </div>
                    </div>
                    <div>
                        <span class="rt">Consultas Hoje</span>
                        <span class="big">{{ number_format($consultas_hoje, 0, ',', '.') }}</span>
                        <span class="rt">
                            @if (! $conta)
                                {{ $semConta }}
                            @elseif ($cota)
                                cota {{ $cota['diaria'] ? 'de hoje' : 'do mês' }}: {{ number_format($cota['usado'], 0, ',', '.') }} de {{ number_format($cota['limite'], 0, ',', '.') }}
                            @else
                                sem cota no plano
                            @endif
                        </span>
                    </div>
                    <div>
                        <span class="rt">Gastou no Mês</span>
                        <span class="big">{{ \App\Support\Dinheiro::brl($gasto_mes) }}</span>
                        <span class="rt">{{ $pagas_mes === 0 ? 'nenhuma consulta paga' : number_format($pagas_mes, 0, ',', '.').' '.($pagas_mes === 1 ? 'consulta paga' : 'consultas pagas') }}</span>
                    </div>
                </div>
            </section>

            <section class="bloco" id="ficha-acesso" aria-labelledby="ficha-acesso-titulo">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'chave', 'tamanho' => 20])</span>
                    <h2 id="ficha-acesso-titulo">Acesso</h2>
                </div>
                <div class="ln">
                    <span class="ic">@include('admin.partials.icone', ['nome' => 'estrela', 'tamanho' => 20])</span>
                    <div class="tx">
                        @if ($trial['ativo'])
                            <span class="dd">Trial até {{ $data($trial['expira_em'], 'd/m') }}</span>
                            <span class="rt">{{ $trial['plano'] ? $trial['dias'].' dias do '.$trial['plano'] : 'Trial Legado' }}@if ($trial['inicio']), começou em {{ $data($trial['inicio'], 'd/m') }}@endif</span>
                        @elseif ($trial['expira_em'])
                            <span class="dd">Trial Vencido em {{ $data($trial['expira_em']) }}</span>
                            <span class="rt">Para estender, mude a data em Editar</span>
                        @else
                            <span class="dd">Sem Trial</span>
                            <span class="rt">O pedido chega em Hoje; aprovado, libera {{ (int) config('trial.validade_dias') }} dias do {{ \App\Support\TrialOferta::plano() }}</span>
                        @endif
                    </div>
                    <button type="button" class="odBotao" data-abrir="trial">Editar</button>
                </div>
                @if ($pedidoTrial)
                    <div class="ln">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'estrela', 'tamanho' => 20])</span>
                        <div class="tx"><span class="dd">Pedido de Trial</span><span class="rt">{{ $pedidoTrial->rotuloStatus() }}</span></div>
                        <a class="odBotao" href="{{ route('app.admin.index', ['fila' => 'qualificacoes', 'detalhes' => 1, 'pedido' => $pedidoTrial->id]) }}">Abrir Pedido</a>
                    </div>
                @endif
                <div class="ln">
                    <span class="ic">@include('admin.partials.icone', ['nome' => 'chave', 'tamanho' => 20])</span>
                    <div class="tx">
                        @if (! $conta)
                            <span class="dd">{{ $semConta }}</span>
                            <span class="rt">A API é liberada para a conta, não para a pessoa</span>
                        @elseif ($api['liberada'])
                            <span class="dd">API Liberada desde {{ $data($api['desde']) }}</span>
                            <span class="rt">{{ $api['tokens'] === 0 ? 'Nenhum Token Emitido' : $api['tokens'].' '.($api['tokens'] === 1 ? 'Token Emitido' : 'Tokens Emitidos') }}</span>
                        @elseif ($api['pedida_em'])
                            <span class="dd">API Pedida em {{ $data($api['pedida_em']) }}</span>
                            <span class="rt">O cliente pediu; liberar atende o pedido</span>
                        @else
                            <span class="dd">API Fechada</span>
                            <span class="rt">Sem liberação, a API responde 403 sem cobrar</span>
                        @endif
                    </div>
                    @if ($conta)
                        <span class="adm-selo">
                            @if ($api['pedida_em'] && ! $api['liberada'])
                                <span class="chip at">Pedido</span>
                            @endif
                        </span>
                        <button type="button" class="odBotao" data-abrir="api">{{ $api['liberada'] ? 'Retirar' : 'Liberar' }}</button>
                    @endif
                </div>
                <div class="ln">
                    <span class="ic">@include('admin.partials.icone', ['nome' => 'escudo', 'tamanho' => 20])</span>
                    <div class="tx">
                        @if (! $conta)
                            <span class="dd">{{ $semConta }}</span>
                        @else
                            @php $nLiberadas = count($fontes_sensiveis); @endphp
                            <span class="dd">{{ $nLiberadas === 0 ? 'Nenhuma Liberada' : $nLiberadas.' '.($nLiberadas === 1 ? 'Liberada' : 'Liberadas') }}</span>
                        @endif
                        <span class="rt">Fontes Sensíveis Desta Conta</span>
                    </div>
                    @if ($conta)
                        <button type="button" class="odBotao" data-abrir="fontes-sensiveis">Definir</button>
                    @endif
                </div>
                <div class="ln">
                    <span class="ic">@include('admin.partials.icone', ['nome' => 'balao', 'tamanho' => 20])</span>
                    <div class="tx">
                        @if (! $conta)
                            <span class="dd">{{ $semConta }}</span>
                            <span class="rt">Assistente Clara</span>
                        @elseif ($assistente_liberado)
                            <span class="dd">Liberada desde {{ $data($assistente_desde) }}</span>
                            <span class="rt">Assistente Clara</span>
                        @elseif ($assistente_aberto)
                            <span class="dd">Aberta a Todas as Contas</span>
                            <span class="rt">Assistente Clara, sem liberação própria desta conta</span>
                        @else
                            <span class="dd">Fechada</span>
                            <span class="rt">Assistente Clara</span>
                        @endif
                    </div>
                    @if ($conta)
                        <button type="button" class="odBotao" data-abrir="assistente" data-acesso-assistente>{{ $assistente_liberado ? 'Retirar' : 'Liberar' }}</button>
                    @endif
                </div>
            </section>

            <section class="bloco" id="ficha-plano" aria-labelledby="ficha-plano-titulo">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'carteira', 'tamanho' => 20])</span>
                    <h2 id="ficha-plano-titulo">Plano e Acordo</h2>
                </div>
                <div class="ln">
                    <span class="ic">@include('admin.partials.icone', ['nome' => 'estrela', 'tamanho' => 20])</span>
                    @if ($assinatura && $assinatura->plan)
                        @php
                            $anual = $assinatura->ciclo === 'anual';
                            $centavos = (int) ($anual ? $assinatura->plan->preco_anual_centavos : $assinatura->plan->preco_mensal_centavos);
                            $ondeCobra = $assinatura->asaas_subscription_id ? 'no Asaas' : ($assinatura->mp_preapproval_id ? 'no Mercado Pago' : 'lançada pelo admin');
                            [$situacaoPlano, $corPlano] = match (true) {
                                $assinatura->cancelamentoAgendado() => ['Cancela em '.$data($assinatura->cancela_em, 'd/m'), 'at'],
                                $assinatura->status === \App\Models\AccountSubscription::STATUS_ATIVA => ['Em Dia', 'ok'],
                                $assinatura->status === \App\Models\AccountSubscription::STATUS_INADIMPLENTE => ['Inadimplente', 'rs'],
                                $assinatura->status === \App\Models\AccountSubscription::STATUS_PENDENTE => ['Pendente', 'at'],
                                default => ['Cancelada', 'ci'],
                            };
                        @endphp
                        <div class="tx">
                            <span class="dd">{{ $assinatura->plan->nome }}@if ($centavos > 0 && ! $acordo), {{ \App\Support\Dinheiro::brl($centavos / 100) }} por {{ $anual ? 'ano' : 'mês' }}@endif</span>
                            <span class="rt">Assinatura {{ $anual ? 'anual' : 'mensal' }} {{ $ondeCobra }}@if ($assinatura->renova_em && ! $acordo), renova em {{ $data($assinatura->renova_em) }}@endif</span>
                        </div>
                        <span class="adm-selo"><span class="chip {{ $corPlano }}">{{ $situacaoPlano }}</span></span>
                    @else
                        <div class="tx">
                            <span class="dd">Gratuito</span>
                            <span class="rt">Sem assinatura: a conta usa o Gratuito</span>
                        </div>
                    @endif
                    <button type="button" class="odBotao" data-abrir="assinatura">Trocar Plano</button>
                </div>
                <div class="ln">
                    <span class="ic">@include('admin.partials.icone', ['nome' => 'doc', 'tamanho' => 20])</span>
                    @if ($acordo)
                        <div class="tx">
                            <span class="dd">{{ $acordo['rotulo'] }}</span>
                            <span class="rt">{{ $acordo['mensalidade_centavos'] === null ? 'Mensalidade Indeterminada' : ($acordo['mensalidade_centavos'] === 0 ? 'Sem Mensalidade' : \App\Support\Dinheiro::brl($acordo['mensalidade_centavos'] / 100).' por mês') }}, {{ $acordo['termina_em'] ? 'até '.$data($acordo['termina_em']) : 'sem prazo' }}</span>
                        </div>
                        <span class="adm-selo"><span class="chip {{ $acordo['vigente'] ? 'ok' : 'ci' }}">{{ $acordo['vigente'] ? 'Vigente' : 'Fora da Vigência' }}</span></span>
                        <a class="odBotao" href="{{ route('app.admin.cliente', ['user' => $dono->id, 'acordo' => 1]) }}">Editar Acordo</a>
                    @else
                        <div class="tx">
                            <span class="dd">Sem Acordo Personalizado</span>
                            <span class="rt">Condições negociadas, prazo e preço por fonte</span>
                        </div>
                        <a class="odBotao" href="{{ route('app.admin.cliente', ['user' => $dono->id, 'acordo' => 1]) }}">Criar Acordo</a>
                    @endif
                </div>
            </section>

            <section class="bloco" aria-label="Perfil de cadastro">
                <details class="adm-item" data-ficha-cadastro>
                    <summary>Perfil de Cadastro</summary>
                    <dl class="adm-dados">
                        @foreach ($perfilCadastro['dados'] as $campo => $valor)
                            <div>
                                <dt class="rt">{{ $campo }}</dt>
                                <dd @if ($campo === 'Profissão') data-ficha-profissao @endif>{{ $valor ?: 'Não informado' }}</dd>
                            </div>
                        @endforeach
                        @foreach ($perfilCadastro['documentos'] as [$rotulo, $aceita, $vigente, $logAceite])
                            <div>
                                <dt class="rt">{{ $rotulo }}</dt>
                                <dd>
                                    <strong>{{ $rotulo }} {{ $aceita ? 'v'.$aceita : 'pendente de aceite' }}</strong>
                                    @if ($logAceite)
                                        <span class="rt">{{ \App\Support\HoraBr::de($logAceite->created_at) }}</span>
                                    @endif
                                    @if ($aceita && $aceita !== $vigente)
                                        <span class="rt">A versão vigente é v{{ $vigente }}: aceita de novo no próximo acesso.</span>
                                    @endif
                                    @if ($logAceite?->ip)
                                        <span class="rt">IP {{ $logAceite->ip }}</span>
                                    @endif
                                </dd>
                            </div>
                        @endforeach
                    </dl>
                </details>
            </section>

            <section class="bloco" id="ficha-consultas" aria-labelledby="ficha-consultas-titulo">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'lista', 'tamanho' => 20])</span>
                    <h2 id="ficha-consultas-titulo">Últimas Consultas</h2>
                    <a class="odBotao" href="/app/admin/consultas?user={{ $dono->id }}&amp;escopo=conta">Ver Todas</a>
                </div>
                @forelse ($consultas as $consulta)
                    <div class="ln">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'lupa', 'tamanho' => 20])</span>
                        <div class="tx">
                            <span class="dd">{{ $consulta['titulo'] }}</span>
                            <span class="rt">{{ $consulta['detalhe'] }}</span>
                        </div>
                        <span class="adm-selo"><x-estudio.selo admin :estado="$consulta['cor']" :texto="$consulta['situacao']" /></span>
                    </div>
                @empty
                    <p class="vazio">Nenhuma consulta ainda.</p>
                @endforelse
            </section>

            <section class="bloco" id="ficha-conversas" aria-labelledby="ficha-conversas-titulo">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'balao', 'tamanho' => 20])</span>
                    <h2 id="ficha-conversas-titulo">Conversas com a Clara</h2>
                    @if ($conversas !== [])
                        <a class="odBotao" href="{{ route('app.admin.sistema', ['gaveta' => 'clara', 'busca' => $dono->email]) }}">Ver Todas</a>
                    @endif
                </div>
                @forelse ($conversas as $conversa)
                    <div class="ln">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'balao', 'tamanho' => 20])</span>
                        <div class="tx">
                            <span class="dd">{{ $conversa['titulo'] }}</span>
                            <span class="rt">{{ $conversa['detalhe'] }}</span>
                        </div>
                        <a class="odBotao" href="{{ route('app.admin.sistema', ['conversa' => $conversa['id']]) }}">Abrir</a>
                    </div>
                @empty
                    <p class="vazio">Nenhuma conversa com a Clara.</p>
                @endforelse
            </section>
        </div>

        <div class="lado">
            <section class="bloco" id="equipe" aria-labelledby="equipe-titulo">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'equipe', 'tamanho' => 20])</span>
                    <h2 id="equipe-titulo">Equipe</h2>
                    @if ($conta)
                        <span class="chip ci">{{ count($equipe) }}</span>
                    @endif
                </div>
                {{-- A linha inteira abre a gaveta da pessoa: na coluna estreita um botão à parte desceria para outra linha. --}}
                @foreach ($equipeVisivel as $pessoa)
                    <button type="button" class="ln ln-botao" data-abrir="pessoa-{{ $pessoa['id'] }}" aria-label="Ações de {{ $pessoa['nome'] }}">
                        <span class="tx">
                            <span class="dd">{{ $pessoa['nome'] }}</span>
                            <span class="rt">{{ $acesso($pessoa['ultimo_acesso']) }}</span>
                        </span>
                        <span class="adm-selo"><span class="chip {{ $pessoa['usuario']->bloqueado_em ? 'rs' : 'ci' }}">{{ $pessoa['usuario']->bloqueado_em ? 'Bloqueada' : $pessoa['papel'] }}</span></span>
                        @include('admin.partials.icone', ['nome' => 'seta', 'tamanho' => 18])
                    </button>
                @endforeach
                @if ($equipeResto > 0)
                    <button type="button" class="ln ln-botao" data-abrir="equipe-toda">
                        <span class="tx">
                            <span class="dd">e mais {{ $equipeResto }} {{ $equipeResto === 1 ? 'pessoa' : 'pessoas' }}</span>
                            <span class="rt">Ver a Equipe Toda</span>
                        </span>
                        @include('admin.partials.icone', ['nome' => 'seta', 'tamanho' => 18])
                    </button>
                @endif
                @if ($convites > 0)
                    <div class="ln">
                        <span class="ic">@include('admin.partials.icone', ['nome' => 'relogio', 'tamanho' => 20])</span>
                        <div class="tx">
                            <span class="dd">{{ $convites }} {{ $convites === 1 ? 'convite enviado' : 'convites enviados' }}</span>
                            <span class="rt">Ainda sem resposta</span>
                        </div>
                        <span class="adm-selo"><span class="chip ci">Pendente</span></span>
                    </div>
                @endif
                @unless ($conta)
                    <p class="vazio">{{ $semConta }}</p>
                @endunless
            </section>

            <section class="bloco" id="ficha-trilha" aria-labelledby="ficha-trilha-titulo">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'tarefa', 'tamanho' => 20])</span>
                    <h2 id="ficha-trilha-titulo">Ações do Admin</h2>
                </div>
                @forelse ($trilha_admin as $registro)
                    <div class="ln">
                        <div class="tx">
                            <span class="dd">{{ $registro['acao'] }}</span>
                            <span class="rt">{{ $registro['detalhe'] }}</span>
                            @if ($registro['motivo'] !== '')
                                <span class="rt">{{ $registro['motivo'] }}</span>
                            @endif
                        </div>
                    </div>
                @empty
                    <p class="vazio">Nenhuma ação do admin nesta conta.</p>
                @endforelse
            </section>

            <section class="bloco" id="ficha-cuidado" aria-labelledby="ficha-cuidado-titulo">
                <div class="bt">
                    <span class="ib">@include('admin.partials.icone', ['nome' => 'alerta', 'tamanho' => 20])</span>
                    <h2 id="ficha-cuidado-titulo">Cuidado</h2>
                </div>
                <div class="ln">
                    <span class="ic">@include('admin.partials.icone', ['nome' => 'cadeado', 'tamanho' => 20])</span>
                    <div class="tx">
                        <span class="dd">{{ $dono->bloqueado_em ? 'Conta Bloqueada desde '.$data($dono->bloqueado_em) : 'Bloquear Conta' }}</span>
                        <span class="rt">{{ $ehEu ? 'Você não pode bloquear a própria conta' : ($dono->bloqueado_em ? 'Desbloquear devolve o acesso ao dono e à equipe' : 'A conta para de entrar e de consultar') }}</span>
                    </div>
                    <button type="button" class="odBotao perigo" data-abrir="bloquear" @disabled($ehEu)>{{ $dono->bloqueado_em ? 'Desbloquear' : 'Bloquear' }}</button>
                </div>
                <div class="ln">
                    <span class="ic">@include('admin.partials.icone', ['nome' => 'escudo', 'tamanho' => 20])</span>
                    <div class="tx">
                        <span class="dd">{{ $dono->is_admin ? 'É Admin' : 'Tornar Admin' }}</span>
                        <span class="rt">{{ $ehEu ? 'Você não pode mudar a própria permissão' : ($dono->is_admin ? 'Tem acesso a este admin' : 'Dá acesso a este admin') }}</span>
                    </div>
                    <button type="button" class="odBotao" data-abrir="admin" @disabled($ehEu)>{{ $dono->is_admin ? 'Remover' : 'Promover' }}</button>
                </div>
            </section>
        </div>
    </div>
@endsection

@push('gavetas')
    @if ($editorParecer)
        @include('admin.cliente.parecer', $editorParecer)
    @endif
    @php
        // O que o formulário que voltou com erro digitou só volta na gaveta dele: o campo motivo
        // existe em todas, e old() sozinho o repetiria em cada uma.
        $velho = fn (string $gaveta, string $campo, $padrao = null) => old('_gaveta') === $gaveta ? old($campo, $padrao) : $padrao;
        // Datas em campo seguem o valor guardado (UTC), como no formulário antigo: converter para
        // Brasília e devolver deslocaria 3 h a cada envio. Os ocultos levam os segundos.
        $campoData = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('Y-m-d\TH:i') : '';
        $oculto = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('Y-m-d H:i:s') : '';
    @endphp
    @include('admin.cliente.saldo')
    @include('admin.cliente.trial')
    @include('admin.cliente.assinatura')
    @if ($conta)
        @include('admin.cliente.api')
        @include('admin.cliente.fontes-sensiveis')
        @include('admin.cliente.assistente')
    @endif
    @if ($podeEntrar)
        @include('admin.cliente.entrar')
    @endif
    @unless ($ehEu)
        @include('admin.cliente.bloquear')
        @include('admin.cliente.admin')
    @endunless
    @foreach ($equipe as $pessoa)
        @include('admin.cliente.pessoa', ['pessoa' => $pessoa])
    @endforeach
    @if ($equipeResto > 0)
        @component('admin.partials.gaveta', ['id' => 'equipe-toda', 'titulo' => 'Equipe de '.$nome, 'icone' => 'equipe'])
            <p class="adm-nota">{{ count($equipe) }} pessoas. Ações de cada uma na gaveta dela.</p>
            <div class="bloco">
                @foreach ($equipe as $pessoa)
                    <button type="button" class="ln ln-botao" data-abrir="pessoa-{{ $pessoa['id'] }}" aria-label="Ações de {{ $pessoa['nome'] }}">
                        <span class="tx">
                            <span class="dd">{{ $pessoa['nome'] }}</span>
                            <span class="rt">{{ $pessoa['papel'] }}, {{ $acesso($pessoa['ultimo_acesso']) }}</span>
                        </span>
                        @include('admin.partials.icone', ['nome' => 'seta', 'tamanho' => 18])
                    </button>
                @endforeach
            </div>
        @endcomponent
    @endif
@endpush

@push('gavetas')
    @if ($edicaoCadastro)
        @include('admin.cliente.cadastro', $edicaoCadastro + ['gavetaCadastro' => 'editar-cadastro'])
    @endif
    @if ($editorAcordo)
        @include('admin.cliente.acordo', $editorAcordo)
    @endif
@endpush
