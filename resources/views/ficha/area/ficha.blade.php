{{--
    Um pedido aberto, como ficha de papel com a aba do produto. Serve à área logada e a quem abre o
    link do e-mail sem conta. `$c` vem de AreaFicha::cartao(). CPF e CNPJ de terceiro nunca aparecem aqui.
--}}
@php use App\Support\Ficha\MarcaFicha; @endphp
<article class="a-ficha" data-tom="{{ $c['tom'] }}" id="ficha-pedido" data-status="{{ $c['status'] }}" data-situacao="{{ $c['url'] }}/situacao" data-feito="{{ $c['url'] }}/feito">
    <p class="a-ficha__aba">{{ $c['ficha'] }}</p>
    <header>
        <div>
            <h2 class="a-datilo">{{ $c['titulo'] }}</h2>
            <p>{{ $c['onde'] }}</p>
        </div>
        @if ($c['estado'] === 'pronto')
            <p class="a-carimbo"><strong>{{ $c['carimbo'] }}</strong>{{ $c['pronta'] }}</p>
        @endif
    </header>

    @if (session('erro'))
        <p class="a-erro" role="alert">{{ session('erro') }}</p>
    @endif
    @switch ($c['estado'])
        @case('orcamento')
            <section><p class="a-resumo">Pedimos o orçamento ao cartório.</p><p class="a-ficha__aviso">Ele informa o valor em até 3 dias úteis. Avisamos por e-mail. Nada é cobrado antes da sua aprovação.</p></section>
            @break

        @case('orcado')
            <section>
                <p class="a-resumo">O cartório informou o valor: {{ $c['valorOrcado'] }}.</p>
                <p class="a-ficha__aviso">Já com o emolumento do cartório.@if ($c['vence']) Aprove até {{ $c['vence'] }}. Depois disso o cartório cancela o pedido, e nada é cobrado.@endif</p>
            </section>
            <footer>
                <form method="post" action="{{ $c['aprovar'] }}">
                    @csrf
                    <button class="a-btn" type="submit">Aprovar e pagar {{ $c['valorOrcado'] }}</button>
                </form>
            </footer>
            @break

        @case('pronto')
            {{-- Pronto (10/12/2026): o que fazer com o PDF vem primeiro; depois o que achamos, numa caixa da cor do
                 resultado; e a lista de antes de assinar em caixas marcáveis (o porquê fica no PDF e no toque). --}}
            <div class="a-ficha__acoes">
                <a class="a-btn" href="{{ $c['pdf'] }}">@include('ficha.partials.icone', ['nome' => 'baixar'])Baixar o PDF</a>
                @if (! empty($marcaPdf))
                    {{-- O mesmo PDF com a marca da empresa: abre o já gerado, ou a janela que gera (ficha/partials/marca-pedido). --}}
                    <a class="a-btn a-btn--linha" href="{{ $marcaPdf['pronto'] ?? '#marca' }}" @if ($marcaPdf['pronto']) target="_blank" rel="noopener" @else data-marca-abrir @endif><svg class="fi-icone" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3"></rect><circle cx="9" cy="9" r="2"></circle><path d="m21 15-4-4-9 9"></path></svg>{{ $marcaPdf['pronto'] ? 'Abrir com a minha marca' : 'Gerar com a minha marca' }}</a>
                @endif
                <a class="a-btn a-btn--linha" href="{{ $c['pedirDeNovo'] }}">@include('ficha.partials.icone', ['nome' => 'historico'])Pedir de novo</a>
                <p class="a-ficha__meta">@include('ficha.partials.icone', ['nome' => 'documento']){{ $c['paginas'] }}.@if ($c['ate']) Disponível até {{ $c['ate'] }}.@endif</p>
            </div>
            @if (! empty($c['leitura']))
                @include('ficha.partials.leitura-matricula', ['l' => $c['leitura']])
            @else
            <section class="a-achados" data-tom="{{ $c['tom'] }}">
                <p class="a-resumo">{{ $c['resumo'] }}</p>
                @if ($c['motivos'] !== [])
                    <ul class="a-motivos">
                        @foreach ($c['motivos'] as $m)
                            <li><span data-tom="{{ $m['tom'] }}" aria-hidden="true"></span>{{ $m['texto'] }}</li>
                        @endforeach
                        @if ($c['mais'] > 0)<li><span aria-hidden="true"></span>E mais {{ $c['mais'] }} no PDF.</li>@endif
                    </ul>
                @endif
            </section>
            @endif
            @if ($c['fazer'] !== [])
                <section class="a-antes">
                    <h3 class="a-rotulo">{{ $c['tituloFazer'] }}</h3>
                    <ul class="a-fazer a-fazer--grade">
                        @foreach ($c['fazer'] as $i => [$o, $porque])
                            <li><label title="{{ $porque }}"><input type="checkbox" data-item="{{ $i }}" @checked(in_array($i, $c['feitos'], true))><span><strong>{{ $o }}</strong><span class="a-sr">{{ $porque }}</span></span></label></li>
                        @endforeach
                    </ul>
                </section>
            @endif
            @break

        @case('vigiando')
            <section>
                <p class="a-resumo">Vigiando até {{ $c['vigia']['ate'] }}.@if ($c['vigia']['proxima']) Próxima consulta em {{ $c['vigia']['proxima'] }}.@endif</p>
                @if ($c['vigia']['alertas'] !== [])
                    <ul class="a-motivos">
                        @foreach ($c['vigia']['alertas'] as $a)
                            <li><span data-tom="amarelo" aria-hidden="true"></span>{{ $a['data'] }}: {{ $a['texto'] }}</li>
                        @endforeach
                    </ul>
                @else
                    <p class="a-ficha__aviso">Nenhuma novidade desde a primeira consulta.</p>
                @endif
            </section>
            <section>
                <h3>Consultas feitas</h3>
                <ol class="a-etapas">
                    @foreach ($c['vigia']['rodadas'] as $r)
                        <li data-e="feita">
                            <span class="a-etapas__no" aria-hidden="true">✓</span>
                            <span><strong>{{ $r['rotulo'] }}, {{ $r['data'] }}</strong><span>{{ $r['nao'] !== '' ? $r['nao'] : 'Processos e protestos conferidos' }}</span></span>
                        </li>
                    @endforeach
                    @if ($c['vigia']['vespera'])
                        <li data-e="depois">
                            <span class="a-etapas__no" aria-hidden="true">{{ count($c['vigia']['rodadas']) + 1 }}</span>
                            <span><strong>Véspera, {{ $c['vigia']['vespera'] }}</strong><span>Matrícula de novo e o relatório final</span></span>
                        </li>
                    @endif
                </ol>
            </section>
            @if ($c['monitorVigia'] ?? null)
                <section class="a-ficha__monitor">
                    <h3>Monitor do cartório</h3>
                    @if ($c['monitorVigia']['incluir'])
                        <p>O cartório acompanha a matrícula por 30 dias e avisa se entrar penhora, hipoteca, venda ou outro registro. R$ 39,90 mais o valor do cartório, pago à parte.</p>
                        <a class="a-btn a-btn--linha" href="{{ $c['monitorVigia']['url'] }}">Incluir o monitor do cartório</a>
                    @else
                        <p><a href="{{ $c['monitorVigia']['url'] }}">{{ $c['monitorVigia']['situacao'] }}</a></p>
                    @endif
                </section>
            @endif
            <footer><p>Pode fechar esta página. Se aparecer algo, avisamos por e-mail e, se você informou o celular, pelo WhatsApp da OficialData.</p></footer>
            @break

        @case('producao')
            <section @class(['a-lendo' => $c['pdfDoCliente']])>
                {{-- Só quando somos nós lendo, em minutos. Pedido ao cartório leva horas: animação ali prometeria o que não é. --}}
                @if ($c['pdfDoCliente'])<x-arquivo-andamento modo="ler" :tamanho="96" />@endif
                <ol class="a-etapas">
                    @foreach ($c['etapas'] as $e)
                        <li data-e="{{ $e['estado'] }}" @if ($e['estado'] === 'agora') aria-current="step" @endif>
                            <span class="a-etapas__no" aria-hidden="true">{{ $e['estado'] === 'feita' ? '✓' : $e['n'] }}</span>
                            <span><strong>{{ $e['nome'] }}</strong><span>{{ $e['texto'] }}</span></span>
                        </li>
                    @endforeach
                </ol>
            </section>
            <footer><p>Pode fechar esta página. Avisamos por e-mail quando {{ $c['modo'] === 'documento' ? 'o documento ficar pronto' : 'a ficha ficar pronta' }}.</p></footer>
            @break

        @case('pix')
            <section class="a-pix">
                <div class="a-pix__qr">
                    @if (! empty($c['pix']['encodedImage']))
                        <img src="data:image/png;base64,{{ $c['pix']['encodedImage'] }}" alt="QR Code do Pix" width="200" height="200">
                    @else
                        @include('ficha.partials.icone', ['nome' => 'documento'])<span>QR Code indisponível</span>
                    @endif
                </div>
                <div>
                    <h3>Pague {{ $c['valorPix'] }} no Pix</h3>
                    <p>{{ $c['cobreParte'] ? 'O crédito do plano e o saldo da conta cobrem o resto. O emolumento do cartório nunca sai do crédito.' : 'Assim que o pagamento cair, a ficha começa sozinha.' }}</p>
                    @if (! empty($c['pix']['payload']))
                        <label class="a-campo">Pix copia e cola<textarea class="a-datilo" id="ficha-pix" rows="3" readonly>{{ $c['pix']['payload'] }}</textarea></label>
                        <button class="a-btn" type="button" id="ficha-copiar">Copiar o código</button>
                    @else
                        <p>Não conseguimos mostrar o Pix agora. Escreva para {{ MarcaFicha::emailContato() }} e informe o pedido {{ $c['id'] }}.</p>
                    @endif
                </div>
            </section>
            <footer><p>{{ $c['prazo'] }} Quando o Pix cair, a ficha começa sozinha e esta tela muda.</p></footer>
            @break

        @case('atencao')
            <section><p class="a-resumo">Recebemos o pagamento, mas a ficha parou.</p><p class="a-ficha__aviso">Nossa equipe já foi avisada e vai responder no seu e-mail.</p></section>
            @break

        @case('expirado')
            <section><p class="a-resumo">Este pedido expirou.</p><p class="a-ficha__aviso">{{ $c['nota'] }}. Nada foi cobrado.</p></section>
            <footer><a class="a-btn" href="{{ $c['pedirDeNovo'] }}">Fazer um novo pedido</a></footer>
            @break

        @default
            <section><p class="a-resumo">Este relatório foi apagado.</p><p class="a-ficha__aviso">O PDF fica disponível por 6 meses. O prazo acabou e ele foi apagado.</p></section>
            <footer><a class="a-btn a-btn--linha" href="{{ $c['pedirDeNovo'] }}">Pedir de novo</a></footer>
    @endswitch
</article>
@include('ficha.partials.pagamento-pedido')
