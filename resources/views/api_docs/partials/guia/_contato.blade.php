{{-- Faixa final de contato. Usa $comPrecos, $email, $base. --}}
        <table class="g-contato"><tr>
            <td><div class="t">Fale com a gente</div><div class="x">{{ $comPrecos ? 'Liberação da API, período de teste e dúvidas de integração.' : 'A API é liberada pela equipe comercial. Condições, período de teste e preços sob consulta.' }}</div></td>
            <td class="c">{{ $email }}<br>{{ $base }}/guia</td>
        </tr></table>
