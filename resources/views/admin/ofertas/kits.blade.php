{{--
    Gaveta com os kits globais da tela de consultar (`?gaveta=kits` ou o botão Abrir). Cada linha
    leva ao editor em `?kit={id}`. Kit pessoal de usuário não aparece aqui, como na tela antiga.
--}}
@use('App\Support\Dinheiro')
@component('admin.partials.gaveta', ['id' => 'kits', 'titulo' => 'Kits', 'icone' => 'lista', 'larga' => true])
    <p class="adm-nota">O kit preenche a seleção na consulta por fontes. O preço do kit só vale quando a seleção do usuário bate exatamente com as fontes dele.</p>
    <section class="bloco">
        @forelse ($kits as $linha)
            @php
                $k = $linha['kit'];
                $resumo = $linha['resumo'];
            @endphp
            <div class="ln">
                <div class="tx">
                    <span class="dd">{{ $k->nome }}</span>
                    <span class="rt">
                        {{ count($resumo['fontes']) === 1 ? '1 fonte' : count($resumo['fontes']).' fontes' }},
                        {{ $k->preco_fixo !== null ? 'preço fixo' : number_format((float) $k->desconto_percentual, 0, ',', '.').'% de desconto' }}
                        sobre {{ Dinheiro::brl($resumo['bruto']) }},
                        {{ $k->publico === 'selecionados' ? ($k->usuarios_count === 1 ? 'para 1 usuário' : 'para '.$k->usuarios_count.' usuários') : 'para todos' }}
                    </span>
                </div>
                <span class="adm-selo"><span class="chip {{ $k->ativo ? 'ok' : 'ci' }}">{{ $k->ativo ? 'Ativo' : 'Inativo' }}</span></span>
                <span class="adm-valor">{{ Dinheiro::brl($resumo['total']) }}</span>
                <a class="odBotao" href="{{ route('app.admin.ofertas', ['kit' => $k->id]) }}" aria-label="Editar o kit {{ $k->nome }}">Editar</a>
            </div>
        @empty
            <p class="vazio">Nenhum kit cadastrado.</p>
        @endforelse
    </section>
    @slot('rodape')
        <button type="button" class="odBotao" data-fechar>Fechar</button>
        <a class="odBotao principal" href="{{ route('app.admin.ofertas', ['kit' => 'novo']) }}">@include('admin.partials.icone', ['nome' => 'mais', 'tamanho' => 18]) Criar Kit</a>
    @endslot
@endcomponent
