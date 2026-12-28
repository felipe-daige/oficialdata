{{--
    Uma gaveta por parâmetro comercial (`parametro-{chave}`), postando em app.admin.comercial.update
    e .reset como a tela antiga; o controller volta com back(), que é esta tela. Os de cartório
    levam a prévia da fórmula, e os valores órfãos ganham gaveta própria com o Remover de hoje.
    Usa $parametros, $comercial e $valorParametro da tela de Ofertas.
--}}
@use('App\Support\Dinheiro')
@php
    $valorCampo = fn (array $p, $valor) => $valor === null ? '' : ($p['tipo'] === 'float' ? number_format((float) $valor, 2, '.', '') : (string) (int) $valor);
@endphp
@foreach ($parametros as $chave => $p)
    @php
        $g = 'parametro-'.$chave;
        $cartorio = array_key_exists($chave, $comercial['parametrosCartorio']);
        $customizado = $p['override'] !== null;
    @endphp
    @component('admin.partials.gaveta', ['id' => $g, 'titulo' => $p['rotulo'], 'icone' => 'carteira', 'larga' => $cartorio])
        @include('admin.ofertas.erros', ['gaveta' => $g])
        @if (! empty($p['dica']))
            <p class="adm-nota">{{ $p['dica'] }}</p>
        @endif
        <div class="adm-dados">
            <div>
                <span class="rt">Padrão do sistema</span>
                <span class="dd">{{ $valorParametro($p, $p['default']) }}</span>
            </div>
            <div>
                <span class="rt">Em uso</span>
                <span class="dd">{{ $valorParametro($p, $p['efetivo']) }}</span>
            </div>
            <div>
                <span class="rt">Origem</span>
                <span class="dd"><span class="chip {{ $customizado ? 'at' : 'ci' }}">{{ $customizado ? 'Customizado' : 'Padrão' }}</span></span>
            </div>
        </div>
        <form class="adm-form" id="form-{{ $g }}" method="POST" action="{{ route('app.admin.comercial.update', $chave) }}">
            @csrf
            <input type="hidden" name="_gaveta" value="{{ $g }}">
            @if (! empty($p['opcoes']))
                <label>Valor em uso
                    <select name="valor">
                        @foreach ($p['opcoes'] as $valorOpcao => $rotuloOpcao)
                            <option value="{{ $valorOpcao }}" @selected((float) $velho($g, 'valor', $p['efetivo']) === (float) $valorOpcao)>{{ $rotuloOpcao }}</option>
                        @endforeach
                    </select>
                </label>
            @else
                <label>Valor em uso{{ $p['tipo'] === 'float' ? ', em R$' : '' }}
                    <input type="number" step="{{ $p['tipo'] === 'float' ? '0.01' : '1' }}" min="0" name="valor" value="{{ $velho($g, 'valor', $valorCampo($p, $p['efetivo'])) }}">
                    <span class="adm-ajuda">Vale na hora nas cobranças e nas telas de preço.</span>
                </label>
            @endif
        </form>
        <p class="adm-ajuda">Chave {{ $chave }}</p>

        @if ($cartorio)
            <section class="bloco">
                <div class="bt">
                    <h2>Documentos de cartório</h2>
                </div>
                <div class="ln">
                    <div class="tx">
                        <span class="rt">Matrícula, certidão de imóvel e pesquisa prévia usam a mesma fórmula: emolumento, mais execução aplicável, mais a taxa fixa do produto. O emolumento é cotado no cartório do imóvel e muda por município. A taxa de serviço é fixa por produto e canal; condições negociadas da conta continuam valendo.</span>
                    </div>
                </div>
            </section>
            @if ($comercial['previaCartorio'] !== [])
                <section class="bloco">
                    <div class="bt">
                        <h2>Prévia com os valores em uso</h2>
                    </div>
                    <div class="ln">
                        <span class="rt">Emolumentos reais cotados em 11/08/2026. O Rio custa 5,3 vezes Belo Horizonte, por isso não existe preço fixo que sirva.</span>
                    </div>
                    <div class="adm-tabela-rolagem">
                        <table class="adm-tabela">
                            <thead>
                                <tr>
                                    <th scope="col">Praça</th>
                                    <th scope="col">Plano</th>
                                    <th scope="col">Taxa de serviço</th>
                                    <th scope="col">Emolumento</th>
                                    <th scope="col">Cliente paga</th>
                                    <th scope="col">Margem real</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($comercial['previaCartorio'] as $linha)
                                    <tr>
                                        <td>{{ $linha['praca'] }}</td>
                                        <td>{{ $linha['plano'] }}</td>
                                        <td>{{ Dinheiro::brl($linha['taxa_servico']) }}</td>
                                        <td>{{ Dinheiro::brl($linha['emolumento']) }}</td>
                                        <td><strong>{{ Dinheiro::brl($linha['total']) }}</strong></td>
                                        <td>{{ Dinheiro::brl($linha['margem_real']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="ln">
                        <span class="rt">Taxa de serviço antes dos demais custos. Referência de visualização; o inteiro teor tem taxa própria.</span>
                    </div>
                </section>
            @endif
        @endif

        @if ($customizado)
            <div class="adm-zona-perigo">
                <form method="POST" action="{{ route('app.admin.comercial.reset', $chave) }}" data-confirmar="Voltar este parâmetro ao padrão do sistema, {{ $valorParametro($p, $p['default']) }}?">
                    @csrf
                    <input type="hidden" name="_gaveta" value="{{ $g }}">
                    <button type="submit" class="odBotao perigo">Voltar ao padrão</button>
                </form>
            </div>
        @endif
        @slot('rodape')
            <button type="button" class="odBotao" data-fechar>Cancelar</button>
            <button type="submit" class="odBotao principal" form="form-{{ $g }}">Salvar</button>
        @endslot
    @endcomponent
@endforeach

@if ($comercial['orfaos'] !== [])
    @component('admin.partials.gaveta', ['id' => 'parametros-orfaos', 'titulo' => 'Valores órfãos', 'icone' => 'alerta'])
        <p class="adm-nota">Chaves gravadas no banco que não existem mais no sistema. Não têm efeito; remover só tira o ruído.</p>
        <section class="bloco">
            @foreach ($comercial['orfaos'] as $chave => $valor)
                <div class="ln">
                    <div class="tx">
                        <span class="dd">{{ $chave }}</span>
                        <span class="rt">Valor gravado: {{ $valor }}</span>
                    </div>
                    <form method="POST" action="{{ route('app.admin.comercial.orfaos.limpar', $chave) }}" data-confirmar="Remover o valor órfão {{ $chave }}?">
                        @csrf
                        <button type="submit" class="odBotao perigo">Remover</button>
                    </form>
                </div>
            @endforeach
        </section>
        @slot('rodape')
            <button type="button" class="odBotao" data-fechar>Fechar</button>
        @endslot
    @endcomponent
@endif
