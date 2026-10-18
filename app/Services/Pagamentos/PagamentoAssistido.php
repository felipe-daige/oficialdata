<?php

namespace App\Services\Pagamentos;

use App\Services\Pagamentos\Contracts\PagamentoOrigem;
use App\Services\Pagamentos\Dto\ComprovantePagamento;
use App\Services\Pagamentos\Dto\GuiaPendente;
use Illuminate\Support\Facades\DB;

/**
 * Etapa 1 humana: o robô monta a guia, uma pessoa paga no app do banco, o robô retoma.
 *
 * 🔴 **Recusa em vez de esperar.** Bloquear o job até alguém pagar prenderia um worker por horas —
 * e o motor já sabe reconferir pedido pendente (`FonteDuasEtapas`). Por isso `pagar()` lança
 * `PagamentoRecusado` com `AGUARDANDO_OPERADOR` enquanto a confirmação não veio: a consulta fica
 * pendurada, não morta, e nada é cobrado do cliente até a certidão existir.
 */
class PagamentoAssistido implements PagamentoOrigem
{
    public function nome(): string
    {
        return 'assistido';
    }

    public function pagar(GuiaPendente $guia): ComprovantePagamento
    {
        $chave = 'pagamento:'.$guia->chaveIdempotencia();
        $linha = DB::table('admin_pendencias')->where('chave', $chave)->first();

        if ($linha === null) {
            // `insertOrIgnore`, não `insert`: dois workers podem ler `null` aqui antes de
            // qualquer commit. A UNIQUE em `chave` impede a segunda LINHA de existir, mas um
            // `insert()` cru faria o perdedor da corrida estourar QueryException em vez do
            // `PagamentoRecusado` que este método promete — por isso SEMPRE reconsultamos
            // depois, e é essa releitura (não o insert em si) que decide o resultado.
            DB::table('admin_pendencias')->insertOrIgnore([
                'chave' => $chave,
                'titulo' => "Pagar guia {$guia->identificador} — R$ ".number_format($guia->valor, 2, ',', '.'),
                'dados' => json_encode([
                    'origem' => $guia->origem,
                    'valor' => $guia->valor,
                    'pix_copia_cola' => $guia->pixCopiaCola,
                    'linha_digitavel' => $guia->linhaDigitavel,
                    'vencimento' => $guia->vencimento,
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $linha = DB::table('admin_pendencias')->where('chave', $chave)->first();
        }

        if ($linha === null || blank($linha->resolvido_em)) {
            throw new PagamentoRecusado('AGUARDANDO_OPERADOR', "Guia {$guia->identificador} ainda não paga.");
        }

        $dados = json_decode((string) $linha->dados, true) ?: [];

        return new ComprovantePagamento(
            identificador: $guia->identificador,
            valor: $guia->valor,
            pagoEm: (string) ($dados['pago_em'] ?? $linha->resolvido_em),
            e2eId: $dados['e2e_id'] ?? null,
            comprovantePath: $dados['comprovante_path'] ?? null,
        );
    }
}
