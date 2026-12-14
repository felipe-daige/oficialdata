{{-- Cartão de um plano da Ficha: o mesmo no início e em /planos. A ação (Assinar, Seu plano) fica com quem inclui. --}}
@php
    $brl = fn (float $v) => 'R$ '.number_format($v, fmod($v, 1.0) == 0.0 ? 0 : 2, ',', '.');
    $titulo = $nivel ?? 'h2';
    $desconto = (int) ($plano->capability('margem_avulsa')['valor'] ?? 0);
    $usuarios = (int) $plano->assentos_inclusos;
@endphp
<{{ $titulo }} class="fi-ficha__nome">{{ $plano->nome }}</{{ $titulo }}>
<p class="fi-plano__preco"><strong>{{ $brl($plano->preco_mensal_centavos / 100) }}</strong> por mês</p>
<p class="fi-plano__credito">Recebe <strong>{{ $brl((float) $plano->creditos_inclusos) }}</strong> em crédito</p>
<p class="fi-ficha__pergunta">{{ $desconto }}% de desconto em todo pedido</p>
<p class="fi-ficha__pergunta">{{ $usuarios }} {{ $usuarios === 1 ? 'usuário' : 'usuários' }}</p>
