@extends('ficha.layout', ['area' => 'plano'])
@php
    use App\Support\Ficha\AreaFicha;
    use App\Support\Ficha\MarcaFicha;
    $brl = fn (float $v) => AreaFicha::brl($v);
    $data = fn ($d) => $d?->timezone(AreaFicha::FUSO)->format('d/m/Y');
    $resumo = $p['resumo'];
    $plano = $p['plano'];
    // Plano e crédito (desenho de 10/12/2026): o crédito grande numa faixa escura, a barra do que sobra e o que
    // ele ainda paga em fichas; desconto, usuários e renovação em selos; o extrato em lista com ícone.
    $mensal = $plano ? (float) $plano->creditos_inclusos : 0.0;
    $barra = $mensal > 0 ? (int) round(min(1, max(0, $resumo['credito']) / $mensal) * 100) : 0;
    $dar = array_values(array_filter([['casa', $p['comprar'], 'Posso comprar?'], ['chave', $p['anunciar'], 'Pronto para anunciar']], fn (array $d) => $d[1] > 0));
    $usuarios = $plano ? (int) $plano->assentos_inclusos : 0;
@endphp

@section('conteudo')
    <div class="a-cab"><h1>Plano e crédito</h1></div>
    @if (session('status'))<p class="a-aviso" role="status">{{ session('status') }}</p>@endif
    @if ($dono)
        <p class="a-aviso">O plano é do dono da conta, {{ $dono->email }}. Os seus pedidos usam o crédito e o saldo da conta. Assinar, trocar e cancelar o plano fica com o dono.</p>
    @endif

    @if ($plano || $resumo['credito'] > 0)
        <section class="a-plano-hero" aria-labelledby="a-plano-titulo">
            <div class="a-plano-hero__principal">
                <h2 class="a-rotulo a-rotulo--limao" id="a-plano-titulo">{{ $plano ? 'Plano '.$plano->nome : 'Crédito' }}</h2>
                <p class="a-plano-hero__valor"><strong>{{ $brl($resumo['credito']) }}</strong><span>de crédito para usar</span></p>
                @if ($plano)
                    <span class="a-plano-hero__barra" role="img" aria-label="Restam {{ $barra }}% do crédito do mês"><span style="width: {{ $barra }}%"></span></span>
                @endif
                @if ($resumo['credito'] > 0 && $resumo['credito_vence'])
                    <p class="a-plano-hero__nota">@if ($p['inicioRegua'])O mês começou com {{ $brl($p['inicioRegua']) }}. @endif O que restar vence em {{ $data($resumo['credito_vence']) }}.</p>
                @elseif ($plano && $resumo['credito'] <= 0)
                    <p class="a-plano-hero__nota">O crédito do mês acabou. Seus pedidos continuam com o desconto do plano.</p>
                @endif
                @if ($plano)
                    <ul class="a-plano-hero__selos">
                        <li>@include('ficha.partials.icone', ['nome' => 'porcento']){{ $p['desconto'] }}% em todo pedido</li>
                        <li>@include('ficha.partials.icone', ['nome' => 'equipe']){{ $usuarios }} {{ $usuarios === 1 ? 'usuário' : 'usuários' }}</li>
                        @if ($resumo['renova_em'])<li>@include('ficha.partials.icone', ['nome' => 'relogio']){{ $resumo['cancelando'] ? 'Termina em' : 'Renova em' }} {{ $data($resumo['renova_em']) }}</li>@endif
                    </ul>
                @endif
            </div>
            @if ($dar !== [])
                <div class="a-plano-hero__dar">
                    <p>O crédito dá para</p>
                    <ul>
                        @foreach ($dar as [$icone, $n, $nome])
                            <li><span>@include('ficha.partials.icone', ['nome' => $icone])</span><strong>{{ $n }}×</strong><em>{{ $nome }}</em></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    @endif

    @if (! $plano && ! $dono)
        <section class="a-sem-plano" aria-labelledby="a-sem-plano-titulo">
            <div class="a-sem-plano__faixa">
                <div><h2 class="a-rotulo a-rotulo--limao" id="a-sem-plano-titulo">Sem plano</h2><p>Você paga cada ficha no pedido.</p></div>
                <ul>
                    <li>@include('ficha.partials.icone', ['nome' => 'mais'])Crédito todo mês</li>
                    <li>@include('ficha.partials.icone', ['nome' => 'porcento'])Desconto em todo pedido</li>
                    <li>@include('ficha.partials.icone', ['nome' => 'certo-circulo'])Sem fidelidade</li>
                </ul>
            </div>
            @if ($planos->isNotEmpty())
                <ul class="a-planos-area">
                    @foreach ($planos as $opcao)
                        @php
                            $preco = $opcao->preco_mensal_centavos / 100;
                            $credito = (float) $opcao->creditos_inclusos;
                            $vagas = (int) $opcao->assentos_inclusos;
                        @endphp
                        <li>
                            <h3>{{ $opcao->nome }}</h3>
                            {{-- Preço como no início (R$ 149, sem centavos quando redondo). --}}
                            <p class="a-planos-area__preco"><strong>{{ \App\Support\Ficha\PrecosVitrine::brl($preco) }}</strong><span>/mês</span></p>
                            <p class="a-planos-area__credito"><span>Crédito @if ($credito > $preco)<b>+{{ \App\Support\Ficha\PrecosVitrine::brl($credito - $preco) }}</b>@endif</span><strong>{{ \App\Support\Ficha\PrecosVitrine::brl($credito) }}</strong></p>
                            <ul>
                                <li>@include('ficha.partials.icone', ['nome' => 'porcento']){{ (int) ($opcao->capability('margem_avulsa')['valor'] ?? 0) }}% de desconto</li>
                                <li>@include('ficha.partials.icone', ['nome' => 'equipe']){{ $vagas }} {{ $vagas === 1 ? 'usuário' : 'usuários' }}</li>
                            </ul>
                            <a class="a-btn" href="{{ MarcaFicha::url('/app/planos?plano='.$opcao->codigo) }}" aria-label="Assinar o plano {{ $opcao->nome }}">Assinar</a>
                        </li>
                    @endforeach
                </ul>
            @else
                <a class="a-btn" href="{{ MarcaFicha::url('/app/planos') }}">Ver os planos</a>
            @endif
        </section>
    @endif

    <div class="a-plano-linha">
        <section class="a-saldo-cartao">
            <span class="a-saldo-cartao__icone">@include('ficha.partials.icone', ['nome' => 'dinheiro'])</span>
            <div><h2>Saldo da conta</h2><p class="a-quantia">{{ $brl($resumo['saldo']) }}</p><p class="a-fina">Paga o emolumento do cartório. Se faltar, a diferença vai no Pix do pedido.</p></div>
        </section>
        @if ($plano && ! $dono)
            <section class="a-plano-acoes">
                @unless ($resumo['cancelando'])
                    <a class="a-btn a-btn--linha" href="{{ MarcaFicha::url('/app/planos') }}">@include('ficha.partials.icone', ['nome' => 'cartao'])Trocar de plano</a>
                    <details class="a-mais">
                        <summary>Cancelar a assinatura</summary>
                        <p>Nada mais é cobrado. O plano e o crédito seguem até {{ $data($resumo['renova_em']) ?? 'o fim do mês já pago' }}.</p>
                        <form method="POST" action="{{ MarcaFicha::url('/app/plano/cancelar') }}">@csrf<button class="a-btn a-btn--linha" type="submit">Confirmar o cancelamento</button></form>
                    </details>
                @else
                    <p class="a-fina">Assinatura cancelada. O plano e o crédito seguem até {{ $data($resumo['renova_em']) }}.</p>
                @endunless
            </section>
        @endif
    </div>

    <section class="a-sua-marca" id="marca" aria-labelledby="a-marca-titulo">
        <div class="a-sua-marca__topo">
            <span class="a-saldo-cartao__icone">@include('ficha.partials.icone', ['nome' => 'predio'])</span>
            <div>
                <h2 id="a-marca-titulo">Sua marca no PDF</h2>
                <p class="a-fina">A logo da sua imobiliária no topo de cada página do relatório e da consulta da pessoa, com a Ficha como quem conferiu. Seu contato vai no fim. Documento oficial sai sem marca.</p>
            </div>
        </div>
        {{-- Liberada para todos desde 16/12/2026: no plano o PDF com a marca sai sem custo; sem plano, cada um é pago com o saldo. --}}
        @if ($marcaLiberada)
            <p class="a-fina">No seu plano, o PDF com a sua marca sai sem custo: nos resultados, use "Gerar com a minha marca".</p>
        @else
            <p class="a-sua-marca__fora">@include('ficha.partials.icone', ['nome' => 'cadeado'])Sem plano, cada PDF com a sua marca custa {{ str_replace('R$ ', "R$\u{00A0}", \App\Support\Ficha\AreaFicha::brl(\App\Services\Ficha\PdfComMarca::preco())) }}, pago com o saldo da conta. No plano, sai sem custo.</p>
        @endif
            <div class="a-sua-marca__previa" aria-label="Prévia do topo do relatório">
                <div class="a-sua-marca__esq">
                    @if ($marca && $marca['logo'])
                        <img src="{{ MarcaFicha::url('/app/plano/marca/logo') }}?v={{ $marca['versao'] }}" alt="{{ $marca['nome'] }}">
                    @elseif ($marca)
                        <strong>{{ $marca['nome'] }}</strong>
                    @else
                        <span class="a-sua-marca__vaga">Sua logo aqui</span>
                    @endif
                </div>
                <div class="a-sua-marca__dir"><small>Conferido pela</small> <b>Ficha do Imóvel</b><span>Matrícula 12.345</span></div>
            </div>
            @if ($marca)
                <p class="a-sua-marca__fim">Preparado para você por {{ $marca['nome'] }}.@if ($marca['contato']) {{ $marca['contato'] }}@endif</p>
            @endif
            @if ($dono)
                <p class="a-fina">Só o dono da conta muda a marca.</p>
            @else
                <form class="a-sua-marca__form" method="POST" action="{{ MarcaFicha::url('/app/plano/marca') }}" enctype="multipart/form-data">
                    @csrf
                    <label class="a-campo">Nome da imobiliária<input type="text" name="nome" maxlength="80" value="{{ old('nome', $marca['nome'] ?? '') }}" required></label>
                    <label class="a-campo"><span>Contato <small>(opcional)</small></span><input type="text" name="contato" maxlength="120" placeholder="CRECI 1234-J · (67) 99999-0000" value="{{ old('contato', $marca['contato'] ?? '') }}"></label>
                    <label class="a-campo"><span>Logo <small>(PNG, JPG ou WebP, até 4 MB)</small></span><input type="file" name="logo" accept="image/png,image/jpeg,image/webp"></label>
                    @error('logo')<p class="a-erro" role="alert">{{ $message }}</p>@enderror
                    @error('nome')<p class="a-erro" role="alert">{{ $message }}</p>@enderror
                    @error('contato')<p class="a-erro" role="alert">{{ $message }}</p>@enderror
                    <button class="a-btn" type="submit">Salvar a marca</button>
                </form>
                @if ($marca)
                    <form method="POST" action="{{ MarcaFicha::url('/app/plano/marca/remover') }}">@csrf<button class="a-link" type="submit">Tirar a marca dos próximos relatórios</button></form>
                @endif
            @endif
    </section>

    @if ($p['pedacos']->isNotEmpty())
        <section class="a-regua">
            <h2>Uso do crédito neste mês</h2>
            <div class="a-regua__barra" role="group" aria-label="Como o crédito do mês foi usado">
                @foreach ($p['pedacos'] as $m)
                    <button type="button" style="flex-grow: {{ -$m['credito'] }}" aria-pressed="false" data-mov="{{ $m['id'] }}"><strong>{{ $m['curto'] ?? $m['oque'] }}</strong><span>{{ $brl(-$m['credito']) }}</span></button>
                @endforeach
                @if ($resumo['credito'] > 0)<p style="flex-grow: {{ $resumo['credito'] }}"><strong>Restam</strong><span>{{ $brl($resumo['credito']) }}</span></p>@endif
            </div>
        </section>
    @endif

    <section class="a-extrato">
        <h2 class="a-rotulo">Extrato da conta</h2>
        @if ($p['movimentos']->isEmpty())
            <p class="a-extrato__vazio">@include('ficha.partials.icone', ['nome' => 'lista'])Nenhum movimento ainda. Cada pedido, crédito e Pix aparece aqui.</p>
        @else
            <ul class="a-extrato__lista">
                @foreach ($p['movimentos'] as $m)
                    @php($entra = ($m['credito'] + $m['saldo']) > 0)
                    <li data-mov="{{ $m['id'] }}" data-sel="false">
                        <span class="a-extrato__icone" data-entra="{{ $entra ? 'sim' : 'nao' }}">@include('ficha.partials.icone', ['nome' => $entra ? 'mais' : 'recibo'])</span>
                        <span class="a-extrato__oque"><strong>{{ $m['oque'] }}</strong><span>{{ $m['data'] }}</span></span>
                        <span class="a-extrato__valores">
                            @if (AreaFicha::sinal($m['credito']) !== '')<span data-entra="{{ $m['credito'] > 0 ? 'sim' : 'nao' }}"><small>Crédito</small>{{ AreaFicha::sinal($m['credito']) }}</span>@endif
                            @if (AreaFicha::sinal($m['saldo']) !== '')<span data-entra="{{ $m['saldo'] > 0 ? 'sim' : 'nao' }}"><small>Saldo</small>{{ AreaFicha::sinal($m['saldo']) }}</span>@endif
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
@endsection

@push('scripts')
    <script src="{{ MarcaFicha::url('js/ficha-area.js') }}?v={{ filemtime(public_path('js/ficha-area.js')) }}" defer></script>
@endpush
