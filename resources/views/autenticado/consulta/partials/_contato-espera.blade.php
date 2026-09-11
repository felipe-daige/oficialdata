{{--
    Atalho de contato durante uma ESPERA de documento pago.

    Existe por dois motivos, e o segundo é operacional:

    1. Quem pagou R$ 98,00 e vê o pedido parado sem explicação conclui que deu errado e PEDE DE NOVO
       — e um segundo pedido da mesma matrícula é recusado pelo cartório, com a recusa faturada.
       Ter para quem perguntar corta esse impulso.
    2. É um GUARDRAIL de operação (decisão do sócio, 2026-08-13): a mensagem do cliente é o SEGUNDO
       aviso de que o crédito no portal acabou. O primeiro é o e-mail automático ao admin, que pode
       passar batido numa caixa cheia.

    ⚠️ O canal aqui é o COMERCIAL (atendimento), não o suporte técnico: pedido parado é pergunta de
    atendimento, não defeito da plataforma. Mas isso significa que o guardrail do item 2 só fecha se
    quem atende ESCALAR "pedido parado" para quem recarrega o crédito do portal.

    Some sozinho quando não há canal configurado — link quebrado é pior que link nenhum.

    @param string $assunto  o que o cliente está esperando (entra no texto da mensagem)
--}}
@if(config('support.comercial_whatsapp_url'))
    <a href="{{ config('support.comercial_whatsapp_url') }}?text={{ rawurlencode('Olá! Meu pedido de '.$assunto.' está aguardando emissão na plataforma. Consegue verificar?') }}"
       target="_blank" rel="noopener noreferrer"
       class="inline-flex items-center gap-1 mt-2 px-2 py-1 rounded text-sm font-semibold"
       style="background-color:var(--ui-tint-red-bg); color:var(--ui-tint-amber-text)">
        <svg class="h-3 w-3" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a10 10 0 0 0-8.7 14.9L2 22l5.3-1.4A10 10 0 1 0 12 2Zm5.5 14.2c-.2.7-1.3 1.3-1.9 1.3-.5 0-1.1.2-3.6-.8-3-1.3-4.9-4.4-5-4.6-.2-.2-1.2-1.6-1.2-3s.8-2.1 1-2.4c.3-.3.6-.4.8-.4h.6c.2 0 .4 0 .6.5l.9 2.1c.1.2.1.4 0 .6l-.4.5-.3.4c-.1.1-.3.3-.1.6.2.3.8 1.3 1.7 2.1 1.2 1 2.1 1.4 2.4 1.5.3.1.5.1.6-.1l.9-1c.2-.2.4-.2.6-.1l2 1c.3.1.5.2.5.3.1.2.1.8-.1 1.5Z"/></svg>
        Falar com a gente
    </a>
@endif
