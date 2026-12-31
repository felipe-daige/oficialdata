<link rel="stylesheet" href="{{ asset('css/assistente.css') }}?v={{ filemtime(public_path('css/assistente.css')) }}">
{{-- `assistente--vazia`: conversa sem mensagem. No desktop, intro, pílula e sugestões ficam no MEIO do palco e a
     pílula é mais alta; o JS derruba a classe no primeiro envio (tudo desce para o pé) e a devolve no "nova conversa". --}}
{{-- `data-spa-init` na RAIZ (não só no <script>): voltar pelo histórico do SPA repõe o `#app` de um snapshot
     sem scripts, e só os inits declarados fora de <script> são chamados. Sem ele a tela voltava morta (20/11/2026). --}}
{{-- `data-enviar-ao-abrir`: pedido vindo da home, enviado pela tela UMA vez (o flash some na próxima carga). --}}
<section class="assistente @if(empty($mensagens)) assistente--vazia @endif" data-assistente data-spa-init="initAssistente" data-conversa-id="{{ $conversaId ?? '' }}" @if(session()->has('assistente_enviar')) data-enviar-ao-abrir @endif aria-label="Clara, assistente de IA da OficialData">
    @include('autenticado.assistente._gaveta')
    {{-- Palco: barra, conversa e envio numa coluna de altura fixa. Com a conversa vazia (conversa nova)
         o envio `sticky` nao tinha o que grudar e parava no MEIO da tela, logo abaixo da introducao;
         aqui quem o empurra para o rodape e o flex, com ou sem mensagem. A gaveta fica fora do palco:
         ela e `fixed` no celular e `float`+`sticky` no desktop. --}}
    <div class="assistente__palco">
        {{-- Barra enxuta: abrir conversas · conversa atual · nova. O título longo trunca, não quebra a linha.
             `.assistente__faixa` é a coluna interna compartilhada com a conversa e com o envio — é o que deixa
             os três com a mesma borda esquerda e direita em qualquer largura de tela. --}}
        <header class="assistente__barra">
            <div class="assistente__faixa">
                <button type="button" class="assistente__icone" data-gaveta-abrir aria-controls="assistente-gaveta"
                        aria-expanded="false" aria-label="Abrir conversas">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
                </button>
                <span class="assistente__marca" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.5 13.9 8 19.5 9.9 13.9 11.8 12 17.3 10.1 11.8 4.5 9.9 10.1 8zM18 15l.9 2.6 2.6.9-2.6.9L18 22l-.9-2.6-2.6-.9 2.6-.9z"/></svg>
                </span>
                <h1 class="assistente__barra-titulo">
                    <span data-titulo-atual>{{ $conversaTitulo ?: 'Nova conversa' }}</span>
                    <small>Clara, Assistente IA</small>
                </h1>
                <span class="assistente__selo-piloto">{{ config('assistente.aberto_para_todos') ? 'Beta' : 'Piloto privado' }}</span>
                {{-- Atalho do admin para o painel de uso (conversas, incompletos, custo por turno). Decide pelo ATOR:
                     quando a Clara abrir para todos, cliente não vê este botão; a rota segue barrada pelo EnsureAdmin. --}}
                @php $atorAssistente = app()->bound(\App\Support\AccountContext::class) ? app(\App\Support\AccountContext::class)->actor() : auth()->user(); @endphp
                @if($atorAssistente?->is_admin)
                    <a href="{{ route('app.admin.sistema', ['gaveta' => 'clara']) }}" data-no-active data-uso-admin
                       class="assistente__icone" aria-label="Uso do assistente (admin)" title="Uso do assistente (admin)">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/></svg>
                    </a>
                @endif
                <button type="button" class="assistente__icone" data-reiniciar aria-label="Nova conversa">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
                </button>
            </div>
        </header>
        <button type="button" class="assistente__anteriores" data-anteriores hidden>Carregar mensagens anteriores</button>
        <div class="assistente__intro" data-intro @if(! empty($mensagens)) hidden @endif>
            <h2 class="assistente__intro-titulo">Sou a Clara. Como posso ajudar?</h2>
            <p>Posso consultar seu acervo, apontar quais processos se movimentaram nos últimos dias e preparar cálculos de atualização, cumprimento de sentença e custo de processo. Para salvar um cálculo, você revisa a memória e confirma.</p>
            <p>Também consulto fontes oficiais daqui mesmo: diga o que quer e sobre quem; se faltar CPF/CNPJ, placa, matrícula ou outro dado, eu pergunto. Você vê o preço e confirma antes de qualquer cobrança. Contratação de monitoramento continua na tela própria.</p>
            {{-- Aviso de tratamento (LGPD): quem processa o texto e quem pode ler. Dito ANTES do 1º envio, não só na política. --}}
            <p class="assistente__privacidade" data-aviso-ia>Suas mensagens são enviadas à OpenAI só para gerar a resposta e não são usadas para treinar modelos. A conversa fica guardada na sua conta; a equipe da OficialData pode lê-la para corrigir erros, e cada leitura fica registrada. Não envie senhas nem dados de saúde.</p>
            <div class="assistente__sugestoes" aria-label="Exemplos de pedidos">
                <button type="button" data-exemplo="Resuma meu acervo e mostre meus cálculos recentes.">Resumir meu acervo</button>
                <button type="button" data-exemplo="Olha a minha pasta de processos e vê se algum se movimentou nos últimos 7 dias.">Movimentações recentes</button>
                <button type="button" data-exemplo="Quero fazer um cálculo. Mostre as calculadoras disponíveis.">Fazer um cálculo</button>
                <button type="button" data-exemplo="Quero consultar a certidão trabalhista (CNDT) de um CNPJ.">Consultar um CNPJ</button>
                <button type="button" data-exemplo="Quero contratar um monitoramento. Abra a tela para eu revisar as condições.">Revisar monitoramento</button>
            </div>
        </div>
        <div class="assistente__conversa" data-conversa role="log" aria-live="polite" aria-relevant="additions"></div>
        {{-- Marcas dos órgãos para as listas de fontes: vai uma vez na página, não no resultado de ferramenta. --}}
        <script type="application/json" data-marcas>{!! json_encode(\App\Support\MarcasFonteTela::mapa(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
        <script type="application/json" data-historico>{!! json_encode($mensagens ?? [], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) !!}</script>
        <p data-estado role="status" class="assistente__estado"></p>
        {{-- Envio em pílula de UMA linha (campo + botão), igual no celular e no desktop; cresce com o texto
             até 5 linhas e rola por dentro. O pé fica FORA da pílula: dica de teclado (desktop, só com foco),
             aviso ao centro e contador (só perto do teto). O rótulo continua existindo para leitor de tela;
             o placeholder diz o mesmo a quem enxerga. Desenho C de 12/11/2026. --}}
        <form data-form>
            <div class="assistente__faixa assistente__faixa--envio">
                <label for="assistente-mensagem" class="assistente__oculto">Seu pedido</label>
                <div class="assistente__caixa">
                    <textarea id="assistente-mensagem" name="mensagem" rows="1" maxlength="3000" required
                              placeholder="Pergunte à Clara…">{{ session('assistente_enviar', '') }}</textarea>
                    <button type="submit" class="assistente__enviar" aria-label="Enviar pedido">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 19V5M5 12l7-7 7 7"/></svg>
                    </button>
                </div>
                <div class="assistente__caixa-pe">
                    <span class="assistente__dica" aria-hidden="true"><kbd>Enter</kbd> envia, <kbd>Shift</kbd> + <kbd>Enter</kbd> quebra a linha</span>
                    {{-- Link para rota PÚBLICA: nova aba e sem data-link (o SPA recarregaria a página inteira na landing). --}}
                    <p class="assistente__aviso">A IA pode errar. Confira os dados antes de decidir. <a href="{{ route('privacidade') }}#assistente-ia" target="_blank" rel="noopener" data-aviso-privacidade>Privacidade</a></p>
                    <span class="assistente__contador" data-contador hidden></span>
                </div>
            </div>
        </form>
    </div>
    {{-- Visualizador compartilhado do documento (capa na prévia do resultado da consulta). Dentro da raiz:
         a tela restaurada do histórico é trocada inteira por `renovarAssistente`. --}}
    <x-preview-arquivo />
</section>
<link rel="stylesheet" href="/css/acesso-restrito.css?v={{ filemtime(public_path('css/acesso-restrito.css')) }}">
<script src="/js/estudio-navegacao.js?v={{ filemtime(public_path('js/estudio-navegacao.js')) }}"></script>
<script src="{{ asset('js/assistente.js') }}?v={{ filemtime(public_path('js/assistente.js')) }}" data-spa-init="initAssistente"></script>
<script src="{{ asset('js/assistente-gaveta.js') }}?v={{ filemtime(public_path('js/assistente-gaveta.js')) }}" data-spa-init="initAssistenteGaveta"></script>
