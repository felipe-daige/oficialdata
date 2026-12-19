@php use App\Support\Ficha\DocumentosFicha; use App\Support\Ficha\MarcaFicha; @endphp
    <form class="a-nova" id="ficha-form" data-cotar="{{ MarcaFicha::url('/documentos/'.$doc['slug'].'/cotar') }}" data-pagar="{{ MarcaFicha::url($pagar) }}" @if ($orcamento) data-orcamento="1" @endif data-recibo="{{ json_encode($recibo) }}" novalidate>
        @include('ficha.partials.origem-campo')
        <div>
            @unless ($conta)
                <header class="a-cab"><div><h1>Documento avulso</h1><p>O preço exato aparece antes de você pagar.</p></div></header>
            @endunless
            @unless ($painel)
            <nav class="a-tipos" aria-label="Qual documento">
                @foreach ($aVenda as $d)
                    <a href="{{ MarcaFicha::url(($conta ? '/app/certidoes/' : '/documentos/').$d['slug'].'/pedir') }}" @if ($d['slug'] === $doc['slug']) aria-current="page" @endif><strong>{{ $d['nome'] }}</strong><span>{{ $d['prazo'] }}</span></a>
                @endforeach
            </nav>
            @endunless

            {{-- Na gaveta o topo já diz o nome e para que serve: o formulário começa nos campos. --}}
            @unless ($painel)
            <section class="a-bloco">
                <h2>{{ $doc['nome'] }}</h2>
                <p>{{ $doc['descricao'] }}</p>
            </section>
            @endunless

            @if ($certidao)
                <section class="a-bloco" id="ficha-certidao" data-cartorios="{{ MarcaFicha::url('/documentos/cartorios/') }}" data-catalogo="{{ json_encode($catalogo) }}">
                    <h2>O cartório</h2>
                    <p>A certidão sai do cartório de registro de imóveis da cidade do imóvel.</p>
                    <div class="a-grade">
                        <label class="a-campo">Estado<select name="certidao[uf]" required><option value="">Escolha</option>@foreach ($ufsCartorio as $uf)<option @selected($uf === $ufInicial)>{{ $uf }}</option>@endforeach</select></label>
                        <label class="a-campo">Cidade<select name="certidao[municipio]" required disabled><option value="">Escolha o estado primeiro</option></select></label>
                        <label class="a-campo">Cartório<select name="certidao[cartorio]" required disabled><option value="">Escolha a cidade primeiro</option></select></label>
                    </div>
                </section>
                <section class="a-bloco">
                    <h2>A certidão</h2>
                    <div class="a-grade">
                        @if (count($catalogo) === 1)
                            <input type="hidden" name="certidao[chave]" value="{{ array_key_first($catalogo) }}">
                        @else
                            <label class="a-campo">Qual certidão<select name="certidao[chave]" required><option value="">Escolha</option>@foreach ($catalogo as $chave => $c)<option value="{{ $chave }}">{{ $c['nome'] }}</option>@endforeach</select></label>
                        @endif
                        <label class="a-campo">Como pedir<select name="certidao[pedido_por]" required>@if (count($catalogo) === 1)@foreach (reset($catalogo)['pedidos'] as $pp => $pedido)<option value="{{ $pp }}">{{ $pedido['rotulo'] }}</option>@endforeach @else<option value="">Escolha a certidão primeiro</option>@endif</select></label>
                        <label class="a-campo">Para que é a certidão<select name="certidao[finalidade]">
                            <option value="2" selected>Conferir a situação jurídica do imóvel</option>
                            <option value="1">Avaliação de crédito</option>
                            <option value="3">Processo na Justiça</option>
                            <option value="4">Sou dono ou tenho direito sobre o imóvel</option>
                            <option value="5">Prefiro não dizer</option>
                        </select></label>
                    </div>
                    <div class="a-grade" id="certidao-campos">
                        @if (count($catalogo) === 1)
                            @foreach (reset(reset($catalogo)['pedidos'])['campos'] as $campo)
                                <label class="a-campo">{{ $campo['rotulo'] }}<input name="certidao[campos][{{ $campo['campo'] }}]" @if ($campo['obrigatorio']) required @endif></label>
                            @endforeach
                        @endif
                    </div>
                    <input type="hidden" name="cotacao" value="">
                </section>
            @elseif ($qualificada)
                <section class="a-bloco">
                    <h2>Quem você procura</h2>
                    <div class="a-grade">
                        @if ($daPessoa ?? null)
                            @include('ficha.partials.pessoa-escolhida', ['campo' => 'pessoa'])
                        @else
                            <label class="a-campo">Nome completo<input name="pessoa[nome]" data-mascara="nome" required></label>
                            <label class="a-campo">CPF ou CNPJ<input name="pessoa[documento]" data-mascara="documento" required></label>
                        @endif
                    </div>
                    <label class="a-campo">Motivo do pedido<textarea name="pessoa[finalidade]" rows="2" minlength="{{ $finalidadeMin }}" required placeholder="Escreva ou use um atalho abaixo"></textarea></label>
                </section>
                <section class="a-bloco" id="ficha-qualificada" data-cartorios="{{ MarcaFicha::url('/documentos/cartorios/') }}">
                    <h2>Os cartórios</h2>
                    <p>Cada cartório de registro de imóveis confirma se há imóvel no nome da pessoa. Até 30 cartórios por pedido; cada um cobra a sua parte.</p>
                    <div class="a-grade">
                        <label class="a-campo">Estado<select name="uf" required><option value="">Escolha</option>@foreach ($ufsCartorio as $uf)<option @selected($uf === $ufInicial)>{{ $uf }}</option>@endforeach</select></label>
                        <label class="a-campo">Cidade<select name="qualificada[municipio]" required disabled><option value="">Escolha o estado primeiro</option></select></label>
                    </div>
                    <div id="qualificada-cartorios" hidden>
                        <p class="a-cartorios__topo"><strong>Quais cartórios</strong><button class="a-link" type="button" id="qualificada-todos">Marcar todos</button></p>
                        <div class="a-cartorios" id="qualificada-lista"></div>
                    </div>
                </section>
            @elseif ($leituraPdf ?? false)
                <section class="a-bloco" id="ficha-leitura">
                    <h2>A matrícula em PDF</h2>
                    <p>A matrícula ou a certidão de inteiro teor, como veio do cartório, com até 40 páginas. Depois de pagar, a explicação sai em 1 ou 2 minutos.</p>
                    @include('ficha.partials.campo-pdf', ['rotulo' => 'O PDF da matrícula', 'url' => MarcaFicha::url('/documentos/leitura-matricula/arquivo'), 'chave' => 'anexo', 'codigo' => 'leitura[anexo]', 'nome' => 'leitura[nome]'])
                </section>
            @elseif ($iptu)
                <section class="a-bloco">
                    <h2>O imóvel</h2>
                    <p>A inscrição está no carnê do IPTU. Quando a prefeitura pede outro número, a lista diz qual.</p>
                    <div class="a-grade">
                        <label class="a-campo">Cidade do imóvel<select name="iptu[prefeitura]" required><option value="">Escolha</option>@foreach ($cidadesIptu as $cidade)<option value="{{ $cidade['valor'] }}" @selected(request()->query('prefeitura') === $cidade['valor'])>{{ $cidade['rotulo'] ?? $cidade['label'] ?? $cidade['valor'] }}</option>@endforeach</select></label>
                        <label class="a-campo">Inscrição do imóvel, como no carnê<input name="iptu[inscricao]" value="{{ is_string(request()->query('inscricao')) ? mb_substr(request()->query('inscricao'), 0, 40) : '' }}" required></label>
                    </div>
                </section>
                <section class="a-bloco">
                    <h2>O dono do imóvel</h2>
                    <p>Como está no carnê. Algumas prefeituras só acham o imóvel com o CPF ou CNPJ do dono.</p>
                    <div class="a-grade">
                        <label class="a-campo">Nome do dono<input name="proprietario[nome]" data-mascara="nome" autocomplete="off"></label>
                        <label class="a-campo">CPF ou CNPJ do dono<input name="proprietario[documento]" data-mascara="documento" autocomplete="off" required></label>
                    </div>
                </section>
            @elseif ($monitor ?? false)
                <section class="a-bloco" id="ficha-monitor" data-cascata="monitor" data-cartorios="{{ MarcaFicha::url('/documentos/cartorios/') }}"
                    @if (filled($prefill['municipio'] ?? null)) data-municipio="{{ $prefill['municipio'] }}" @endif
                    @if (filled($prefill['cartorio'] ?? null)) data-cartorio="{{ $prefill['cartorio'] }}" @endif>
                    <h2>O imóvel</h2>
                    <p>O cartório acompanha a matrícula por 30 dias. Se entrar penhora, hipoteca, venda ou outro registro, avisamos por e-mail.</p>
                    <div class="a-grade">
                        <label class="a-campo">Estado<select name="monitor[uf]" required><option value="">Escolha</option>@foreach ($ufsCartorio as $uf)<option @selected($uf === $ufInicial)>{{ $uf }}</option>@endforeach</select></label>
                        <label class="a-campo">Cidade<select name="monitor[municipio]" required disabled><option value="">Escolha o estado primeiro</option></select></label>
                        <label class="a-campo">Cartório<select name="monitor[cartorio]" required disabled><option value="">Escolha a cidade primeiro</option></select></label>
                        <label class="a-campo">Número da matrícula<input name="monitor[matricula]" data-mascara="matricula" inputmode="numeric" maxlength="20" required placeholder="Ex.: 12345" value="{{ $prefill['matricula'] ?? '' }}"></label>
                    </div>
                    <input type="hidden" name="cotacao" value="">
                    @if (filled($prefill['vigia'] ?? null))
                        <input type="hidden" name="vigia" value="{{ $prefill['vigia'] }}">
                    @endif
                </section>
            @elseif ($eprotocolo ?? false)
                @php $ep = \App\Services\Consultas\Cartorio\EProtocolo::class; @endphp
                <section class="a-bloco" id="ficha-eprotocolo" data-cascata="eprotocolo" data-cartorios="{{ MarcaFicha::url('/documentos/cartorios/') }}">
                    <h2>O cartório</h2>
                    <p>O título vai ao registro de imóveis da cidade do imóvel. A prenotação garante a ordem de chegada; o cartório analisa e calcula o registro depois, à parte.</p>
                    <div class="a-grade">
                        <label class="a-campo">Estado<select name="eprotocolo[uf]" required><option value="">Escolha</option>@foreach ($ufsCartorio as $uf)<option @selected($uf === $ufInicial)>{{ $uf }}</option>@endforeach</select></label>
                        <label class="a-campo">Cidade<select name="eprotocolo[municipio]" required disabled><option value="">Escolha o estado primeiro</option></select></label>
                        <label class="a-campo">Cartório<select name="eprotocolo[cartorio]" required disabled><option value="">Escolha a cidade primeiro</option></select></label>
                        <label class="a-campo">Serviço<select name="eprotocolo[servico]" required>@foreach ($ep::SERVICOS as $valor => $rotulo)<option value="{{ $valor }}">{{ $rotulo }}</option>@endforeach</select></label>
                    </div>
                </section>
                <section class="a-bloco">
                    <h2>O título</h2>
                    <div class="a-grade">
                        <label class="a-campo">Tipo do título<select name="eprotocolo[tipo_documento]" required>@foreach ($ep::TIPOS_DOC as $valor => $rotulo)<option value="{{ $valor }}">{{ $rotulo }}</option>@endforeach</select></label>
                        <label class="a-campo">Data do título<input type="date" name="eprotocolo[data_titulo]" required max="{{ now('America/Sao_Paulo')->format('Y-m-d') }}"></label>
                        <label class="a-campo">Livro (se houver)<input name="eprotocolo[livro]" maxlength="20"></label>
                        <label class="a-campo">Folhas (se houver)<input name="eprotocolo[folhas]" maxlength="20"></label>
                    </div>
                    @include('ficha.partials.campo-pdf', ['rotulo' => 'O título em PDF', 'url' => MarcaFicha::url('/documentos/protocolo-eletronico/titulo'), 'chave' => 'titulo', 'codigo' => 'eprotocolo[titulo]', 'nome' => null,
                        'dica' => 'Assinado digitalmente pelas partes ou pelo tabelião, como o cartório pede.'])
                </section>
                <section class="a-bloco">
                    <h2>As partes</h2>
                    <p>Quem transmite e quem recebe o imóvel. Na escritura pública, ao menos um de cada.</p>
                    @foreach (['outorgantes' => ['Quem transmite (vendedor)', 'Mais um vendedor'], 'outorgados' => ['Quem recebe (comprador)', 'Mais um comprador']] as $lado => [$tituloLado, $maisLado])
                        <h3>{{ $tituloLado }}</h3>
                        <div data-ep-partes="{{ $lado }}">
                            <div class="a-grade" data-ep-parte>
                                <label class="a-campo">Nome<input name="eprotocolo[{{ $lado }}][0][nome]" data-mascara="nome" maxlength="150"></label>
                                <label class="a-campo">CPF ou CNPJ<input name="eprotocolo[{{ $lado }}][0][documento]" data-mascara="documento"></label>
                            </div>
                        </div>
                        <button type="button" class="a-link" data-ep-mais="{{ $lado }}">{{ $maisLado }}</button>
                    @endforeach
                </section>
                <section class="a-bloco" data-ep-tabeliao hidden>
                    <h2>O tabelionato</h2>
                    <div class="a-grade">
                        <label class="a-campo">Data da lavratura<input type="date" name="eprotocolo[tabeliao][data_lavratura]" max="{{ now('America/Sao_Paulo')->toDateString() }}"></label>
                        <label class="a-campo">Estado<select name="eprotocolo[tabeliao][uf]"><option value="">Escolha</option>@foreach ($ufs as $uf)<option>{{ $uf }}</option>@endforeach</select></label>
                        <label class="a-campo">Nome ou número do tabelionato<input name="eprotocolo[tabeliao][nome]" maxlength="100" placeholder="Ex.: 1º Tabelionato de Notas"></label>
                        <label class="a-campo">Cidade (se houver)<input name="eprotocolo[tabeliao][cidade]" maxlength="100"></label>
                        <label class="a-campo">Livro (se houver)<input name="eprotocolo[tabeliao][livro]" maxlength="20"></label>
                        <label class="a-campo">Folha (se houver)<input name="eprotocolo[tabeliao][folha]" maxlength="20"></label>
                    </div>
                </section>
                <input type="hidden" name="cotacao" value="">
            @elseif ($consultaPessoa ?? false)
                <section class="a-bloco">
                    @if ($painel)
                        <div class="gc-origem">
                            @include('ficha.partials.orgaos', ['logos' => \App\Support\Ficha\OrgaosFicha::doDocumento($doc['slug']), 'tam' => 'm', 'max' => 3])
                            <div>
                                <strong>{{ \App\Support\Ficha\OrgaosFicha::emissor($doc['slug']) }}</strong>
                                @if ($semEstado)
                                    <span class="gc-nacional">@include('ficha.partials.icone', ['nome' => 'mapa']) Consulta nacional</span>
                                @endif
                                <span>@include('ficha.partials.icone', ['nome' => 'relogio']){{ \App\Support\Ficha\DocumentosFichaPagina::PRAZOS[$doc['slug']] }} <span>@include('ficha.partials.icone', ['nome' => 'documento']) PDF</span></span>
                            </div>
                        </div>
                    @endif
                    @unless ($painel && ($daPessoa ?? null))
                        <h2>{{ ($porNome ?? false) ? 'Quem você procura' : 'Quem você quer consultar' }}</h2>
                    @endunless
                    @if ($daPessoa ?? null)@include('ficha.partials.pessoa-escolhida', ['campo' => 'pessoa'])@endif
                    <div class="a-grade">
                        @unless ($daPessoa ?? null)
                            <label class="a-campo">{{ $doc['slug'] === 'empresas-socio' ? 'Nome completo ou razão social' : 'Nome completo' }}<input name="pessoa[nome]" data-mascara="nome" required></label>
                            @unless ($porNome ?? false)<label class="a-campo">{{ ($soCpf ?? false) ? 'CPF' : 'CPF ou CNPJ' }}<input name="pessoa[documento]" data-mascara="documento" required></label>@endunless
                        @endunless
                        @if ($doc['slug'] !== 'empresas-socio' && ! ($comMotivo ?? false) && (! $painel || ($daPessoa['tipo'] ?? null) !== 'PJ'))
                            <label class="a-campo">{{ $painel && ($daPessoa ?? null) ? 'Data de nascimento' : 'Data de nascimento, se for pessoa física' }}<input type="date" name="pessoa[nascimento]" value="{{ $daPessoa['nascimento'] ?? '' }}" min="1900-01-01" max="{{ now('America/Sao_Paulo')->subDay()->toDateString() }}"></label>
                        @endif
                        @unless ($semEstado)
                            <label class="a-campo">Estado<select name="uf" required><option value="">Escolha</option>@foreach (DocumentosFicha::ufsPessoa($doc['slug']) as $uf)<option @selected($uf === $ufInicial)>{{ $uf }}</option>@endforeach</select></label>
                        @endunless
                    </div>
                    @if ($doc['slug'] === 'empresas-socio')
                        @unless ($painel)
                            @include('ficha.partials.orgaos', ['logos' => \App\Support\Ficha\OrgaosFicha::doDocumento($doc['slug'])])
                        @endunless
                        <p class="a-fina">A Receita publica só parte do CPF. A busca combina essa parte com o nome e indica possíveis vínculos. Para CNPJ, o vínculo é exato.</p>
                    @endif
                    @if ($comMotivo ?? false)
                        <label class="a-campo">Motivo da consulta<textarea name="pessoa[finalidade]" rows="2" minlength="{{ $finalidadeMin }}" maxlength="500" required placeholder="Escreva ou use um atalho abaixo"></textarea></label>
                        <p class="a-fina">{{ ($porNome ?? false) ? 'O CPF é dado pessoal.' : 'Endereço e telefone são dados pessoais.' }} O motivo fica guardado com o pedido.</p>
                    @endif
                </section>
            @elseif (! $pessoa && ! ($nacional ?? false))
                <section class="a-bloco">
                    <h2>O imóvel</h2>
                    <p>Os números estão na matrícula. O dono ou a imobiliária tem uma cópia.</p>
                    <div class="a-aovivo">
                        <div>
                            <label class="a-campo">Número da matrícula<input name="imovel[matricula]" value="{{ $imovelAnterior['matricula'] ?? '' }}" data-mascara="matricula" inputmode="numeric" data-doc="mat" required></label>
                            <label class="a-campo">Número do cartório<input name="imovel[cartorio]" value="{{ $imovelAnterior['cartorio'] ?? '' }}" data-mascara="cartorio" inputmode="numeric" placeholder="Ex.: 2" data-doc="cart" required></label>
                            <label class="a-campo">Cidade do cartório<input name="imovel[municipio]" value="{{ $imovelAnterior['municipio'] ?? '' }}" data-doc="cid" required></label>
                            <label class="a-campo">Estado<select name="imovel[uf]" data-doc="uf" required><option value="">Escolha</option>@foreach ($ufs as $uf)<option @selected($uf === $ufInicial)>{{ $uf }}</option>@endforeach</select></label>
                        </div>
                        <figure class="a-doc" aria-hidden="true">
                            <div class="a-datilo">
                                <p><span data-doc-alvo="cart" data-vazio="__º">__º</span> REGISTRO DE IMÓVEIS</p>
                                <p>DE <span data-doc-alvo="cid" data-vazio="__________">__________</span>, <span data-doc-alvo="uf" data-vazio="__">{{ $ufInicial ?: '__' }}</span></p>
                                <p class="a-doc__livro">LIVRO 2, REGISTRO GERAL</p>
                                <p>MATRÍCULA <span data-doc-alvo="mat" data-vazio="________">________</span></p>
                                <p class="a-doc__corpo">IMÓVEL: um apartamento, no andar tal do edifício tal, situado na rua...</p>
                            </div>
                            <figcaption>O topo da matrícula costuma ser assim. O campo que você preenche acende aqui.</figcaption>
                        </figure>
                    </div>
                </section>
            @elseif ($nacional ?? false)
                <section class="a-bloco">
                    <h2>Quem você procura</h2>
                    <div class="a-grade">
                        @if ($daPessoa ?? null)
                            @include('ficha.partials.pessoa-escolhida', ['campo' => 'pessoa'])
                        @else
                            <label class="a-campo">Nome completo<input name="pessoa[nome]" data-mascara="nome" required></label>
                            <label class="a-campo">CPF ou CNPJ<input name="pessoa[documento]" data-mascara="documento" required></label>
                        @endif
                    </div>
                    <label class="a-campo">Motivo do pedido<textarea name="pessoa[finalidade]" rows="2" minlength="{{ $finalidadeMin }}" required placeholder="Escreva ou use um atalho abaixo"></textarea></label>
                </section>
                <section class="a-bloco">
                    <h2>Em quais estados</h2>
                    <p>Cada valor é o emolumento do cartório daquele estado. A nossa taxa é uma só, para todos os estados.</p>
                    <div class="a-ufs">
                        @foreach ($estimativa['ufs'] as $uf => $valor)
                            <label><input type="checkbox" name="ufs[]" value="{{ $uf }}" @checked(in_array($uf, $ufsAnteriores, true))><strong>{{ $uf }}</strong>{{ \App\Support\Ficha\PrecosVitrine::brl($valor['taxa']) }}</label>
                        @endforeach
                    </div>
                </section>
            @else
                <section class="a-bloco">
                    <h2>Quem você procura</h2>
                    <div class="a-grade">
                        @if ($daPessoa ?? null)
                            @include('ficha.partials.pessoa-escolhida', ['campo' => 'pessoa'])
                        @else
                            <label class="a-campo">Nome completo<input name="pessoa[nome]" data-mascara="nome" required></label>
                            <label class="a-campo">CPF ou CNPJ<input name="pessoa[documento]" data-mascara="documento" required></label>
                        @endif
                        <label class="a-campo">Estado<select name="uf" required><option value="">Escolha</option>@foreach (array_keys($estimativa['ufs']) as $uf)<option @selected($uf === $ufInicial)>{{ $uf }}</option>@endforeach</select></label>
                    </div>
                    <label class="a-campo">Motivo do pedido<textarea name="pessoa[finalidade]" rows="2" minlength="{{ $finalidadeMin }}" required placeholder="Escreva ou use um atalho abaixo"></textarea></label>
                </section>
            @endif
        </div>

        <aside class="a-recibo">
            <p class="a-recibo__topo"><strong>
                @if ($painel && ($consultaPessoa ?? false))
                    @include('ficha.partials.icone', ['nome' => 'recibo']) Pagamento
                @else
                    Resumo
                @endif
            </strong><span id="recibo-situacao">Estimativa</span></p>
            <dl id="recibo-linhas" aria-live="polite"></dl>
            <p class="a-erro" id="ficha-erro" role="alert" hidden></p>
            <div class="a-recibo__pagar" id="ficha-pagamento" data-pos-cotacao hidden>
                @unless ($conta)
                    <p class="a-fina">{{ $orcamento ? 'Seus dados, para avisar quando o cartório informar o valor.' : 'Seus dados, para mandar o Pix e avisar quando o documento ficar pronto.' }}</p>
                    <label class="a-campo">Seu nome<input name="comprador[nome]" data-mascara="nome" minlength="3" maxlength="120" autocomplete="name" required></label>
                    <label class="a-campo">Seu e-mail<input type="email" name="comprador[email]" data-mascara="email" autocomplete="email" required></label>
                    <label class="a-campo">Seu CPF ou CNPJ<input name="comprador[documento]" data-mascara="documento" required></label>
                @endunless
                @if ($pedeSolicitante)
                    <p class="a-fina">O cartório registra quem pede o documento.</p>
                    <label class="a-campo">Seu nome<input name="solicitante[nome]" data-mascara="nome" autocomplete="name" required></label>
                    <label class="a-campo">Seu CPF ou CNPJ<input name="solicitante[documento]" data-mascara="documento" required></label>
                @endif
                <label class="a-aceite"><input type="checkbox" name="aceite_termos" value="1"><span>Li e aceito os <a href="{{ MarcaFicha::urlOficialData('/termos') }}" target="_blank" rel="noopener">termos de uso</a> e a <a href="{{ MarcaFicha::urlOficialData('/privacidade') }}" target="_blank" rel="noopener">política de privacidade</a>.</span></label>
            </div>
            <button class="a-btn a-btn--cheio" type="button" id="ficha-cotar">Ver o valor exato</button>
            <button class="a-btn a-btn--cheio" type="submit" id="ficha-pagar" hidden>{{ $orcamento ? 'Pedir o orçamento (grátis)' : ($conta ? 'Pedir o documento' : 'Gerar o Pix') }}</button>
            <p class="a-fina" id="recibo-nota">{{ $orcamento ? 'O cartório informa o valor em até 3 dias úteis. Nada é cobrado antes da sua aprovação.' : ($iptu ? 'Preço fechado. A prefeitura não cobra taxa.' : (($consultaPessoa ?? false) ? $recibo['notaFechada'] : 'O valor exato vem do cartório antes de você pagar.')) }}</p>
        </aside>
    </form>
