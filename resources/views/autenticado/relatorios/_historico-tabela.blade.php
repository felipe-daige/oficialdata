            @if(empty($historico))
                <div class="rel-vazio" id="rel-historico-vazio"><span class="rel-vazio__icone" aria-hidden="true">↗</span><strong>Seu primeiro relatório começa aqui</strong><p>Quando você gerar um relatório, poderá acompanhar o pedido e baixar o PDF no histórico.</p></div>
            @endif
            <div class="rel-tabela-wrap">
                <table class="rel-tabela" id="rel-historico" @if(empty($historico)) hidden @endif>
                    <thead><tr><th>Alvo</th><th>Pedido em</th><th>Situação</th><th>Resultado</th><th>Valor</th><th><span class="sr-only">Ações</span></th></tr></thead>
                    <tbody>
                    @foreach($historico as $h)
                        <tr data-pedido="{{ $h['id'] }}">
                            <td class="rel-tabela__alvo"><div><strong>{{ $h['nome'] ?: $h['documento'] }}</strong><br><span class="rel-ajuda">{{ $h['documento'] }} · {{ $h['tipo_rotulo'] }}@if(!empty($h['ufs'])) · {{ implode(', ', $h['ufs']) }}@endif</span></div></td>
                            <td data-rotulo="Pedido em">{{ $h['pedido_em'] }}</td>
                            <td data-rotulo="Situação">{{ !empty($h['arquivo_expirado']) ? 'PDF expirado' : $h['rotulo'] }}@if($h['estornado']) · valor devolvido @endif</td>
                            <td data-rotulo="Resultado">@if(!empty($h['cobertura_parcial']))<span class="rel-badge" style="background-color:#b45309">Entrega parcial</span>@elseif(($h['tipo'] ?? 'essencial') === 'bens' && $h['pronto'])<span class="rel-badge" style="background-color:#1e4679">{{ $h['semaforo_rotulo'] }}</span>@elseif($h['semaforo'])<span class="rel-badge" style="background-color: {{ $h['semaforo_hex'] }}">{{ $h['semaforo_rotulo'] }}</span>@else — @endif</td>
                            <td data-rotulo="Valor">{{ $h['preco_label'] }}</td>
                            <td data-rotulo=""><div class="rel-historico-acoes">
                                @if($paginaHistorico ?? false)
                                    <a class="rel-btn rel-btn--secundario" href="{{ route('app.relatorios.index', ['pedido' => $h['id']]) }}" data-link>{{ $h['aberto'] ? 'Acompanhar' : 'Ver pedido' }}</a>
                                @else
                                    <button type="button" class="rel-btn rel-btn--secundario" data-acompanhar="{{ $h['id'] }}">{{ $h['aberto'] ? 'Acompanhar' : 'Ver pedido' }}</button>
                                @endif
                                @if($h['download_url'])
                                    <a class="rel-btn rel-btn--secundario" href="{{ $h['download_url'] }}" target="_blank" rel="noopener">Baixar PDF</a>
                                @endif
                            </div></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
