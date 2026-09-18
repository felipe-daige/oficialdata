{{--
    Saída do card quando a consulta esbarrou numa origem parada para TODO MUNDO.

    Irmão do `_contato-espera`, com outro canal e outro assunto — e a diferença não é de estilo:

    - `_contato-espera` é atendimento COMERCIAL, sobre um pedido pago que está demorando;
    - aqui é o suporte TÉCNICO, sobre uma origem nossa que parou. Não há pedido em curso, não há
      dinheiro retido (o valor já voltou) e repetir a busca não resolve.

    Nasceu do lote 629 (2026-09-13): a assinatura do bot venceu, cada busca voltava "tente de novo
    em alguns minutos" e não havia, em lugar nenhum da tela, alguém para quem perguntar — sobre algo
    que só voltaria quando a fatura fosse paga do nosso lado.

    Some sozinho quando não há canal configurado: link quebrado é pior que link nenhum.

    @param string $assunto  o que o cliente tentou consultar (entra no texto da mensagem)
--}}
@if(config('support.whatsapp_url'))
    <a href="{{ config('support.whatsapp_url') }}?text={{ rawurlencode('Olá! A consulta de '.$assunto.' não pôde ser concluída por indisponibilidade da origem. Consegue verificar?') }}"
       target="_blank" rel="noopener noreferrer"
       class="inline-flex items-center gap-1 mt-2 px-2 py-1 rounded text-sm font-semibold"
       style="background-color:var(--ui-tint-red-bg); color:var(--ui-tint-amber-text)">
        <svg class="h-3 w-3" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a10 10 0 0 0-8.7 14.9L2 22l5.3-1.4A10 10 0 1 0 12 2Zm5.5 14.2c-.2.7-1.3 1.3-1.9 1.3-.5 0-1.1.2-3.6-.8-3-1.3-4.9-4.4-5-4.6-.2-.2-1.2-1.6-1.2-3s.8-2.1 1-2.4c.3-.3.6-.4.8-.4h.6c.2 0 .4 0 .6.5l.9 2.1c.1.2.1.4 0 .6l-.4.5-.3.4c-.1.1-.3.3-.1.6.2.3.8 1.3 1.7 2.1 1.2 1 2.1 1.4 2.4 1.5.3.1.5.1.6-.1l.9-1c.2-.2.4-.2.6-.1l2 1c.3.1.5.2.5.3.1.2.1.8-.1 1.5Z"/></svg>
        Falar com o administrador
    </a>
@endif
