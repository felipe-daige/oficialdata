{{-- Faixa compacta: há mais resultado na tela além do documento em espera (EsperaDocumentoPresenter
     decide). Uma linha por pedido, detalhes sob demanda; a mesa segue aberta logo abaixo. --}}
@if($esperaDocumentos['compacta'] ?? false)
    @php($qtdEspera = count($esperaDocumentos['itens'] ?? []))
    <section class="espera-faixa" aria-labelledby="espera-faixa-titulo">
        <div class="espera-faixa__cabecalho">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.7"/><path d="M12 6v6l4 2" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
            <div>
                <h2 id="espera-faixa-titulo">{{ $qtdEspera === 1 ? '1 documento em emissão' : $qtdEspera.' documentos em emissão' }}</h2>
                <p>Avisaremos quando ficar pronto; pode sair da página sem pedir de novo.</p>
            </div>
        </div>
        <ul class="espera-faixa__lista">
            @foreach(($esperaDocumentos['itens'] ?? []) as $espera)
                <li data-espera-id="{{ $espera['id'] }}">
                    <details class="espera-faixa__item">
                        <summary>
                            <span class="espera-foco__status"><span aria-hidden="true"></span>{{ $espera['estado'] }}</span>
                            <span class="espera-faixa__doc">
                                <strong>{{ $espera['nome'] }}</strong>
                                @if($espera['alvo'] || $espera['local'])
                                    <span>{{ $espera['alvo'] }}{{ $espera['alvo'] && $espera['local'] ? ' · ' : '' }}{{ $espera['local'] }}</span>
                                @endif
                            </span>
                            <span class="espera-faixa__prazo" @if($espera['previsao_iso']) data-espera-limite="{{ $espera['previsao_iso'] }}" @endif>
                                @if($espera['previsao'])
                                    {{ $espera['atrasado'] ? 'Previsão encerrada em' : 'Previsão:' }} <strong>{{ $espera['previsao'] }}</strong>
                                @else
                                    {{ $espera['prazo'] }}
                                @endif
                            </span>
                            <span class="espera-faixa__mais">Detalhes</span>
                        </summary>
                        <div class="espera-faixa__corpo">
                            <p><strong>{{ $espera['prazo'] }}</strong></p>
                            <p class="espera-faixa__nota">{{ $espera['finalizando'] ? 'A emissão foi recebida. Estamos concluindo a disponibilização do arquivo.' : 'O pedido foi recebido. Estamos aguardando a emissão pela origem.' }} {{ $espera['nota'] }}</p>
                            @if($espera['abertura'])
                                <p>Fora do expediente considerado na previsão. Próxima abertura: <strong>{{ $espera['abertura'] }}</strong>.</p>
                            @endif
                            @if($espera['atrasado'])
                                <p class="espera-foco__atraso" role="status">A origem ultrapassou a previsão. Continuamos acompanhando; você não precisa fazer outro pedido.</p>
                            @endif
                            <p class="espera-faixa__nota">{{ $espera['ultima'] ? 'Última conferência: '.$espera['ultima'].'.' : 'Aguardando confirmação de emissão pela origem.' }} Horários de Brasília, com atualização automática.</p>
                            <dl>
                                @if($espera['protocolo'])<div><dt>Protocolo</dt><dd>{{ $espera['protocolo'] }}</dd></div>@endif
                                @if($espera['inicio'])<div><dt>Pedido recebido</dt><dd>{{ $espera['inicio'] }}</dd></div>@endif
                                @if($espera['expediente'])<div><dt>Expediente usado na previsão</dt><dd>{{ $espera['expediente'] }}</dd></div>@endif
                                @if($espera['proxima'])<div><dt>Próxima conferência automática</dt><dd>{{ $espera['proxima'] }} · não é o prazo de entrega</dd></div>@endif
                                @if($espera['email'])<div><dt>Recebimento</dt><dd>Aguardando o documento da origem por e-mail à plataforma.</dd></div>@endif
                            </dl>
                        </div>
                    </details>
                </li>
            @endforeach
        </ul>
    </section>
@else
@foreach(($esperaDocumentos['itens'] ?? []) as $espera)
    <section class="espera-foco" data-espera-id="{{ $espera['id'] }}" aria-labelledby="titulo-{{ $espera['id'] }}">
        <span class="espera-foco__status"><span aria-hidden="true"></span>{{ $espera['estado'] }}</span>
        <svg width="80" height="80" class="espera-foco__icone" viewBox="0 0 80 80" fill="none" aria-hidden="true">
            <path d="M48 10H20a4 4 0 0 0-4 4v52a4 4 0 0 0 4 4h24M48 10l14 14v13M48 10v14h14M26 29h12M26 40h22M26 51h12" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/>
            <circle cx="58" cy="58" r="17" class="espera-foco__relogio" stroke="currentColor" stroke-width="2.5"/>
            <path d="M58 48v11l7 4" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/>
        </svg>
        <h2 id="titulo-{{ $espera['id'] }}">{{ $espera['titulo'] }}</h2>
        <p class="espera-foco__apoio">{{ $espera['finalizando'] ? 'A emissão foi recebida. Estamos concluindo a disponibilização do arquivo.' : 'O pedido foi recebido. Estamos aguardando a emissão pela origem.' }}</p>

        <div class="espera-foco__prazo" @if($espera['previsao_iso']) data-espera-limite="{{ $espera['previsao_iso'] }}" @endif>
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="1.7"/><path d="M12 6v6l4 2" stroke="currentColor" stroke-width="1.7" stroke-linecap="round"/></svg>
            <div>
                <p class="espera-foco__prazo-titulo">{{ $espera['prazo'] }}</p>
                @if($espera['previsao'])
                    <p>{{ $espera['atrasado'] ? 'Prazo previsto encerrado em' : 'Previsão de entrega:' }} {{ $espera['previsao'] }}</p>
                @endif
                <p class="espera-foco__prazo-nota">{{ $espera['nota'] }}</p>
            </div>
        </div>
        @if($espera['abertura'])
            <p class="espera-foco__apoio">Fora do expediente considerado na previsão. Próxima abertura: <strong>{{ $espera['abertura'] }}</strong>.</p>
        @endif
        @if($espera['atrasado'])
            <p class="espera-foco__atraso" role="status">A origem ultrapassou a previsão. Continuamos acompanhando; você não precisa fazer outro pedido.</p>
        @endif

        <div class="espera-foco__documento">
            <div><strong>{{ $espera['nome'] }}</strong>
                @if($espera['alvo'] || $espera['local'])
                    <p>{{ $espera['alvo'] }}{{ $espera['alvo'] && $espera['local'] ? ' · ' : '' }}{{ $espera['local'] }}</p>
                @endif
            </div>
            <span>Consulta #{{ $espera['lote_id'] }}</span>
        </div>

        <ol class="espera-foco__etapas" aria-label="Etapas do pedido">
            <li class="espera-foco__etapa-feita"><span aria-hidden="true">✓</span>Pedido recebido</li>
            <li class="espera-foco__etapa-atual" aria-current="step"><span aria-hidden="true"></span>{{ $espera['finalizando'] ? 'Preparando entrega' : 'Emissão pela origem' }}</li>
            <li><span aria-hidden="true"></span>Documento disponível</li>
        </ol>
        <p class="espera-foco__verificacao">{{ $espera['ultima'] ? 'Última conferência: '.$espera['ultima'] : 'Aguardando confirmação de emissão pela origem.' }}</p>
        <p class="espera-foco__aviso">Você pode fechar esta página. O acompanhamento continua e avisaremos quando estiver pronto.</p>
        <div class="espera-foco__acoes">
            <a href="{{ url('/app/consultas') }}" data-link class="espera-foco__voltar">Voltar às consultas</a>
            <details class="espera-foco__detalhes">
                <summary>Ver detalhes do pedido</summary>
                <dl>
                    @if($espera['protocolo'])<div><dt>Protocolo</dt><dd>{{ $espera['protocolo'] }}</dd></div>@endif
                    @if($espera['inicio'])<div><dt>Pedido recebido</dt><dd>{{ $espera['inicio'] }}</dd></div>@endif
                    @if($espera['expediente'])<div><dt>Expediente usado na previsão</dt><dd>{{ $espera['expediente'] }}</dd></div>@endif
                    @if($espera['proxima'])<div><dt>Próxima conferência automática</dt><dd>{{ $espera['proxima'] }} · não é o prazo de entrega</dd></div>@endif
                    @if($espera['email'])<div><dt>Recebimento</dt><dd>Aguardando o documento da origem por e-mail à plataforma.</dd></div>@endif
                </dl>
            </details>
        </div>
        <p class="espera-foco__rodape">Horários de Brasília · Atualização automática</p>
    </section>
@endforeach
@endif
