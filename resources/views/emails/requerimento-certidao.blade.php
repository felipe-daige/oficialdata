{{--
    Corpo do e-mail que leva um requerimento de certidão a um TRIBUNAL.

    🔴 Texto puro, sem marca, sem logo, sem rodapé de marketing: quem lê é um servidor do cartório
    judicial abrindo dezenas de pedidos por dia, e o que decide o deferimento é o ANEXO. Não
    transformar isto num e-mail transacional bonito — ver o docblock de App\Mail\RequerimentoCertidao.
--}}
<div style="font-family: Arial, Helvetica, sans-serif; font-size: 14px; color: #111; line-height: 1.6;">
    {!! nl2br(e($corpo)) !!}
</div>
