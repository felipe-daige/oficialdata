{{-- Rodapé: assinatura de marca, navegação curta, motivo do envio (LGPD).
     `$motivo` deixa a notification trocar a frase de motivo: o texto padrão afirma que quem
     lê TEM conta, e no convite de equipe isso é falso. Chega por `viewData['motivo']` via
     view raiz → message → aqui, porque componente anônimo não enxerga viewData sozinho. --}}
@props(['motivo' => null])
<tr>
<td>
<table class="footer" align="center" width="600" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="content-cell" align="center" style="padding: 30px 30px 40px 30px;">

<div style="font-size: 14px; font-weight: 700; letter-spacing: 0.01em;"><span style="color: #334155;">Oficial</span><span style="color: #d19a2e;">Data</span></div>
<div style="margin-top: 4px; font-size: 9px; font-weight: 700; letter-spacing: 0.16em; text-transform: uppercase; color: #94a3b8;">Inteligência fiscal e tributária</div>

<div style="margin-top: 18px; font-size: 12px; color: #6b7280; line-height: 1.6;">
<a href="{{ config('app.url') }}/app/dashboard" style="color: #1f4679; text-decoration: none; font-weight: 600;">Painel</a>
<span style="color: #d8dde4;">&nbsp;&nbsp;·&nbsp;&nbsp;</span>
<a href="{{ config('app.url') }}/app/alertas" style="color: #1f4679; text-decoration: none; font-weight: 600;">Alertas</a>
<span style="color: #d8dde4;">&nbsp;&nbsp;·&nbsp;&nbsp;</span>
<a href="{{ config('app.url') }}/app/perfil/configuracoes" style="color: #1f4679; text-decoration: none; font-weight: 600;">Notificações</a>
<span style="color: #d8dde4;">&nbsp;&nbsp;·&nbsp;&nbsp;</span>
<a href="{{ config('app.url') }}/privacidade" style="color: #1f4679; text-decoration: none; font-weight: 600;">Privacidade</a>
</div>

<div style="margin-top: 20px; padding-top: 18px; border-top: 1px solid #e5e7eb; font-size: 11px; color: #9ca3af; line-height: 1.7;">
@if (! empty($motivo))
{{ $motivo }}
@else
Você recebeu este e-mail porque tem uma conta no OficialData. Avisos de conta e cobrança fazem
parte do serviço; alertas e resumo semanal podem ser desligados em
<a href="{{ config('app.url') }}/app/perfil/configuracoes" style="color: #6b7280; text-decoration: underline;">Notificações</a>.
@endif
<br>
© {{ date('Y') }} OficialData
</div>

</td>
</tr>
</table>
</td>
</tr>
