{{--
    Gaveta cadastro: o funil e as opções do formulário de /app/admin/cadastro, com os mesmos campos.
    Importar, criar, salvar e desativar postam nas rotas de lá com _gaveta=cadastro e _opcao (o id da
    opção, ou "nova"), que diz em qual formulário o texto digitado volta depois de um erro.
--}}
@use('App\Models\CadastroOpcao')
@php
    $etapa1 = $cadastro['porEtapa'][1] ?? 0;
    $proporcaoFunil = fn (int $n) => $etapa1 > 0 ? round($n / $etapa1 * 100) : 0;
    $numFunil = fn (int $n) => number_format($n, 0, ',', '.');
    $velhoOpcao = fn ($opcao, string $campo, $padrao = null) => old('_gaveta') === 'cadastro' && (string) old('_opcao') === (string) $opcao ? old($campo, $padrao) : $padrao;
    $intencoes = config('cadastro.intencoes', []);
@endphp
@component('admin.partials.gaveta', ['id' => 'cadastro', 'parametros' => ['dias'], 'titulo' => 'Cadastro', 'icone' => 'equipe', 'larga' => true])
    <section class="bloco">
        <div class="bt">
            <h3>Funil dos Últimos {{ $cadastro['dias'] }} dias</h3>
            <span class="rt">Desde {{ $cadastro['desde']->format('d/m/Y') }}</span>
        </div>
        <nav class="adm-filtros ln odPilulas" aria-label="Período do funil">
            @foreach ([7, 14, 30, 90] as $diasFunil)
                <a class="odPilula" href="{{ route('app.admin.sistema', ['gaveta' => 'cadastro', 'dias' => $diasFunil]) }}" @if ($cadastro['dias'] === $diasFunil) aria-current="true" @endif>{{ $diasFunil }} dias</a>
            @endforeach
        </nav>
        @if ($etapa1 === 0)
            <p class="vazio">Nenhuma visita registrada no período. A contagem começa na primeira vez que alguém abre o cadastro, sem dado retroativo.</p>
        @else
            @foreach ($cadastro['etapas'] as $numeroEtapa => $rotuloEtapa)
                @php $totalEtapa = (int) ($cadastro['porEtapa'][$numeroEtapa] ?? 0); @endphp
                <div class="ln">
                    <div class="tx"><span class="dd">{{ $numeroEtapa }}. {{ $rotuloEtapa }}</span></div>
                    <span class="adm-valor">{{ $numFunil($totalEtapa) }}, {{ $proporcaoFunil($totalEtapa) }}%</span>
                </div>
            @endforeach
            <div class="ln">
                <div class="tx"><span class="dd">Conta Criada</span><span class="rt">Quem Terminou o Cadastro</span></div>
                <span class="adm-valor">{{ $numFunil($cadastro['contasCriadas']) }}, {{ $proporcaoFunil($cadastro['contasCriadas']) }}%</span>
            </div>
        @endif
    </section>

    @if ($cadastro['porPersona'])
        <details class="bloco adm-item">
            <summary>Funil por Perfil</summary>
            @foreach ($cadastro['porPersona'] as $perfil => $contagens)
                <article class="adm-item">
                    <h3>{{ $perfil === 'nao_informado' ? 'Não Informado' : $perfil }}</h3>
                    <dl class="adm-dados">
                        @foreach ($cadastro['etapas'] as $numero => $rotulo)
                            <div><dt class="rt">{{ $rotulo }}</dt><dd>{{ $numFunil($contagens[$numero] ?? 0) }}</dd></div>
                        @endforeach
                    </dl>
                </article>
            @endforeach
        </details>
    @endif

    @if ($cadastro['personasSemObjetivo'])
        <p class="adm-aviso at">Perfis fora do ar: {{ implode(', ', $cadastro['personasSemObjetivo']) }}. Perfil sem objetivo ativo não aparece no cadastro. Cadastre ao menos um objetivo para cada um.</p>
    @endif
    @if ($cadastro['faturamentoOrfaos'])
        <p class="adm-aviso at">Faturamento sem dono: {{ implode(', ', $cadastro['faturamentoOrfaos']) }}. A regra fiscal no código cita perfis que não existem mais na lista. Renomeie o perfil de volta ou peça o ajuste da regra.</p>
    @endif

    @if ($cadastro['usandoPadrao'])
        <section class="bloco adm-item">
            <h3>Opções do Formulário</h3>
            <p>A tela pública usa o padrão do código. Importe para editar aqui: a partir daí, vale o que estiver nesta lista.</p>
            <p class="rt">A precedência é por tipo: cadastrar um perfil faz a lista inteira de perfis sair daqui. O slug fica gravado no cadastro de quem respondeu.</p>
            <form method="post" action="{{ route('app.admin.cadastro.importar') }}">
                @csrf
                <input type="hidden" name="_gaveta" value="cadastro">
                <button type="submit" class="odBotao principal">Importar Padrão para Edição</button>
            </form>
        </section>
    @else
        @foreach ($cadastro['tipos'] as $tipoOpcao)
            <section class="bloco">
                <div class="bt"><h3>{{ CadastroOpcao::rotuloTipo($tipoOpcao) }}</h3></div>
                @forelse ($cadastro['opcoes'][$tipoOpcao] ?? [] as $opcao)
                    <details class="adm-item" @if (old('_gaveta') === 'cadastro' && (string) old('_opcao') === (string) $opcao->id) open @endif>
                        <summary>
                            <span>{{ $opcao->label }}<span class="rt">{{ implode(', ', array_filter([$opcao->slug, $opcao->persona ? 'perfil '.$opcao->persona : null, 'ordem '.$opcao->ordem, $opcao->ativo ? null : 'inativa'])) }}</span></span>
                        </summary>
                        <form class="adm-form" method="post" action="{{ route('app.admin.cadastro.update', $opcao) }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="_gaveta" value="cadastro">
                            <input type="hidden" name="_opcao" value="{{ $opcao->id }}">
                            <input type="hidden" name="tipo" value="{{ $opcao->tipo }}">
                            <input type="hidden" name="persona" value="{{ $opcao->persona }}">
                            <input type="hidden" name="slug" value="{{ $opcao->slug }}">
                            <label>Rótulo
                                <input type="text" name="label" maxlength="120" required value="{{ $velhoOpcao($opcao->id, 'label', $opcao->label) }}">
                            </label>
                            <label>Ajuda, Opcional
                                <input type="text" name="ajuda" maxlength="255" value="{{ $velhoOpcao($opcao->id, 'ajuda', $opcao->ajuda) }}">
                            </label>
                            @if ($tipoOpcao === CadastroOpcao::TIPO_OBJETIVO)
                                <label>Destino
                                    <input type="text" name="destino" maxlength="120" value="{{ $velhoOpcao($opcao->id, 'destino', $opcao->destino) }}">
                                    <span class="adm-ajuda">Caminho do app, começando em /app/.</span>
                                </label>
                                <label>Cartão da Etapa 2
                                    <select name="intencao">
                                        <option value="">Fora dos Cartões, Saída de Escape</option>
                                        @foreach ($intencoes as $slugIntencao => $cartao)
                                            <option value="{{ $slugIntencao }}" @selected($velhoOpcao($opcao->id, 'intencao', $opcao->intencao) === $slugIntencao)>{{ $cartao['label'] }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            @endif
                            <label>Ordem
                                <input type="number" name="ordem" min="0" max="999" value="{{ $velhoOpcao($opcao->id, 'ordem', $opcao->ordem) }}">
                            </label>
                            {{-- O oculto vem antes da caixa: desmarcada, ela não é enviada e sem ele a opção nunca desativaria. --}}
                            <input type="hidden" name="ativo" value="0">
                            <label class="adm-caixa">
                                <input type="checkbox" name="ativo" value="1" @checked($velhoOpcao($opcao->id, 'ativo', $opcao->ativo))>
                                <span>Ativa na Tela Pública</span>
                            </label>
                            <label>Motivo, Opcional
                                <input type="text" name="motivo" maxlength="500" value="{{ $velhoOpcao($opcao->id, 'motivo') }}" placeholder="Fica na trilha do admin">
                            </label>
                            <div class="adm-acoes"><button type="submit" class="odBotao principal">Salvar Opção</button></div>
                        </form>
                        @if ($opcao->ativo)
                            <form method="post" action="{{ route('app.admin.cadastro.destroy', $opcao) }}" data-confirmar="Desativar esta opção? Ela some da tela pública, e quem já respondeu continua com o rótulo.">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="_gaveta" value="cadastro">
                                <input type="hidden" name="_opcao" value="{{ $opcao->id }}">
                                <button type="submit" class="odBotao perigo">Desativar</button>
                            </form>
                        @endif
                    </details>
                @empty
                    <p class="vazio">Nenhuma opção deste tipo. A tela pública fica sem esta lista.</p>
                @endforelse
            </section>
        @endforeach

        <details class="bloco adm-item" @if (old('_gaveta') === 'cadastro' && old('_opcao') === 'nova') open @endif>
            <summary>Nova Opção</summary>
            <form class="adm-form" method="post" action="{{ route('app.admin.cadastro.store') }}">
                @csrf
                <input type="hidden" name="_gaveta" value="cadastro">
                <input type="hidden" name="_opcao" value="nova">
                <div class="adm-dois">
                    <label>Tipo
                        <select name="tipo">
                            @foreach ($cadastro['tipos'] as $tipoOpcao)
                                <option value="{{ $tipoOpcao }}" @selected($velhoOpcao('nova', 'tipo') === $tipoOpcao)>{{ CadastroOpcao::rotuloTipo($tipoOpcao) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Perfil, Só para Objetivo
                        <select name="persona">
                            <option value="">Nenhum</option>
                            @foreach ($cadastro['personasDoServico'] as $persona)
                                <option value="{{ $persona['slug'] }}" @selected($velhoOpcao('nova', 'persona') === $persona['slug'])>{{ $persona['slug'] }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div class="adm-dois">
                    <label>Slug
                        <input type="text" name="slug" required placeholder="minusculas-com-hifen" value="{{ $velhoOpcao('nova', 'slug') }}">
                    </label>
                    <label>Rótulo
                        <input type="text" name="label" maxlength="120" required value="{{ $velhoOpcao('nova', 'label') }}">
                    </label>
                </div>
                <label>Ajuda, Opcional
                    <input type="text" name="ajuda" maxlength="255" value="{{ $velhoOpcao('nova', 'ajuda') }}">
                </label>
                <div class="adm-dois">
                    <label>Destino, Só para Objetivo
                        <input type="text" name="destino" maxlength="120" placeholder="/app/consultas" value="{{ $velhoOpcao('nova', 'destino') }}">
                    </label>
                    <label>Cartão da Etapa 2, Só para Objetivo
                        <select name="intencao">
                            <option value="">Fora dos Cartões, Saída de Escape</option>
                            @foreach ($intencoes as $slugIntencao => $cartao)
                                <option value="{{ $slugIntencao }}" @selected($velhoOpcao('nova', 'intencao') === $slugIntencao)>{{ $cartao['label'] }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <label>Ordem
                    <input type="number" name="ordem" min="0" max="999" value="{{ $velhoOpcao('nova', 'ordem', 0) }}">
                </label>
                <label>Motivo, Opcional
                    <input type="text" name="motivo" maxlength="500" value="{{ $velhoOpcao('nova', 'motivo') }}" placeholder="Fica na trilha do admin">
                </label>
                <div class="adm-acoes"><button type="submit" class="odBotao principal">Criar Opção</button></div>
            </form>
        </details>
    @endif
@endcomponent
