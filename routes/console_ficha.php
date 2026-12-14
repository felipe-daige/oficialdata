<?php

use Illuminate\Support\Facades\Schedule;

/*
| Agenda da instalação independente da Ficha do Imóvel (APP_PAPEL=ficha). Incluída por
| routes/console.php NO LUGAR da agenda da OficialData: robô, monitoramento, cartório e backup são de
| lá e não podem rodar contra o banco da Ficha. Comando novo aqui exige mudar `PapelFichaTest`.
*/
Schedule::command('saude:batimento-scheduler')->everyMinute()->withoutOverlapping(2);
Schedule::command('ficha:conferir-pedidos')->everyMinute()->withoutOverlapping(5);
Schedule::command('ficha:apagar-dados-vencidos')->dailyAt('03:40')->timezone('America/Sao_Paulo')->withoutOverlapping(30);
Schedule::command('ficha:resumo-admin')->dailyAt('08:00')->timezone(App\Services\Ficha\AdminPedidosFicha::FUSO)->withoutOverlapping(15);

// Planos da Ficha: crédito do mês, crédito vencido, cobrança que o webhook perdeu e plano cancelado.
Schedule::command('trial:expirar-saldo')->dailyAt('01:00');
Schedule::command('asaas:conciliar-assinaturas')->dailyAt('03:15')->withoutOverlapping(30);
Schedule::command('assinatura:conceder-saldo')->dailyAt('03:30');
Schedule::command('assinatura:encerrar-canceladas')->everyFiveMinutes()->withoutOverlapping();
