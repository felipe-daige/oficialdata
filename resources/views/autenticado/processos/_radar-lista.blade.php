{{-- Itens de "Meus radares". A lista vem inteira (são os radares de UMA conta), então busca e
     ordenação são no cliente e valem para todos. `data-rd-assinatura` muda quando nome, estado,
     filtros ou contagem mudam: só então a navegação local troca a lista. --}}
@php
    $resumoDe = function ($r) {
        $classes = (array) $r->classes;
        $linhas = ['Classe: '.($classes[0] ?? '—').(count($classes) > 1 ? ' (+'.(count($classes) - 1).')' : '')];
        $assuntos = (array) ($r->assuntos ?? []);
        $localidades = (array) ($r->localidades ?? []);

        if ($assuntos !== []) {
            $linhas[] = 'Assunto: '.$assuntos[0].(count($assuntos) > 1 ? ' (+'.(count($assuntos) - 1).')' : '');
        } else {
            $linhas[] = $localidades === [] ? \App\Services\Monitoramento\RadarDistribuicaoService::SEM_LOCALIDADE : 'Localidade: '.$localidades[0].(count($localidades) > 1 ? ' (+'.(count($localidades) - 1).')' : '');
        }

        return $linhas;
    };
    $assinatura = md5($radares->map(fn ($r) => [$r->id, $r->nome, $r->ativo, $r->classes, $r->assuntos, $r->localidades, $r->achados_count, $r->tribunal])->toJson());
@endphp
<ul class="rd-itens" id="rd-itens" data-rd-itens data-rd-assinatura="{{ $assinatura }}" aria-labelledby="rd-titulo-lista">
    @foreach($radares as $i => $r)
        @php
            $resumo = $resumoDe($r);
            $uf = \App\Services\Monitoramento\RadarDistribuicaoService::ufDoTribunal($r->tribunal) ?? '—';
            $busca = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii(implode(' ', [$r->nome, ...(array) $r->classes, ...(array) ($r->assuntos ?? []), ...(array) ($r->localidades ?? [])])));
        @endphp
        <li data-rd-item data-ordem="{{ $i }}" data-nome="{{ \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($r->nome)) }}" data-achados="{{ (int) $r->achados_count }}" data-busca="{{ $busca }}">
            <a href="{{ route('app.processos.radar.show', $r->id) }}" class="rd-item" data-link data-no-active data-rd-id="{{ $r->id }}"
               @if((int) $r->id === (int) $selecionado) aria-current="true" @endif>
                <span class="rd-item-topo">
                    <span class="rd-item-nome">{{ $r->nome }}</span>
                    <span class="rd-item-selos">
                        <span class="rd-uf-selo" title="Cobertura: {{ \App\Services\Monitoramento\RadarDistribuicaoService::ROTULO_COBERTURA }}">{{ $uf }}</span>
                        <span class="rd-estado {{ $r->ativo ? 'rd-ativo' : 'rd-pausado' }}"><span class="rd-ponto" aria-hidden="true"></span>{{ $r->ativo ? 'Ativo' : 'Pausado' }}</span>
                    </span>
                </span>
                @foreach($resumo as $linha)
                    <span class="rd-item-resumo">{{ $linha }}</span>
                @endforeach
            </a>
        </li>
    @endforeach
</ul>
@if($radares->isEmpty())
    <div class="rd-lista-vazia">
        <p>Nenhum radar ainda.</p>
        <a href="{{ route('app.processos.radar.create') }}" class="rd-link" data-link data-no-active>Criar o primeiro radar</a>
    </div>
@endif
