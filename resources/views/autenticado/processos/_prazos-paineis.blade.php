<aside id="pz-detalhes" class="pz-painel pz-nao-imprime" aria-labelledby="pz-detalhes-titulo" hidden tabindex="-1">
    <header class="pz-painel-topo">
        <h2 id="pz-detalhes-titulo">Detalhes do compromisso</h2>
        <button type="button" class="pz-botao pz-x" data-pz-fechar aria-label="Fechar detalhes">×</button>
    </header>
    <div class="pz-painel-corpo" id="pz-detalhes-corpo"></div>
    <footer class="pz-painel-rodape">
        <button type="button" class="pz-botao" data-pz-fechar>Fechar</button>
        <button type="button" class="pz-botao" id="pz-voltar-detalhes" hidden>Voltar aos detalhes</button>
        <button type="button" class="pz-botao pz-primario" id="pz-monitorar">Configurar monitoramento</button>
    </footer>
</aside>

<div id="pz-conexao-fundo" class="pz-fundo pz-nao-imprime" hidden>
    <section id="pz-conexao" class="pz-painel pz-conexao" role="dialog" aria-modal="true" aria-labelledby="pz-conexao-titulo" tabindex="-1"
        data-token-url="{{ route('app.prazos.token') }}" data-liberado="{{ $feedLiberado ? '1' : '0' }}">
        <header class="pz-painel-topo">
            <h2 id="pz-conexao-titulo">Conectar calendário</h2>
            <button type="button" class="pz-botao pz-x" data-pz-fechar-conexao aria-label="Fechar conexão">×</button>
        </header>
        <div class="pz-painel-corpo">
            @if(! $feedLiberado)
                <p>A conexão com calendários externos depende do seu plano.</p>
                <a href="{{ route('app.planos') }}" data-link class="pz-botao pz-primario">Ver planos</a>
            @else
                <ol class="pz-etapas" aria-label="Etapas da conexão">
                    <li id="pz-etapa-app" aria-current="step">1 · Aplicativo</li>
                    <li id="pz-etapa-conectar">2 · Conexão</li>
                </ol>
                <div id="pz-escolher-app">
                    <h3>Onde você organiza a sua agenda?</h3>
                    <p class="pz-nota">Escolha o aplicativo para ver como assinar os compromissos.</p>
                    <div class="pz-aplicativos">
                        <button type="button" class="pz-aplicativo" data-pz-app="google"><img class="pz-app-logo" src="{{ asset('images/calendarios/google.png') }}" width="32" height="32" alt=""><strong>Google Agenda</strong><span>Adicionar pela URL do calendário</span><span aria-hidden="true">›</span></button>
                        <button type="button" class="pz-aplicativo" data-pz-app="outlook"><img class="pz-app-logo" src="{{ asset('images/calendarios/outlook.svg') }}" width="32" height="32" alt=""><strong>Outlook</strong><span>Assinar pela Web</span><span aria-hidden="true">›</span></button>
                        <button type="button" class="pz-aplicativo" data-pz-app="apple"><img class="pz-app-logo" src="{{ asset('images/calendarios/apple.svg') }}" width="32" height="32" alt=""><strong>Calendário Apple</strong><span>Adicionar assinatura de calendário</span><span aria-hidden="true">›</span></button>
                        <button type="button" class="pz-aplicativo" data-pz-app="outro"><svg class="pz-app-logo" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M8 3v4m8-4v4M3 11h18m-13 4h3m2 0h3m-8 3h3"/></svg><strong>Outro aplicativo</strong><span>Usar um endereço de assinatura ICS</span><span aria-hidden="true">›</span></button>
                    </div>
                </div>
                <div id="pz-instrucoes" hidden>
                    <button type="button" id="pz-voltar-app" class="pz-link">‹ Escolher outro aplicativo</button>
                    <h3 id="pz-app-titulo" tabindex="-1"></h3>
                    <ol id="pz-app-passos" class="pz-passos"></ol>
                    <div id="agenda-feed" @if(! $feedUrl) hidden @endif>
                        <label for="agenda-feed-url">Endereço de assinatura</label>
                        <div class="pz-campo-copia">
                            <input type="text" readonly id="agenda-feed-url" value="{{ $feedUrl }}" autocomplete="off">
                            <button type="button" id="agenda-copiar" class="pz-botao">Copiar</button>
                        </div>
                        <p id="agenda-feed-data" class="pz-nota">@if($feedGeradoEm) Gerado em {{ $feedGeradoEm->format('d/m/Y H:i') }} @endif</p>
                        <a id="agenda-abrir-app" href="#" target="_blank" rel="noopener" class="pz-botao pz-primario">Abrir aplicativo</a>
                    </div>
                    <button type="button" id="agenda-gerar" class="pz-botao pz-primario" @if($feedUrl) hidden @endif>Gerar endereço de assinatura</button>
                    <p class="pz-nota pz-informacao">Quem tiver o endereço poderá ler os compromissos sem senha. O aplicativo consulta as atualizações no ritmo dele. Datas de início não são vencimentos; nenhum horário é acrescentado.</p>
                    <div id="agenda-gerenciar" class="pz-gerenciar" @if(! $feedUrl) hidden @endif>
                        <h3>Gerenciar endereço</h3>
                        <button type="button" id="agenda-substituir" class="pz-link">Substituir endereço</button>
                        <button type="button" id="agenda-revogar" class="pz-link pz-perigo">Revogar endereço</button>
                    </div>
                </div>
                <div id="pz-confirmacao-token" class="pz-informacao" hidden>
                    <h3 id="pz-confirmacao-titulo" tabindex="-1"></h3>
                    <p id="pz-confirmacao-texto"></p>
                    <div class="pz-acoes">
                        <button type="button" id="pz-token-cancelar" class="pz-botao">Cancelar</button>
                        <button type="button" id="pz-token-confirmar" class="pz-botao pz-primario"></button>
                    </div>
                </div>
                <p id="pz-conexao-retorno" role="status" class="pz-nota"></p>
            @endif
        </div>
        <footer class="pz-painel-rodape"><button type="button" class="pz-botao" data-pz-fechar-conexao>Fechar</button></footer>
    </section>
</div>

<template id="pz-monitoramento-formulario">
    <section class="pz-configuracao">
        <h3>Valor do monitoramento</h3>
        <p id="pz-monitoramento-preco"></p>
        <p id="pz-monitoramento-inicial" class="pz-nota"></p>
        <label for="pz-monitoramento-periodo">Frequência de verificação</label>
        <select id="pz-monitoramento-periodo">
            <option value="">Automático — diário, espaçando se não houver movimentações</option>
            @foreach(\App\Models\Processo::PERIODOS as $dias => $opcao)
                <option value="{{ $dias }}">{{ $opcao['label'] }}</option>
            @endforeach
        </select>
        <p id="pz-monitoramento-frequencia" class="pz-nota"></p>
        <p class="pz-nota">Ao confirmar, você autoriza as verificações e a cobrança recorrente apresentada acima, até interromper o monitoramento.</p>
    </section>
</template>
