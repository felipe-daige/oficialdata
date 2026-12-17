{{--
    O que ainda dá para pedir desta pessoa: uma linha por consulta, com a marca de quem emite, o preço e "Consultar", que abre o
    formulário na gaveta já com ela. `tema` (opcional) é o assunto escrito em cima do nome; `ancoras`, os outros assuntos que a
    linha responde (o atalho do resumo desce até ela). O nome vai para a gaveta por data-titulo, sem texto escondido no botão.
--}}
@if ($itens !== [])
    <ul class="pp-consultar">
        @foreach ($itens as $i)
            <li @if (! empty($i['id'])) id="{{ $i['id'] }}" @endif>
                @foreach ($i['ancoras'] ?? [] as $ancora)<span id="{{ $ancora }}" class="pp-ancora"></span>@endforeach
                <span class="pp-consultar__marca" aria-hidden="true">
                    @if (! empty($i['logos']))
                        @include('ficha.partials.orgaos', ['logos' => $i['logos'], 'tam' => 'm', 'max' => 2])
                    @else
                        <span class="pp-consultar__icone">@include('ficha.partials.icone', ['nome' => $i['icone'] ?? 'documento'])</span>
                    @endif
                </span>
                <span class="pp-consultar__texto">
                    @if (! empty($i['tema']))<span class="pp-consultar__tema">{{ $i['tema'] }}</span>@endif
                    <strong class="pp-consultar__nome">{{ $i['nome'] }}</strong>
                    @if (! empty($i['emissor']))<span class="pp-consultar__meta">{{ $i['emissor'] }}</span>@endif
                </span>
                {{-- O valor nunca se parte: "R$ 9,90" e "+ emolumento" andam juntos; no celular só quebra antes ou depois do valor. --}}
                @if (! empty($i['preco']))<span class="pp-consultar__preco">{{ str_replace(['R$ ', '+ '], ["R$\u{00A0}", "+\u{00A0}"], $i['preco']) }}</span>@endif
                @if (($i['gaveta'] ?? true) && ! empty($i['url']))
                    <a class="pp-acao pp-acao--pedir" href="{{ $i['url'] }}" data-relatorio data-titulo="{{ $i['nome'] }}" data-apoio="{{ ($i['botao'] === 'Ver relatório') ? ($i['emissor'] ?? '') : '' }}" aria-label="{{ $i['botao'] }}: {{ $i['nome'] }}">
                        <span hidden data-selo>@include('ficha.partials.icone', ['nome' => $i['icone'] ?? 'documento'])</span>
                        {{ $i['botao'] }}
                    </a>
                @elseif (! empty($i['url']))
                    <a class="pp-acao" href="{{ $i['url'] }}">{{ $i['acao'] ?? 'Abrir' }}</a>
                @endif
            </li>
        @endforeach
    </ul>
@endif
